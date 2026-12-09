<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_OTP_Service
{
    public static function register_routes()
    {
        register_rest_route('oria/v1', '/form-config', array(
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'form_config'),
        ));
        register_rest_route('oria/v1', '/otp/send', array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'send_code'),
        ));
        register_rest_route('oria/v1', '/otp/verify', array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'verify_code'),
        ));
    }

    private static function visual_image_source($relative_path)
    {
        $relative_path = ltrim(str_replace('\\\\', '/', (string) $relative_path), '/');
        if (strpos($relative_path, 'assets/images/') !== 0) { return ''; }
        $file = ORIA_PATH . $relative_path;
        if (!is_file($file) || !is_readable($file)) { return ''; }
        $contents = file_get_contents($file);
        if (is_string($contents) && preg_match('/<image\\b[^>]*\\bhref=["\\']data:image\\/webp;base64,([A-Za-z0-9+\\/=]+)["\\']/i', $contents, $matches)) {
            return 'data:image/webp;base64,' . $matches[1];
        }
        return esc_url_raw(ORIA_URL . $relative_path . '?ver=' . rawurlencode(ORIA_VERSION));
    }

    public static function form_config()
    {
        $fields = ORIA_Settings::form_fields(false);
        $public_fields = array();
        foreach ($fields as $field) {
            if (empty($field['key']) || empty($field['label'])) { continue; }
            $scope = isset($field['project_types']) && is_array($field['project_types']) ? array_values(array_map('sanitize_key', $field['project_types'])) : array('all');
            $section = isset($field['section']) ? sanitize_key($field['section']) : 'property';
            $public_options = array();
            if (isset($field['options']) && is_array($field['options'])) {
                foreach ($field['options'] as $raw_option) {
                    $parts = explode('|', sanitize_text_field((string) $raw_option), 3);
                    if (count($parts) === 3) {
                        $image_path = ltrim(trim($parts[2]), '/');
                        $local_file = ORIA_PATH . $image_path;
                        if (strpos($image_path, 'assets/images/') === 0 && is_file($local_file)) {
                            $parts[2] = self::visual_image_source($image_path);
                        } else {
                            $parts[2] = '';
                        }
                    }
                    $public_options[] = implode('|', $parts);
                }
            }
            $public_fields[] = array(
                'key' => sanitize_key($field['key']),
                'label' => sanitize_text_field($field['label']),
                'type' => sanitize_key($field['type']),
                'section' => $section,
                'project_types' => $scope,
                'required' => !empty($field['required']),
                'options' => $public_options,
            );
        }

        $response = rest_ensure_response(array(
            'form_enabled' => (bool) ORIA_Settings::get('form_enabled', 1),
            'max_images' => 3,
            'fields' => $public_fields,
            'phone_verification_required' => true,
        ));
        if ($response instanceof WP_REST_Response) {
            $response->header('Cache-Control', 'public, no-store, no-cache, must-revalidate, max-age=0');
            $response->header('Pragma', 'no-cache');
        }
        return $response;
    }

    public static function send_code(WP_REST_Request $request)
    {
        global $wpdb;

        if (!ORIA_Settings::get('form_enabled', 1)) {
            return new WP_Error('oria_form_disabled', 'ثبت درخواست در حال حاضر غیرفعال است.', array('status' => 403));
        }

        $phone = self::normalize_phone($request->get_param('phone'));
        if (!$phone) {
            return new WP_Error('oria_invalid_phone', 'شماره موبایل معتبر وارد کنید.', array('status' => 400));
        }

        $settings = ORIA_Settings::all();
        $body_id = absint($settings['sms_otp_body_id']);
        if (empty($settings['sms_enabled']) || !$body_id) {
            return new WP_Error('oria_otp_not_configured', 'سرویس پیامک یا پترن کد تأیید هنوز تنظیم نشده است.', array('status' => 503));
        }

        $phone_hash = self::hash_identifier($phone);
        $ip_hash = self::hash_identifier(self::client_ip());
        if (get_transient('oria_otp_cooldown_' . $phone_hash)) {
            return new WP_Error('oria_otp_cooldown', 'برای ارسال مجدد کد کمی صبر کنید.', array('status' => 429));
        }
        if (!self::increment_limit('send_phone_' . $phone_hash, 5, HOUR_IN_SECONDS)
            || !self::increment_limit('send_ip_' . $ip_hash, 15, HOUR_IN_SECONDS)) {
            return new WP_Error('oria_otp_rate_limit', 'تعداد درخواست‌های دریافت کد بیش از حد مجاز است. بعداً دوباره تلاش کنید.', array('status' => 429));
        }

        try {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $challenge_token = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            return new WP_Error('oria_random_failed', 'ساخت کد امنیتی ممکن نشد.', array('status' => 500));
        }

        $send = ORIA_Melipayamak::send_pattern($phone, array($code), $body_id, 'otp');
        if (is_wp_error($send)) { return $send; }

        $otp_table = ORIA_Database::table('otp');
        $ttl = max(1, absint($settings['otp_ttl_minutes'])) * MINUTE_IN_SECONDS;
        $expires = gmdate('Y-m-d H:i:s', time() + $ttl);

        // A new code invalidates both pending challenges and verified tokens
        // that have not yet been consumed.
        $wpdb->query($wpdb->prepare(
            "UPDATE {$otp_table}
             SET status = %s
             WHERE phone = %s AND purpose = %s AND status IN (%s, %s)",
            'superseded',
            $phone,
            'request_verification',
            'pending',
            'verified'
        ));

        $inserted = $wpdb->insert($otp_table, array(
            'phone' => $phone,
            'code_hash' => self::hash_code($code),
            'challenge_hash' => self::hash_code($challenge_token),
            'verification_hash' => null,
            'purpose' => 'request_verification',
            'attempts' => 0,
            'status' => 'pending',
            'provider_message_id' => sanitize_text_field($send['message_id']),
            'expires_at' => $expires,
            'verified_at' => null,
            'created_at' => ORIA_Database::now(),
        ));

        if (!$inserted) {
            return new WP_Error('oria_otp_save_failed', 'کد ارسال شد اما ثبت وضعیت آن ممکن نشد؛ با پشتیبانی تماس بگیرید.', array('status' => 500));
        }

        set_transient('oria_otp_cooldown_' . $phone_hash, 1, max(30, absint($settings['otp_resend_seconds'])));

        return new WP_REST_Response(array(
            'success' => true,
            'challenge_token' => $challenge_token,
            'expires_in' => $ttl,
            'resend_after' => max(30, absint($settings['otp_resend_seconds'])),
            'message' => 'کد تأیید ارسال شد.',
        ), 201);
    }

    public static function verify_code(WP_REST_Request $request)
    {
        global $wpdb;

        $phone = self::normalize_phone($request->get_param('phone'));
        $code = preg_replace('/\D+/', '', self::ascii_digits((string) $request->get_param('code')));
        $challenge = sanitize_text_field((string) $request->get_param('challenge_token'));

        if (!$phone || !preg_match('/^\d{6}$/', $code) || !preg_match('/^[a-f0-9]{64}$/', $challenge)) {
            return new WP_Error('oria_invalid_otp_payload', 'اطلاعات تأیید شماره موبایل معتبر نیست.', array('status' => 400));
        }

        $ip_hash = self::hash_identifier(self::client_ip());
        if (!self::increment_limit('verify_ip_' . $ip_hash, 20, 15 * MINUTE_IN_SECONDS)) {
            return new WP_Error('oria_verify_rate_limit', 'تعداد تلاش‌های تأیید بیش از حد مجاز است.', array('status' => 429));
        }

        $table = ORIA_Database::table('otp');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE phone = %s AND purpose = %s AND status = %s ORDER BY id DESC LIMIT 1",
            $phone, 'request_verification', 'pending'
        ));

        if (!$row || !hash_equals((string) $row->challenge_hash, self::hash_code($challenge))) {
            return new WP_Error('oria_otp_not_found', 'کد تأیید معتبر نیست یا منقضی شده است.', array('status' => 400));
        }

        if (strtotime($row->expires_at . ' UTC') < time()) {
            $wpdb->update($table, array('status' => 'expired'), array('id' => (int) $row->id), array('%s'), array('%d'));
            return new WP_Error('oria_otp_expired', 'مهلت کد تأیید به پایان رسیده است؛ کد جدید دریافت کنید.', array('status' => 410));
        }

        $max_attempts = max(3, min(10, absint(ORIA_Settings::get('otp_max_attempts', 5))));
        if ((int) $row->attempts >= $max_attempts) {
            $wpdb->update($table, array('status' => 'locked'), array('id' => (int) $row->id), array('%s'), array('%d'));
            return new WP_Error('oria_otp_locked', 'تعداد تلاش‌های مجاز تمام شده است؛ کد جدید دریافت کنید.', array('status' => 429));
        }

        $wpdb->query($wpdb->prepare("UPDATE {$table} SET attempts = attempts + 1 WHERE id = %d", (int) $row->id));
        if (!hash_equals((string) $row->code_hash, self::hash_code($code))) {
            $new_attempts = (int) $row->attempts + 1;
            if ($new_attempts >= $max_attempts) {
                $wpdb->update($table, array('status' => 'locked'), array('id' => (int) $row->id), array('%s'), array('%d'));
            }
            return new WP_Error('oria_otp_incorrect', 'کد واردشده صحیح نیست.', array('status' => 400));
        }

        try {
            $verification_token = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            return new WP_Error('oria_random_failed', 'ساخت توکن تأیید ممکن نشد.', array('status' => 500));
        }

        $verified = $wpdb->update($table, array(
            'status' => 'verified',
            'verification_hash' => self::hash_code($verification_token),
            'verified_at' => ORIA_Database::now(),
        ), array('id' => (int) $row->id, 'status' => 'pending'), array('%s', '%s', '%s'), array('%d', '%s'));

        if ($verified !== 1) {
            return new WP_Error('oria_otp_race', 'این کد قبلاً بررسی شده است؛ کد جدید دریافت کنید.', array('status' => 409));
        }

        return rest_ensure_response(array(
            'success' => true,
            'verified' => true,
            'verification_token' => $verification_token,
            'message' => 'شماره موبایل با موفقیت تأیید شد.',
        ));
    }

    /**
     * One-time claim for the future request-creation endpoint.
     * A verified token cannot be reused for multiple submissions.
     */
    public static function consume_verification($phone, $verification_token)
    {
        global $wpdb;

        $phone = self::normalize_phone($phone);
        $verification_token = sanitize_text_field((string) $verification_token);
        if (!$phone || !preg_match('/^[a-f0-9]{64}$/', $verification_token)) { return false; }

        $table = ORIA_Database::table('otp');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE phone = %s AND purpose = %s AND status = %s ORDER BY id DESC LIMIT 1",
            $phone, 'request_verification', 'verified'
        ));

        if (!$row || empty($row->verification_hash) || !hash_equals((string) $row->verification_hash, self::hash_code($verification_token))) {
            return false;
        }

        if (empty($row->verified_at) || strtotime($row->verified_at . ' UTC') < time() - (30 * MINUTE_IN_SECONDS)) {
            $wpdb->update($table, array('status' => 'expired'), array('id' => (int) $row->id), array('%s'), array('%d'));
            return false;
        }

        $updated = $wpdb->update($table, array('status' => 'consumed'), array('id' => (int) $row->id, 'status' => 'verified'), array('%s'), array('%d', '%s'));
        return $updated === 1;
    }

    public static function normalize_phone($phone)
    {
        $phone = self::ascii_digits((string) $phone);
        $phone = preg_replace('/[\s\-\(\)\.]+/', '', $phone);
        $phone = preg_replace('/[^0-9+]/', '', $phone);
        if (strpos($phone, '+') === 0) { $phone = substr($phone, 1); }
        if (strpos($phone, '0098') === 0) {
            $phone = '0' . substr($phone, 4);
        } elseif (strpos($phone, '98') === 0 && strlen($phone) === 12) {
            $phone = '0' . substr($phone, 2);
        }
        return preg_match('/^09\d{9}$/', $phone) ? $phone : false;
    }

    private static function ascii_digits($value)
    {
        return strtr($value, array(
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ));
    }

    private static function hash_code($value)
    {
        return hash_hmac('sha256', (string) $value, wp_salt('auth'));
    }

    private static function hash_identifier($value)
    {
        return hash_hmac('sha256', (string) $value, wp_salt('logged_in'));
    }

    private static function client_ip()
    {
        // X-Forwarded-For is not trusted by default; configure trusted proxies separately.
        return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
    }

    private static function increment_limit($key, $limit, $ttl)
    {
        $transient_key = 'oria_rl_' . $key;
        $count = (int) get_transient($transient_key);
        if ($count >= $limit) { return false; }
        set_transient($transient_key, $count + 1, $ttl);
        return true;
    }
}
