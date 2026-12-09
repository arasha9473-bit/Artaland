<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Analysis_Engine
{
    const GROQ_ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';
    const MAX_IMAGES = 3;
    const MAX_ENCODED_IMAGE_BYTES = 18000000;

    public static function init()
    {
        add_action('oria_run_analysis', array(__CLASS__, 'run_analysis'), 10, 2);
    }

    public static function queue($request_id, $delay = 12)
    {
        global $wpdb;
        $request_id = absint($request_id);
        $table = ORIA_Database::table('requests');
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT id, ai_processing_consent, analysis_status FROM {$table} WHERE id = %d LIMIT 1",
            $request_id
        ));

        if (!$request) { return new WP_Error('oria_analysis_request_missing', 'درخواست برای تحلیل پیدا نشد.'); }
        if (empty($request->ai_processing_consent)) {
            $wpdb->update($table, array('analysis_status' => 'not_consented'), array('id' => $request_id), array('%s'), array('%d'));
            return new WP_Error('oria_analysis_no_consent', 'برای تحلیل تصویری رضایت مشتری ثبت نشده است.');
        }

        if (!ORIA_Settings::get('ai_auto_analyze', 1)) {
            $wpdb->update($table, array('analysis_status' => 'awaiting_manual'), array('id' => $request_id), array('%s'), array('%d'));
            return true;
        }

        $provider = ORIA_Settings::get('ai_provider', 'gapgpt');
        $key_name = ($provider === 'gemini') ? 'gemini_api_key' : (($provider === 'gapgpt') ? 'gapgpt_api_key' : 'ai_api_key');
        if (!in_array($provider, array('gapgpt', 'groq', 'gemini'), true) || ORIA_Settings::secret($key_name) === '') {
            $wpdb->update($table, array('analysis_status' => 'awaiting_configuration'), array('id' => $request_id), array('%s'), array('%d'));
            self::add_event($request_id, 'analysis_waiting_configuration', array('provider' => $provider));
            return new WP_Error('oria_analysis_provider_not_configured', 'سرویس تحلیل هنوز تنظیم نشده است.');
        }

        $args = array($request_id, false);
        if (!wp_next_scheduled('oria_run_analysis', $args)) {
            wp_schedule_single_event(time() + max(5, absint($delay)), 'oria_run_analysis', $args);
        }
        $wpdb->update($table, array('analysis_status' => 'queued'), array('id' => $request_id), array('%s'), array('%d'));
        self::add_event($request_id, 'analysis_queued', array('source' => 'automatic'));
        return true;
    }

    public static function schedule_manual($request_id)
    {
        global $wpdb;
        $request_id = absint($request_id);
        $table = ORIA_Database::table('requests');
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, ai_processing_consent FROM {$table} WHERE id = %d LIMIT 1", $request_id));
        if (!$row) { return new WP_Error('oria_analysis_request_missing', 'درخواست پیدا نشد.'); }
        if (empty($row->ai_processing_consent)) { return new WP_Error('oria_analysis_no_consent', 'مشتری اجازه ارسال تصاویر به سرویس هوش مصنوعی را نداده است.'); }

        $provider = ORIA_Settings::get('ai_provider', 'gapgpt');
        $key = ($provider === 'gemini') ? 'gemini_api_key' : (($provider === 'gapgpt') ? 'gapgpt_api_key' : 'ai_api_key');
        if (ORIA_Settings::secret($key) === '') { return new WP_Error('oria_analysis_key_missing', 'کلید API سرویس هوش مصنوعی تنظیم نشده است.'); }

        // Replace any pending automatic run with this explicit manager-triggered rerun.
        wp_clear_scheduled_hook('oria_run_analysis', array($request_id, false));
        $args = array($request_id, true);
        if (!wp_next_scheduled('oria_run_analysis', $args)) {
            wp_schedule_single_event(time() + 5, 'oria_run_analysis', $args);
        }
        $wpdb->update($table, array('analysis_status' => 'queued'), array('id' => $request_id), array('%s'), array('%d'));
        self::add_event($request_id, 'analysis_queued', array('source' => 'manual'));
        return true;
    }

    public static function run_analysis($request_id, $force = false)
    {
        global $wpdb;
        $request_id = absint($request_id);
        $lock = 'oria_analysis_lock_' . $request_id;
        if (!$request_id || get_transient($lock)) { return; }
        set_transient($lock, 1, 10 * MINUTE_IN_SECONDS);

        $requests_table = ORIA_Database::table('requests');
        $customers_table = ORIA_Database::table('customers');
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT r.*, c.full_name, c.phone
             FROM {$requests_table} r
             LEFT JOIN {$customers_table} c ON c.id = r.customer_id
             WHERE r.id = %d LIMIT 1",
            $request_id
        ), ARRAY_A);

        if (!$request) { delete_transient($lock); return; }
        if (empty($request['ai_processing_consent'])) {
            $wpdb->update($requests_table, array('analysis_status' => 'not_consented'), array('id' => $request_id), array('%s'), array('%d'));
            delete_transient($lock);
            return;
        }
        if (!$force && $request['analysis_status'] === 'completed') { delete_transient($lock); return; }

        $media = self::load_images($request_id);
        if (is_wp_error($media)) {
            self::mark_request_failed($request_id);
            self::add_event($request_id, 'analysis_failed', array('reason' => 'images_unavailable'));
            delete_transient($lock);
            return;
        }

        $provider = ORIA_Settings::get('ai_provider', 'gapgpt');
        if ($provider === 'gemini') {
            $model = ORIA_Settings::get('gemini_model', 'gemini-3.5-flash-lite');
            $key_name = 'gemini_api_key';
        } elseif ($provider === 'gapgpt') {
            $model = ORIA_Settings::get('gapgpt_model', 'gpt-4o-mini');
            $key_name = 'gapgpt_api_key';
        } else {
            $model = ORIA_Settings::get('ai_model', 'qwen/qwen3.8-27b');
            $key_name = 'ai_api_key';
        }
        $api_key = ORIA_Settings::secret($key_name);

        if (!in_array($provider, array('gapgpt', 'groq', 'gemini'), true) || $api_key === '' || trim((string) $model) === '') {
            self::mark_request_failed($request_id);
            self::add_event($request_id, 'analysis_failed', array('reason' => 'provider_not_configured'));
            delete_transient($lock);
            return;
        }

        $analyses_table = ORIA_Database::table('analyses');
        $wpdb->insert($analyses_table, array(
            'request_id' => $request_id,
            'provider' => sanitize_key($provider),
            'model' => sanitize_text_field($model),
            'prompt_version' => ORIA_Office_Analysis_Prompt::VERSION,
            'status' => 'processing',
            'created_at' => ORIA_Database::now(),
        ));
        $analysis_id = (int) $wpdb->insert_id;
        $started = microtime(true);

        $context = ORIA_Office_Analysis_Prompt::user_context($request, ORIA_Settings::form_fields(true));
        $prompt = "اطلاعات فرم پروژه (JSON):\n" . $context . "\n\nتصاویر بارگذاری‌شده را بررسی کنید و گزارش JSON مطابق قرارداد system prompt بسازید. نام یا شماره تماس مشتری در گزارش وارد نشود.";
        $result = ($provider === 'gemini')
            ? self::call_gemini($model, $api_key, $prompt, $media)
            : (($provider === 'gapgpt')
                ? self::call_gapgpt($model, $api_key, $prompt, $media)
                : self::call_groq($model, $api_key, $prompt, $media));
        $latency = (int) round((microtime(true) - $started) * 1000);

        if (is_wp_error($result)) {
            $error_code = self::safe_error_code($result);
            $wpdb->update($analyses_table, array(
                'status' => 'failed',
                'error_code' => $error_code,
                'latency_ms' => $latency,
                'completed_at' => ORIA_Database::now(),
            ), array('id' => $analysis_id), array('%s', '%s', '%d', '%s'), array('%d'));

            if (self::should_retry($error_code, $request_id)) {
                $wpdb->update($requests_table, array('analysis_status' => 'retrying'), array('id' => $request_id), array('%s'), array('%d'));
                self::add_event($request_id, 'analysis_retry_scheduled', array('reason' => $error_code));
                delete_transient($lock);
                return;
            }
            self::mark_request_failed($request_id);
            $error_data = $result->get_error_data();
            self::add_event($request_id, 'analysis_failed', array(
                'reason' => $error_code,
                'provider' => is_array($error_data) && isset($error_data['provider']) ? $error_data['provider'] : $provider,
                'provider_code' => is_array($error_data) && isset($error_data['provider_code']) ? $error_data['provider_code'] : '',
                'provider_message' => is_array($error_data) && isset($error_data['provider_message']) ? $error_data['provider_message'] : '',
            ));
            delete_transient($lock);
            return;
        }

        $report = self::normalize_report($result);
        if (is_wp_error($report)) {
            $wpdb->update($analyses_table, array(
                'status' => 'failed',
                'error_code' => 'invalid_report_json',
                'latency_ms' => $latency,
                'completed_at' => ORIA_Database::now(),
            ), array('id' => $analysis_id), array('%s', '%s', '%d', '%s'), array('%d'));
            self::mark_request_failed($request_id);
            self::add_event($request_id, 'analysis_failed', array('reason' => 'invalid_report_json'));
            delete_transient($lock);
            return;
        }

        $report_json = wp_json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $analysis_saved = $wpdb->update($analyses_table, array(
            'status' => 'completed',
            'report_json' => $report_json,
            'latency_ms' => $latency,
            'completed_at' => ORIA_Database::now(),
        ), array('id' => $analysis_id), array('%s', '%s', '%d', '%s'), array('%d'));

        if ($analysis_saved !== 1 || !is_string($report_json) || $report_json === '') {
            self::mark_request_failed($request_id);
            self::add_event($request_id, 'analysis_failed', array('reason' => 'report_persist_failed'));
            delete_transient($lock);
            return;
        }

        $wpdb->update($requests_table, array(
            'analysis_status' => 'completed',
            'updated_at' => ORIA_Database::now(),
        ), array('id' => $request_id), array('%s', '%s'), array('%d'));

        delete_transient('oria_analysis_retry_' . $request_id);
        self::add_event($request_id, 'analysis_completed', array(
            'analysis_id' => $analysis_id,
            'provider' => $provider,
            'model' => $model,
            'latency_ms' => $latency,
        ));
        delete_transient($lock);
    }

    private static function load_images($request_id)
    {
        global $wpdb;
        $table = ORIA_Database::table('media');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT storage_key, mime_type FROM {$table}
             WHERE request_id = %d
               AND (space_label IS NULL OR space_label <> 'customer_additional')
             ORDER BY id ASC LIMIT 3",
            $request_id
        ));
        if (empty($rows)) { return new WP_Error('oria_analysis_no_images', 'تصویری برای تحلیل وجود ندارد.'); }

        $images = array();
        $encoded_total = 0;
        foreach ($rows as $row) {
            $path = ORIA_Media_Storage::private_path($row->storage_key);
            if (is_wp_error($path) || !is_file($path) || !is_readable($path)) {
                return new WP_Error('oria_analysis_image_missing', 'یکی از تصاویر پروژه در دسترس نیست.');
            }
            $prepared = self::prepare_image($path, $row->mime_type);
            if (is_wp_error($prepared)) { return $prepared; }

            $encoded = base64_encode($prepared['data']);
            $encoded_total += strlen($encoded);
            if ($encoded_total > self::MAX_ENCODED_IMAGE_BYTES) {
                return new WP_Error('oria_analysis_payload_too_large', 'حجم مجموع تصاویر برای سرویس تحلیل بیش از حد مجاز است؛ تصاویر کوچک‌تری بارگذاری کنید.');
            }
            $images[] = array('mime_type' => $prepared['mime_type'], 'base64' => $encoded);
        }
        return $images;
    }

    private static function prepare_image($path, $fallback_mime)
    {
        $original = @file_get_contents($path);
        if ($original === false || $original === '') {
            return new WP_Error('oria_analysis_image_read_failed', 'خواندن یکی از تصاویر ممکن نشد.');
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $source = @imagecreatefromstring($original);
            if ($source) {
                $width = imagesx($source);
                $height = imagesy($source);
                $scale = min(1, 1500 / max($width, $height));
                $tw = max(1, (int) round($width * $scale));
                $th = max(1, (int) round($height * $scale));
                $target = imagecreatetruecolor($tw, $th);
                $white = imagecolorallocate($target, 255, 255, 255);
                imagefill($target, 0, 0, $white);
                imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $width, $height);
                ob_start();
                imagejpeg($target, null, 78);
                $jpeg = ob_get_clean();
                imagedestroy($source);
                imagedestroy($target);
                if (is_string($jpeg) && $jpeg !== '') {
                    return array('data' => $jpeg, 'mime_type' => 'image/jpeg');
                }
            }
        }

        if (!in_array($fallback_mime, array('image/jpeg', 'image/png', 'image/webp'), true)) {
            return new WP_Error('oria_analysis_mime_invalid', 'نوع یکی از تصاویر برای تحلیل مجاز نیست.');
        }
        return array('data' => $original, 'mime_type' => $fallback_mime);
    }

    private static function call_groq($model, $api_key, $prompt, array $images)
    {
        $content = array(array('type' => 'text', 'text' => $prompt));
        foreach ($images as $image) {
            $content[] = array(
                'type' => 'image_url',
                'image_url' => array('url' => 'data:' . $image['mime_type'] . ';base64,' . $image['base64']),
            );
        }

        $payload = array(
            'model' => (string) $model,
            'messages' => array(
                array('role' => 'system', 'content' => ORIA_Office_Analysis_Prompt::system()),
                array('role' => 'user', 'content' => $content),
            ),
            'temperature' => 0.2,
            'max_completion_tokens' => 4200,
            'response_format' => array('type' => 'json_object'),
            'stream' => false,
        );

        $response = wp_remote_post(self::GROQ_ENDPOINT, array(
            'timeout' => max(30, min(120, absint(ORIA_Settings::get('ai_timeout_seconds', 90)))),
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ),
            'body' => wp_json_encode($payload),
        ));
        if (is_wp_error($response)) { return new WP_Error('oria_ai_transport', 'ارتباط با سرویس تحلیل برقرار نشد.'); }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            return self::provider_http_error('groq', $status, $body, $api_key);
        }

        $text = isset($body['choices'][0]['message']['content']) ? $body['choices'][0]['message']['content'] : '';
        if (is_array($text)) {
            $parts = array();
            foreach ($text as $part) { if (is_array($part) && isset($part['text'])) { $parts[] = $part['text']; } }
            $text = implode("\n", $parts);
        }
        return self::decode_json_text($text);
    }


    private static function call_gapgpt($model, $api_key, $prompt, array $images)
    {
        $content = array(array('type' => 'text', 'text' => $prompt));
        foreach ($images as $image) {
            $content[] = array(
                'type' => 'image_url',
                'image_url' => array('url' => 'data:' . $image['mime_type'] . ';base64,' . $image['base64']),
            );
        }

        $payload = array(
            'model' => (string) $model,
            'messages' => array(
                array('role' => 'system', 'content' => ORIA_Office_Analysis_Prompt::system()),
                array('role' => 'user', 'content' => $content),
            ),
            'temperature' => 0.2,
            'max_tokens' => 4200,
            'response_format' => array('type' => 'json_object'),
            'stream' => false,
        );

        $response = wp_remote_post('https://api.gapgpt.app/v1/chat/completions', array(
            'timeout' => max(30, min(120, absint(ORIA_Settings::get('ai_timeout_seconds', 90)))),
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array(
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ),
            'body' => wp_json_encode($payload),
        ));
        if (is_wp_error($response)) {
            return new WP_Error('oria_ai_transport', 'ارتباط با API گپ‌جی‌پی‌تی برقرار نشد.');
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            return self::provider_http_error('gapgpt', $status, $body, $api_key);
        }

        $text = isset($body['choices'][0]['message']['content']) ? $body['choices'][0]['message']['content'] : '';
        if (is_array($text)) {
            $parts = array();
            foreach ($text as $part) {
                if (is_array($part) && isset($part['text'])) { $parts[] = $part['text']; }
            }
            $text = implode("\n", $parts);
        }
        return self::decode_json_text($text);
    }

    private static function call_gemini($model, $api_key, $prompt, array $images)
    {
        $parts = array(array('text' => ORIA_Office_Analysis_Prompt::system() . "\n\n" . $prompt));
        foreach ($images as $image) {
            $parts[] = array('inline_data' => array('mime_type' => $image['mime_type'], 'data' => $image['base64']));
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode((string) $model) . ':generateContent';
        $payload = array(
            'contents' => array(array('role' => 'user', 'parts' => $parts)),
            'generationConfig' => array(
                'temperature' => 0.2,
                'maxOutputTokens' => 4200,
                'responseMimeType' => 'application/json',
            ),
        );

        $response = wp_remote_post($url, array(
            'timeout' => max(30, min(120, absint(ORIA_Settings::get('ai_timeout_seconds', 90)))),
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array(
                'x-goog-api-key' => $api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ),
            'body' => wp_json_encode($payload),
        ));
        if (is_wp_error($response)) { return new WP_Error('oria_ai_transport', 'ارتباط با سرویس تحلیل برقرار نشد.'); }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            return self::provider_http_error('gemini', $status, $body, $api_key);
        }

        $parts = isset($body['candidates'][0]['content']['parts']) && is_array($body['candidates'][0]['content']['parts'])
            ? $body['candidates'][0]['content']['parts'] : array();
        $texts = array();
        foreach ($parts as $part) { if (isset($part['text']) && is_string($part['text'])) { $texts[] = $part['text']; } }
        return self::decode_json_text(implode("\n", $texts));
    }

    private static function provider_http_error($provider, $status, $body, $api_key = '')
    {
        $provider_code = '';
        $message = '';
        if (is_array($body) && isset($body['error']) && is_array($body['error'])) {
            $error = $body['error'];
            $provider_code = isset($error['code']) ? (string) $error['code'] : (isset($error['status']) ? (string) $error['status'] : '');
            $message = isset($error['message']) ? (string) $error['message'] : '';
            if ($provider_code === '' && isset($error['details'][0]['reason'])) {
                $provider_code = (string) $error['details'][0]['reason'];
            }
        }
        $provider_code = sanitize_key($provider_code);
        $message = sanitize_text_field($message);
        if (is_string($api_key) && $api_key !== '') { $message = str_replace($api_key, '[کلید مخفی]', $message); }
        $message = preg_replace('/(?:gsk_|AIza)[A-Za-z0-9_\-]+/', '[کلید مخفی]', $message);
        $message = preg_replace('/Bearer\s+[^\s,;]+/i', 'Bearer [کلید مخفی]', $message);
        $message = substr($message, 0, 220);
        $safe_code = 'oria_ai_http_' . absint($status);
        if ($provider_code !== '') { $safe_code .= '_' . substr($provider_code, 0, 32); }
        return new WP_Error($safe_code, 'سرویس ' . ($provider === 'gemini' ? 'Gemini' : ($provider === 'gapgpt' ? 'GapGPT' : 'Groq')) . ' خطای HTTP ' . absint($status) . ' برگرداند.', array(
            'provider' => sanitize_key($provider),
            'http_status' => absint($status),
            'provider_code' => $provider_code,
            'provider_message' => $message,
        ));
    }

    private static function decode_json_text($text)
    {
        if (!is_string($text) || trim($text) === '') {
            return new WP_Error('oria_ai_empty_response', 'پاسخ مدل خالی بود.');
        }

        $text = trim($text);
        $text = preg_replace('/^[^\n]*json\s*/i', '', $text);
        $text = preg_replace('/\s*[\x60]{3}$/', '', $text);
        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
            }
        }
        return is_array($decoded) ? $decoded : new WP_Error('oria_ai_invalid_json', 'پاسخ مدل در قالب JSON معتبر نبود.');
    }

    public static function normalize_report($report, $require_recommendations = true)
    {
        if (!is_array($report)) {
            return new WP_Error('oria_report_invalid', 'ساختار گزارش تحلیل معتبر نیست.');
        }
        $summary = '';
        foreach (array('summary', 'executive_summary', 'overview', 'general_assessment') as $summary_key) {
            if (isset($report[$summary_key]) && is_scalar($report[$summary_key])) {
                $summary = self::clean_text($report[$summary_key], 1200);
                if ($summary !== '') { break; }
            }
        }
        if ($summary === '' && !$require_recommendations) {
            $first_recommendation = isset($report['recommendations'][0]['detail']) ? self::clean_text($report['recommendations'][0]['detail'], 700) : '';
            $summary = $first_recommendation !== ''
                ? $first_recommendation
                : 'گزارش ارزیابی پروژه تکمیل شده است. جزئیات مشاهدات و پیشنهادهای قابل بازیابی در بخش‌های بعدی نمایش داده می‌شوند.';
        }
        if ($summary === '') {
            return new WP_Error('oria_report_invalid', 'خلاصه گزارش تحلیل وجود ندارد.');
        }

        $clean = array(
            'summary' => $summary,
            'space_type' => self::clean_text(isset($report['space_type']) ? $report['space_type'] : 'نامشخص', 180),
            'visual_observations' => array(),
            'strengths' => self::clean_string_list(isset($report['strengths']) ? $report['strengths'] : array(), 7),
            'improvement_opportunities' => self::clean_string_list(isset($report['improvement_opportunities']) ? $report['improvement_opportunities'] : array(), 7),
            'recommendations' => array(),
            'style_direction' => self::clean_string_list(isset($report['style_direction']) ? $report['style_direction'] : array(), 6),
            'priority_actions' => self::clean_string_list(isset($report['priority_actions']) ? $report['priority_actions'] : array(), 6),
            'consultation_questions' => self::clean_string_list(isset($report['consultation_questions']) ? $report['consultation_questions'] : array(), 6),
            'on_site_checks' => self::clean_string_list(isset($report['on_site_checks']) ? $report['on_site_checks'] : array(), 8),
            'limitations' => self::clean_string_list(isset($report['limitations']) ? $report['limitations'] : array(), 6),
            'sales_handoff' => self::clean_text(isset($report['sales_handoff']) ? $report['sales_handoff'] : 'برای تکمیل طراحی و برآورد، جلسه مشاوره و بازدید کارشناسی پیشنهاد می‌شود.', 1000),
        );

        $clean['design_diagnosis'] = array();
        $diagnosis = isset($report['design_diagnosis']) && is_array($report['design_diagnosis']) ? $report['design_diagnosis'] : array();
        foreach (array('layout', 'circulation', 'lighting', 'materials', 'furniture_storage', 'accessibility') as $diagnosis_key) {
            $clean['design_diagnosis'][$diagnosis_key] = self::clean_text(isset($diagnosis[$diagnosis_key]) ? $diagnosis[$diagnosis_key] : '', 900);
        }

        $clean['zone_assessments'] = array();
        $zones = isset($report['zone_assessments']) && is_array($report['zone_assessments']) ? array_slice($report['zone_assessments'], 0, 12) : array();
        foreach ($zones as $item) {
            if (!is_array($item)) { continue; }
            $confidence = isset($item['confidence']) ? sanitize_key($item['confidence']) : 'low';
            if (!in_array($confidence, array('high', 'medium', 'low'), true)) { $confidence = 'low'; }
            $clean['zone_assessments'][] = array(
                'area' => self::clean_text(isset($item['area']) ? $item['area'] : 'بخش فضا', 120),
                'observed_state' => self::clean_text(isset($item['observed_state']) ? $item['observed_state'] : '', 700),
                'impact' => self::clean_text(isset($item['impact']) ? $item['impact'] : '', 700),
                'recommendation' => self::clean_text(isset($item['recommendation']) ? $item['recommendation'] : '', 700),
                'confidence' => $confidence,
            );
        }

        $clean['material_palette'] = array();
        $palette = isset($report['material_palette']) && is_array($report['material_palette']) ? array_slice($report['material_palette'], 0, 8) : array();
        foreach ($palette as $item) {
            if (!is_array($item)) { continue; }
            $clean['material_palette'][] = array(
                'element' => self::clean_text(isset($item['element']) ? $item['element'] : '', 120),
                'material' => self::clean_text(isset($item['material']) ? $item['material'] : '', 500),
                'color_family' => self::clean_text(isset($item['color_family']) ? $item['color_family'] : '', 180),
                'reason' => self::clean_text(isset($item['reason']) ? $item['reason'] : '', 500),
            );
        }

        $clean['execution_phases'] = array();
        $phases = isset($report['execution_phases']) && is_array($report['execution_phases']) ? array_slice($report['execution_phases'], 0, 5) : array();
        foreach ($phases as $item) {
            if (!is_array($item)) { continue; }
            $clean['execution_phases'][] = array(
                'phase' => self::clean_text(isset($item['phase']) ? $item['phase'] : '', 120),
                'goal' => self::clean_text(isset($item['goal']) ? $item['goal'] : '', 600),
                'actions' => self::clean_string_list(isset($item['actions']) ? $item['actions'] : array(), 6),
                'dependency' => self::clean_text(isset($item['dependency']) ? $item['dependency'] : '', 400),
            );
        }

        $observations = isset($report['visual_observations']) && is_array($report['visual_observations']) ? array_slice($report['visual_observations'], 0, 10) : array();
        foreach ($observations as $item) {
            if (!is_array($item)) { continue; }
            $confidence = isset($item['confidence']) ? sanitize_key($item['confidence']) : 'low';
            if (!in_array($confidence, array('high', 'medium', 'low'), true)) { $confidence = 'low'; }
            $clean['visual_observations'][] = array(
                'area' => self::clean_text(isset($item['area']) ? $item['area'] : 'فضای عمومی', 120),
                'detail' => self::clean_text(isset($item['detail']) ? $item['detail'] : '', 700),
                'confidence' => $confidence,
            );
        }

        $recommendations = isset($report['recommendations']) && is_array($report['recommendations']) ? array_slice($report['recommendations'], 0, 7) : array();
        foreach ($recommendations as $item) {
            if (!is_array($item)) { continue; }
            $priority = isset($item['priority']) ? sanitize_key($item['priority']) : 'medium';
            $scope = isset($item['scope']) ? sanitize_key($item['scope']) : 'consultation';
            if (!in_array($priority, array('high', 'medium', 'low'), true)) { $priority = 'medium'; }
            if (!in_array($scope, array('styling', 'light', 'partial', 'full', 'consultation'), true)) { $scope = 'consultation'; }
            $effort = isset($item['effort']) ? sanitize_key($item['effort']) : 'medium';
            $disruption = isset($item['disruption']) ? sanitize_key($item['disruption']) : 'medium';
            if (!in_array($effort, array('low', 'medium', 'high'), true)) { $effort = 'medium'; }
            if (!in_array($disruption, array('low', 'medium', 'high'), true)) { $disruption = 'medium'; }
            $clean['recommendations'][] = array(
                'title' => self::clean_text(isset($item['title']) ? $item['title'] : '', 180),
                'detail' => self::clean_text(isset($item['detail']) ? $item['detail'] : '', 900),
                'priority' => $priority,
                'scope' => $scope,
                'benefit' => self::clean_text(isset($item['benefit']) ? $item['benefit'] : '', 500),
                'implementation' => self::clean_text(isset($item['implementation']) ? $item['implementation'] : '', 600),
                'effort' => $effort,
                'disruption' => $disruption,
            );
        }

        if ($clean['summary'] === '' || ($require_recommendations && empty($clean['recommendations']))) {
            return new WP_Error('oria_report_incomplete', 'گزارش تحلیل بخش‌های ضروری را ندارد.');
        }
        return $clean;
    }

    private static function clean_string_list($values, $limit)
    {
        if (!is_array($values)) { return array(); }
        $clean = array();
        foreach (array_slice($values, 0, $limit) as $value) {
            if (!is_scalar($value)) { continue; }
            $value = self::clean_text($value, 700);
            if ($value !== '') { $clean[] = $value; }
        }
        return $clean;
    }

    private static function clean_text($value, $max)
    {
        if (!is_scalar($value)) { return ''; }
        $value = sanitize_textarea_field((string) $value);
        if (function_exists('mb_substr')) { return mb_substr($value, 0, $max); }
        return substr($value, 0, $max * 3);
    }

    private static function safe_error_code($error)
    {
        $code = is_wp_error($error) ? $error->get_error_code() : 'analysis_failed';
        return substr(sanitize_key($code), 0, 80);
    }

    private static function should_retry($error_code, $request_id)
    {
        if (!preg_match('/(?:transport|http_429|http_5\d\d)/', $error_code)) { return false; }
        $key = 'oria_analysis_retry_' . absint($request_id);
        $attempt = (int) get_transient($key);
        $limit = max(0, min(2, absint(ORIA_Settings::get('ai_retry_limit', 1))));
        if ($attempt >= $limit) { return false; }
        set_transient($key, $attempt + 1, DAY_IN_SECONDS);
        $args = array(absint($request_id), false);
        if (!wp_next_scheduled('oria_run_analysis', $args)) {
            wp_schedule_single_event(time() + 120, 'oria_run_analysis', $args);
        }
        return true;
    }

    private static function mark_request_failed($request_id)
    {
        global $wpdb;
        $table = ORIA_Database::table('requests');
        $wpdb->update($table, array('analysis_status' => 'failed'), array('id' => absint($request_id)), array('%s'), array('%d'));
    }

    private static function add_event($request_id, $type, array $data)
    {
        global $wpdb;
        $requests = ORIA_Database::table('requests');
        $customer_id = $wpdb->get_var($wpdb->prepare("SELECT customer_id FROM {$requests} WHERE id = %d", absint($request_id)));
        $events = ORIA_Database::table('events');
        $wpdb->insert($events, array(
            'request_id' => absint($request_id),
            'customer_id' => $customer_id ? absint($customer_id) : null,
            'actor_user_id' => null,
            'event_type' => sanitize_key($type),
            'event_data' => wp_json_encode($data),
            'created_at' => ORIA_Database::now(),
        ));
    }

    public static function latest_analysis($request_id)
    {
        global $wpdb;
        $table = ORIA_Database::table('analyses');
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE request_id = %d ORDER BY id DESC LIMIT 1", absint($request_id)));
    }

    public static function public_report($request_id, $token)
    {
        global $wpdb;
        $requests = ORIA_Database::table('requests');
        $analyses = ORIA_Database::table('analyses');
        $stored = hash_hmac('sha256', (string) $token, wp_salt('auth'));
        $request = $wpdb->get_row($wpdb->prepare(
            "SELECT id, ai_processing_consent, analysis_status FROM {$requests} WHERE id = %d AND public_token = %s LIMIT 1",
            absint($request_id), $stored
        ));
        if (!$request) {
            return new WP_Error('oria_report_not_found', 'درخواست یا توکن دسترسی معتبر نیست.', array('status' => 404));
        }

        $result = array(
            'request_id' => (int) $request->id,
            'status' => sanitize_key((string) $request->analysis_status),
            'analysis_status' => sanitize_key((string) $request->analysis_status),
            'report' => null,
        );

        // Search several completed attempts and tolerate both the current report schema
        // and legacy provider wrappers. A failed newest attempt must never hide a
        // previously persisted customer report.
        $completed_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT report_json, completed_at
             FROM {$analyses}
             WHERE request_id = %d AND status = %s AND report_json IS NOT NULL AND report_json <> ''
             ORDER BY id DESC LIMIT 12",
            (int) $request->id,
            'completed'
        ));

        $report_loaded = false;
        if (is_array($completed_rows)) {
            foreach ($completed_rows as $analysis) {
                if (empty($analysis->report_json)) { continue; }
                $decoded = json_decode((string) $analysis->report_json, true);
                if (is_string($decoded)) {
                    $decoded_again = json_decode($decoded, true);
                    if (is_array($decoded_again)) { $decoded = $decoded_again; }
                }
                if (isset($decoded['report']) && is_array($decoded['report'])) {
                    $decoded = $decoded['report'];
                } elseif (isset($decoded['data']['report']) && is_array($decoded['data']['report'])) {
                    $decoded = $decoded['data']['report'];
                } elseif (isset($decoded['result']['report']) && is_array($decoded['result']['report'])) {
                    $decoded = $decoded['result']['report'];
                } elseif (isset($decoded['analysis']['report']) && is_array($decoded['analysis']['report'])) {
                    $decoded = $decoded['analysis']['report'];
                }

                // Customer delivery accepts valid reports created before the
                // expanded schema. It does not require all new sections to exist.
                $normalized = self::normalize_report($decoded, false);
                if (is_wp_error($normalized)) { continue; }

                $result['report'] = $normalized;
                $result['status'] = 'completed';
                $result['analysis_status'] = 'completed';
                $result['report_updated_at'] = sanitize_text_field((string) $analysis->completed_at);
                $report_loaded = true;
                break;
            }
        }

        if (!$report_loaded) {
            $latest = $wpdb->get_row($wpdb->prepare(
                "SELECT status, error_code FROM {$analyses}
                 WHERE request_id = %d
                 ORDER BY id DESC LIMIT 1",
                (int) $request->id
            ));
            $latest_status = $latest ? sanitize_key((string) $latest->status) : '';

            if (in_array($latest_status, array('queued', 'processing', 'retrying', 'failed'), true)) {
                $result['status'] = $latest_status;
                $result['analysis_status'] = $latest_status;
            } elseif ($latest_status === 'completed' || sanitize_key((string) $request->analysis_status) === 'completed') {
                $result['status'] = 'report_unavailable';
                $result['analysis_status'] = 'report_unavailable';
                $result['report_error'] = 'completed_report_not_readable';
            } elseif (empty($request->ai_processing_consent)) {
                $result['status'] = 'not_consented';
                $result['analysis_status'] = 'not_consented';
            } elseif ($latest_status === '' && (empty($request->analysis_status) || sanitize_key((string) $request->analysis_status) === 'not_started')) {
                $result['status'] = 'queued';
                $result['analysis_status'] = 'queued';
            }
        }

        $response = rest_ensure_response($result);
        if ($response instanceof WP_REST_Response) {
            $response->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
            $response->header('Pragma', 'no-cache');
            $response->header('Expires', 'Wed, 11 Jan 1984 05:00:00 GMT');
        }
        return $response;
    }
}
