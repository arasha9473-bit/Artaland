<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Request_Service
{
    public static function register_routes()
    {
        register_rest_route('oria/v1', '/requests', array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'create_request'),
        ));

        register_rest_route('oria/v1', '/requests/(?P<id>\\d+)/images', array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'add_customer_images'),
            'args' => array('id' => array('validate_callback' => 'is_numeric')),
        ));
        register_rest_route('oria/v1', '/requests/(?P<id>\d+)/report', array(
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'request_report'),
            'args' => array('id' => array('validate_callback' => 'is_numeric')),
        ));

        register_rest_route('oria/v1', '/requests/(?P<id>\d+)/status', array(
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'request_status'),
            'args' => array(
                'id' => array('validate_callback' => 'is_numeric'),
            ),
        ));
        register_rest_route('oria/v1', '/requests/(?P<id>\d+)/followups', array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => array(__CLASS__, 'create_followup'),
            'args' => array('id' => array('validate_callback' => 'is_numeric')),
        ));
    }

    public static function create_request(WP_REST_Request $request)
    {
        global $wpdb;

        if (!ORIA_Settings::get('form_enabled', 1)) {
            return new WP_Error('oria_form_disabled', 'ثبت درخواست در حال حاضر غیرفعال است.', array('status' => 403));
        }

        $full_name = isset($request['full_name']) ? sanitize_text_field($request['full_name']) : '';
        $phone = ORIA_OTP_Service::normalize_phone($request['phone']);
        $verification_token = isset($request['verification_token']) ? sanitize_text_field($request['verification_token']) : '';
        $company = isset($request['company_name']) ? sanitize_text_field($request['company_name']) : '';
        $job_title = isset($request['job_title']) ? sanitize_text_field($request['job_title']) : '';
        $project_type = sanitize_key((string) $request->get_param('project_type'));
        $allowed_project_types = array('office', 'administrative_building', 'residential_apartment');
        if (!in_array($project_type, $allowed_project_types, true)) {
            return new WP_Error('oria_invalid_project_type', 'نوع ملک یا پروژه را انتخاب کنید.', array('status' => 400));
        }
        $form_data = $request->get_param('form_data');
        if (is_string($form_data)) {
            $decoded_form = json_decode($form_data, true);
            $form_data = is_array($decoded_form) ? $decoded_form : array();
        }

        if ($full_name === '' || !$phone || !is_array($form_data)) {
            return new WP_Error('oria_invalid_request', 'نام، شماره موبایل و اطلاعات پروژه را کامل وارد کنید.', array('status' => 400));
        }

        // Basic public-endpoint abuse protection, keyed by a salted IP hash.
        $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $ip_hash = hash_hmac('sha256', $client_ip, wp_salt('logged_in'));
        $rate_key = 'oria_req_create_' . substr($ip_hash, 0, 32);
        $rate_count = (int) get_transient($rate_key);
        if ($rate_count >= 10) {
            return new WP_Error('oria_request_rate_limit', 'تعداد درخواست‌های ثبت پروژه از این اتصال بیش از حد مجاز است. بعداً دوباره تلاش کنید.', array('status' => 429));
        }
        set_transient($rate_key, $rate_count + 1, HOUR_IN_SECONDS);

        if (empty($request['privacy_consent'])) {
            return new WP_Error('oria_privacy_consent_required', 'برای ثبت درخواست باید با سیاست حریم خصوصی موافقت کنید.', array('status' => 400));
        }

        $validated_fields = self::validate_form_data($form_data, $project_type);
        if (is_wp_error($validated_fields)) { return $validated_fields; }

        $preferences = $request->get_param('preferences');
        if (is_string($preferences)) {
            $decoded_preferences = json_decode($preferences, true);
            $preferences = is_array($decoded_preferences) ? $decoded_preferences : array();
        }
        if (!is_array($preferences)) { $preferences = array(); }
        $preferences = self::sanitize_preferences($preferences);

        try {
            $public_token = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            return new WP_Error('oria_random_failed', 'ساخت شناسه امن درخواست ممکن نشد.', array('status' => 500));
        }

        $customers_table = ORIA_Database::table('customers');
        $requests_table = ORIA_Database::table('requests');
        $events_table = ORIA_Database::table('events');
        $file_params = $request->get_file_params();
        if (empty($file_params) && !empty($_FILES['images'])) {
            $file_params = array('images' => $_FILES['images']);
        }
        $image_files = isset($file_params['images']) ? $file_params['images'] : array();

        $wpdb->query('START TRANSACTION');

        if (!ORIA_OTP_Service::consume_verification($phone, $verification_token)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('oria_phone_not_verified', 'ابتدا شماره موبایل را با کد پیامکی تأیید کنید.', array('status' => 403));
        }

        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$customers_table} WHERE phone = %s LIMIT 1",
            $phone
        ));

        $now = ORIA_Database::now();
        if ($customer) {
            $updated = $wpdb->update($customers_table, array(
                'full_name' => $full_name,
                'phone_verified' => 1,
                'company_name' => $company,
                'job_title' => $job_title,
                'updated_at' => $now,
            ), array('id' => (int) $customer->id));

            if ($updated === false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('oria_customer_save_failed', 'ذخیره اطلاعات مشتری انجام نشد.', array('status' => 500));
            }
            $customer_id = (int) $customer->id;
        } else {
            $inserted = $wpdb->insert($customers_table, array(
                'full_name' => $full_name,
                'phone' => $phone,
                'phone_verified' => 1,
                'company_name' => $company,
                'job_title' => $job_title,
                'source' => 'website',
                'created_at' => $now,
                'updated_at' => $now,
            ));

            if (!$inserted) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('oria_customer_create_failed', 'ثبت مشتری انجام نشد.', array('status' => 500));
            }
            $customer_id = (int) $wpdb->insert_id;
        }

        $city = isset($validated_fields['city']) ? sanitize_text_field((string) $validated_fields['city']) : '';
        $area_sqm = isset($validated_fields['area_sqm']) && is_numeric($validated_fields['area_sqm']) ? (float) $validated_fields['area_sqm'] : null;

        $lead_score = ORIA_Lead_Scoring::calculate($validated_fields, $preferences);

        $inserted = $wpdb->insert($requests_table, array(
            'public_token' => hash_hmac('sha256', $public_token, wp_salt('auth')),
            'customer_id' => $customer_id,
            'status' => 'submitted',
            'lead_score' => $lead_score,
            'project_type' => $project_type,
            'city' => $city,
            'area_sqm' => $area_sqm,
            'form_data' => wp_json_encode($validated_fields),
            'preferences' => wp_json_encode($preferences),
            'privacy_consent' => 1,
            'ai_processing_consent' => !empty($request['ai_processing_consent']) ? 1 : 0,
            'analysis_status' => 'not_started',
            'created_at' => $now,
            'updated_at' => $now,
        ));

        if (!$inserted) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('oria_request_create_failed', 'ثبت درخواست پروژه انجام نشد.', array('status' => 500));
        }

        $request_id = (int) $wpdb->insert_id;

        $stored_images = ORIA_Media_Storage::store_for_request($request_id, $image_files);
        if (is_wp_error($stored_images)) {
            $wpdb->query('ROLLBACK');
            return $stored_images;
        }

        $event_inserted = $wpdb->insert($events_table, array(
            'request_id' => $request_id,
            'customer_id' => $customer_id,
            'actor_user_id' => null,
            'event_type' => 'request_created',
            'event_data' => wp_json_encode(array('source' => 'website')),
            'created_at' => $now,
        ));

        if (!$event_inserted) {
            $wpdb->query('ROLLBACK');
            ORIA_Media_Storage::delete_by_request($request_id);
            return new WP_Error('oria_event_create_failed', 'ثبت سابقه درخواست انجام نشد.', array('status' => 500));
        }

        $wpdb->query('COMMIT');

        $customer_data = array(
            'id' => $customer_id,
            'full_name' => $full_name,
            'phone' => $phone,
            'company_name' => $company,
            'job_title' => $job_title,
        );
        $request_data = array(
            'id' => $request_id,
            'status' => 'submitted',
            'city' => $city,
            'area_sqm' => $area_sqm,
            'form_data' => $validated_fields,
        );

        // Notifications are post-commit side effects; an SMS failure must not
        // roll back an otherwise successfully recorded project request.
        ORIA_Analysis_Engine::queue($request_id);
        $analysis_status = $wpdb->get_var($wpdb->prepare("SELECT analysis_status FROM {$requests_table} WHERE id = %d", $request_id));
        ORIA_Notifications::customer_request_received($customer_data, $request_data);
        ORIA_Notifications::admin_new_request($customer_data, $request_data);

        return new WP_REST_Response(array(
            'success' => true,
            'request_id' => $request_id,
            'request_token' => $public_token,
            'image_count' => (int) $stored_images,
            'analysis_status' => $analysis_status ? $analysis_status : 'not_started',
            'status' => 'submitted',
            'message' => 'درخواست شما با موفقیت ثبت شد.',
        ), 201);
    }

    public static function request_report(WP_REST_Request $request)
    {
        $id = absint($request['id']);
        $token = sanitize_text_field((string) $request->get_header('x-oria-request-token'));
        if ($token === '') { $token = sanitize_text_field((string) $request->get_param('request_token')); }
        if (!$id || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return new WP_Error('oria_invalid_request_token', 'شناسه درخواست یا توکن معتبر نیست.', array('status' => 400));
        }

        return ORIA_Analysis_Engine::public_report($id, $token);
    }

    public static function request_status(WP_REST_Request $request)
    {
        global $wpdb;

        $id = absint($request['id']);
        $token = sanitize_text_field((string) $request->get_header('x-oria-request-token'));
        if ($token === '') { $token = sanitize_text_field((string) $request->get_param('request_token')); }
        if (!$id || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return new WP_Error('oria_invalid_request_token', 'شناسه درخواست یا توکن معتبر نیست.', array('status' => 400));
        }

        $table = ORIA_Database::table('requests');
        $stored = hash_hmac('sha256', $token, wp_salt('auth'));
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, analysis_status, created_at, updated_at FROM {$table} WHERE id = %d AND public_token = %s LIMIT 1",
            $id,
            $stored
        ));

        if (!$row) {
            return new WP_Error('oria_request_not_found', 'درخواستی با این مشخصات پیدا نشد.', array('status' => 404));
        }

        $media_table = ORIA_Database::table('media');
        $image_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$media_table} WHERE request_id = %d",
            $id
        ));

        return rest_ensure_response(array(
            'request_id' => (int) $row->id,
            'status' => $row->status,
            'analysis_status' => $row->analysis_status,
            'image_count' => $image_count,
            'additional_images_remaining' => max(0, ORIA_Media_Storage::MAX_TOTAL_FILES - $image_count),
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ));
    }

    public static function add_customer_images(WP_REST_Request $request)
    {
        global $wpdb;

        $id = absint($request['id']);
        $token = sanitize_text_field((string) $request->get_header('x-oria-request-token'));
        if ($token === '') { $token = sanitize_text_field((string) $request->get_param('request_token')); }
        if (!$id || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return new WP_Error('oria_invalid_request_token', 'شناسه درخواست یا توکن معتبر نیست.', array('status' => 400));
        }

        $rate_key = 'oria_customer_images_' . $id . '_' . substr(hash_hmac('sha256', $token, wp_salt('auth')), 0, 16);
        $rate_count = (int) get_transient($rate_key);
        if ($rate_count >= 3) {
            return new WP_Error('oria_image_rate_limit', 'تعداد دفعات افزودن تصویر در این بازه بیش از حد مجاز است. بعداً دوباره تلاش کنید.', array('status' => 429));
        }

        $file_params = $request->get_file_params();
        if (empty($file_params) && !empty($_FILES['images'])) {
            $file_params = array('images' => $_FILES['images']);
        }
        $image_files = isset($file_params['images']) ? $file_params['images'] : array();
        $normalized_files = ORIA_Media_Storage::normalize_files($image_files);
        if (empty($normalized_files)) {
            return new WP_Error('oria_images_required', 'حداقل یک تصویر برای افزودن انتخاب کنید.', array('status' => 400));
        }
        if (count($normalized_files) > ORIA_Media_Storage::MAX_ADDITIONAL_BATCH) {
            return new WP_Error('oria_too_many_images', 'در هر بار حداکثر سه تصویر تکمیلی می‌توانید ارسال کنید.', array('status' => 400));
        }

        $requests_table = ORIA_Database::table('requests');
        $media_table = ORIA_Database::table('media');
        $events_table = ORIA_Database::table('events');
        $stored_token = hash_hmac('sha256', $token, wp_salt('auth'));

        // Lock the request row so simultaneous uploads cannot exceed the
        // six-image lifetime cap for this project.
        $wpdb->query('START TRANSACTION');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, customer_id FROM {$requests_table} WHERE id = %d AND public_token = %s LIMIT 1 FOR UPDATE",
            $id,
            $stored_token
        ));
        if (!$row) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('oria_request_not_found', 'درخواستی با این مشخصات پیدا نشد.', array('status' => 404));
        }

        $current_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$media_table} WHERE request_id = %d",
            $id
        ));
        $remaining = max(0, ORIA_Media_Storage::MAX_TOTAL_FILES - $current_count);
        if (count($normalized_files) > $remaining) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('oria_image_capacity_reached', 'برای این درخواست فقط ' . $remaining . ' تصویر دیگر قابل افزودن است.', array('status' => 400));
        }

        $event_inserted = $wpdb->insert($events_table, array(
            'request_id' => $id,
            'customer_id' => (int) $row->customer_id,
            'actor_user_id' => null,
            'event_type' => 'customer_images_added',
            'event_data' => wp_json_encode(array(
                'note' => count($normalized_files) . ' تصویر تکمیلی توسط مشتری ارسال شد. این تصاویر برای بررسی انسانی هستند و به سرویس هوش مصنوعی ارسال نمی‌شوند.',
                'image_count' => count($normalized_files),
                'ai_processing' => false,
            )),
            'created_at' => ORIA_Database::now(),
        ));
        if (!$event_inserted) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('oria_image_event_failed', 'ثبت سابقه ارسال تصاویر انجام نشد. دوباره تلاش کنید.', array('status' => 500));
        }

        $stored = ORIA_Media_Storage::store_for_request($id, $image_files, 'customer_additional');
        if (is_wp_error($stored)) {
            $wpdb->query('ROLLBACK');
            return $stored;
        }

        $wpdb->query('COMMIT');
        set_transient($rate_key, $rate_count + 1, HOUR_IN_SECONDS);

        $total = $current_count + (int) $stored;
        return rest_ensure_response(array(
            'success' => true,
            'added' => (int) $stored,
            'image_count' => $total,
            'additional_images_remaining' => max(0, ORIA_Media_Storage::MAX_TOTAL_FILES - $total),
            'message' => 'تصاویر تکمیلی با موفقیت و به‌صورت خصوصی ذخیره شدند. این تصاویر فقط برای بررسی تیم آرتالند هستند و به سرویس هوش مصنوعی ارسال نمی‌شوند.',
        ));
    }

    public static function create_followup(WP_REST_Request $request)
    {
        global $wpdb;

        $id = absint($request['id']);
        $token = sanitize_text_field((string) $request->get_header('x-oria-request-token'));
        if ($token === '') { $token = sanitize_text_field((string) $request->get_param('request_token')); }
        if (!$id || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return new WP_Error('oria_invalid_request_token', 'شناسه درخواست یا توکن معتبر نیست.', array('status' => 400));
        }

        $requests_table = ORIA_Database::table('requests');
        $events_table = ORIA_Database::table('events');
        $stored_token = hash_hmac('sha256', $token, wp_salt('auth'));
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, customer_id FROM {$requests_table} WHERE id = %d AND public_token = %s LIMIT 1",
            $id,
            $stored_token
        ));
        if (!$row) {
            return new WP_Error('oria_request_not_found', 'درخواستی با این مشخصات پیدا نشد.', array('status' => 404));
        }

        $rate_key = 'oria_followup_' . $id . '_' . substr(hash('sha256', $token), 0, 20);
        $rate_count = (int) get_transient($rate_key);
        if ($rate_count >= 5) {
            return new WP_Error('oria_followup_rate_limit', 'تعداد پیام‌ها و درخواست‌های تماس در بازه کوتاه بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.', array('status' => 429));
        }

        $message = isset($request['message']) ? sanitize_textarea_field((string) $request['message']) : '';
        $length = preg_match_all('/./us', $message, $message_chars);
        if ($length === false) { $length = strlen($message); }
        if ($length > 1200) {
            return new WP_Error('oria_followup_message_too_long', 'متن پیام نباید بیشتر از ۱۲۰۰ نویسه باشد.', array('status' => 400));
        }

        $callback_window = isset($request['callback_window']) ? sanitize_key((string) $request['callback_window']) : '';
        $windows = array(
            'morning' => 'صبح',
            'afternoon' => 'بعدازظهر',
            'evening' => 'عصر',
            'anytime' => 'هر زمان در ساعات کاری',
        );
        if ($callback_window !== '' && !isset($windows[$callback_window])) {
            return new WP_Error('oria_invalid_callback_window', 'بازه زمانی انتخاب‌شده معتبر نیست.', array('status' => 400));
        }
        if ($message === '' && $callback_window === '') {
            return new WP_Error('oria_followup_empty', 'پیام خود را بنویسید یا بازه زمانی تماس را انتخاب کنید.', array('status' => 400));
        }

        $parts = array();
        if ($message !== '') { $parts[] = 'پیام مشتری: ' . $message; }
        if ($callback_window !== '') { $parts[] = 'درخواست تماس مجدد: ' . $windows[$callback_window]; }
        $note = implode(' | ', $parts);

        $inserted = $wpdb->insert($events_table, array(
            'request_id' => $id,
            'customer_id' => (int) $row->customer_id,
            'actor_user_id' => null,
            'event_type' => 'customer_followup',
            'event_data' => wp_json_encode(array(
                'note' => $note,
                'message' => $message,
                'callback_window' => $callback_window,
            )),
            'created_at' => ORIA_Database::now(),
        ));
        if (!$inserted) {
            return new WP_Error('oria_followup_save_failed', 'ثبت پیام انجام نشد. لطفاً دوباره تلاش کنید.', array('status' => 500));
        }

        set_transient($rate_key, $rate_count + 1, 15 * MINUTE_IN_SECONDS);
        return rest_ensure_response(array(
            'success' => true,
            'message' => 'پیام شما برای تیم آرتالند ثبت شد. در صورت درخواست تماس، کارشناسان پس از بررسی درخواست برای هماهنگی با شما اقدام می‌کنند.',
        ));
    }

    private static function validate_form_data(array $form_data, $project_type = 'office')
    {
        $fields = ORIA_Settings::form_fields(false);
        $validated = array();

        foreach ($fields as $field) {
            $key = isset($field['key']) ? sanitize_key($field['key']) : '';
            if ($key === '') { continue; }
            $scope = isset($field['project_types']) && is_array($field['project_types']) ? $field['project_types'] : array('all');
            if (!in_array('all', $scope, true) && !in_array($project_type, $scope, true)) { continue; }

            $has_value = array_key_exists($key, $form_data);
            $raw = $has_value ? $form_data[$key] : null;

            if (!empty($field['required']) && (!$has_value || $raw === '' || $raw === null)) {
                return new WP_Error('oria_required_field', 'تکمیل فیلد «' . sanitize_text_field($field['label']) . '» الزامی است.', array('status' => 400));
            }

            if (!$has_value || $raw === null || $raw === '') { continue; }
            $type = isset($field['type']) ? $field['type'] : 'text';

            if ($type === 'image_multi_select') {
                if (!is_array($raw)) {
                    return new WP_Error('oria_invalid_field_value', 'مقدار یکی از گزینه‌های تصویری معتبر نیست.', array('status' => 400));
                }
                $options = isset($field['options']) && is_array($field['options']) ? $field['options'] : array();
                $allowed_values = array();
                foreach ($options as $option) {
                    $parts = explode('|', (string) $option);
                    $allowed_values[] = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : trim($parts[0]);
                }
                $clean_values = array();
                foreach ($raw as $raw_value) {
                    if (!is_scalar($raw_value)) { continue; }
                    $choice = sanitize_text_field((string) $raw_value);
                    if (!in_array($choice, $allowed_values, true)) {
                        return new WP_Error('oria_invalid_select', 'یکی از گزینه‌های تصویری انتخاب‌شده معتبر نیست.', array('status' => 400));
                    }
                    if (!in_array($choice, $clean_values, true)) { $clean_values[] = $choice; }
                }
                if (!empty($field['required']) && empty($clean_values)) {
                    return new WP_Error('oria_required_field', 'حداقل یک گزینه برای فیلد «' . sanitize_text_field($field['label']) . '» انتخاب کنید.', array('status' => 400));
                }
                $validated[$key] = $clean_values;
                continue;
            }

            if (!is_scalar($raw)) {
                return new WP_Error('oria_invalid_field_value', 'مقدار یکی از فیلدهای فرم معتبر نیست.', array('status' => 400));
            }
            $value = '';

            switch ($type) {
                case 'textarea':
                    $value = sanitize_textarea_field((string) $raw);
                    break;
                case 'number':
                    if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 1000000) {
                        return new WP_Error('oria_invalid_number', 'یکی از مقادیر عددی فرم معتبر نیست.', array('status' => 400));
                    }
                    $value = (string) (0 + $raw);
                    break;
                case 'email':
                    $value = sanitize_email((string) $raw);
                    if (!is_email($value)) {
                        return new WP_Error('oria_invalid_email', 'یکی از نشانی‌های ایمیل معتبر نیست.', array('status' => 400));
                    }
                    break;
                case 'tel':
                    $value = ORIA_OTP_Service::normalize_phone((string) $raw);
                    if (!$value) {
                        return new WP_Error('oria_invalid_field_phone', 'یکی از شماره‌های تلفن معتبر نیست.', array('status' => 400));
                    }
                    break;
                case 'select':
                case 'image_select':
                    $value = sanitize_text_field((string) $raw);
                    $options = isset($field['options']) && is_array($field['options']) ? $field['options'] : array();
                    $allowed_values = array();
                    foreach ($options as $option) {
                        $parts = explode('|', (string) $option);
                        $allowed_values[] = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : trim($parts[0]);
                    }
                    if (!in_array($value, $allowed_values, true)) {
                        return new WP_Error('oria_invalid_select', 'یکی از گزینه‌های انتخاب‌شده معتبر نیست.', array('status' => 400));
                    }
                    break;
                case 'checkbox':
                    if (!empty($field['required']) && empty($raw)) {
                        return new WP_Error('oria_required_checkbox', 'برای فیلد «' . sanitize_text_field($field['label']) . '» باید گزینه را انتخاب کنید.', array('status' => 400));
                    }
                    $value = !empty($raw) ? 1 : 0;
                    break;
                default:
                    $value = sanitize_text_field((string) $raw);
                    break;
            }

            if (!empty($field['required']) && $value === '') {
                return new WP_Error('oria_required_field', 'تکمیل فیلد «' . sanitize_text_field($field['label']) . '» الزامی است.', array('status' => 400));
            }

            $validated[$key] = $value;
        }

        return $validated;
    }

    private static function sanitize_preferences(array $preferences)
    {
        $allowed = array('budget_range', 'preferred_style', 'renovation_level', 'preferred_start', 'project_goal');
        $clean = array();
        foreach ($allowed as $key) {
            if (isset($preferences[$key]) && is_scalar($preferences[$key])) {
                $clean[$key] = sanitize_text_field((string) $preferences[$key]);
            }
        }
        return $clean;
    }
}
