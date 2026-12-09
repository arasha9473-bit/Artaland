<?php
if (!defined('ABSPATH')) {
    exit;
}

final class ORIA_Settings
{
    const OPTION_KEY = 'oria_settings';
    const FIELDS_KEY = 'oria_form_fields';

    public static function init()
    {
        add_action('admin_post_oria_save_settings', array(__CLASS__, 'handle_save'));
        add_action('admin_post_oria_send_test_pattern', array(__CLASS__, 'handle_test_pattern'));
    }

    public static function default_settings()
    {
        return array(
            'form_enabled' => 1,
            'max_images' => 3,
            'theme_gold' => '#C9A646',
            'theme_black' => '#111714',
            'theme_green' => '#087A55',
            'sms_enabled' => 0,
            'sms_username' => '',
            'sms_password' => '',
            'sms_pattern_code' => '',
            'sms_sender_number' => '',
            'sms_pattern_separator' => ';',
            'sms_otp_body_id' => '',
            'sms_customer_request_enabled' => 0,
            'sms_customer_request_body_id' => '',
            'sms_customer_request_values' => '{{name}};{{request_id}}',
            'sms_admin_new_request_enabled' => 0,
            'sms_admin_new_request_body_id' => '',
            'sms_admin_phones' => '',
            'sms_admin_new_request_values' => '{{name}};{{phone}};{{request_id}}',
            'otp_length' => 6,
            'otp_ttl_minutes' => 5,
            'otp_resend_seconds' => 60,
            'otp_max_attempts' => 5,
            'ai_provider' => 'gapgpt',
            'ai_model' => 'qwen/qwen3.8-27b',
            'gapgpt_model' => 'gpt-4o-mini',
            'gapgpt_api_key' => '',
            'ai_api_key' => '',
            'gemini_model' => 'gemini-3.5-flash-lite',
            'ai_auto_analyze' => 1,
            'ai_retry_limit' => 1,
            'ai_timeout_seconds' => 90,
            'gemini_api_key' => '',
            'image_retention_days' => 90,
            'incomplete_retention_days' => 30,
            'contact_box_enabled' => 1,
            'contact_title' => 'برای ادامه مسیر بازسازی، با مشاور آرتالند در ارتباط باشید',
            'contact_description' => 'برای دریافت مشاوره، بررسی حضوری یا هماهنگی جلسه، یکی از راه‌های ارتباطی زیر را انتخاب کنید.',
            'contact_methods' => '',
        );
    }

    public static function contact_methods()
    {
        $raw = (string) self::get('contact_methods', '');
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $methods = array();
        $defaults = array(
            'phone' => 'تماس تلفنی',
            'whatsapp' => 'واتساپ',
            'email' => 'ایمیل',
            'url' => 'صفحه مشاوره',
        );

        foreach ($lines as $line) {
            $parts = array_map('trim', explode('|', (string) $line, 4));
            if (count($parts) < 3) { continue; }
            $type = sanitize_key($parts[0]);
            if (!isset($defaults[$type])) { continue; }
            $title = sanitize_text_field($parts[1]);
            $value = trim($parts[2]);
            $button = isset($parts[3]) ? sanitize_text_field($parts[3]) : '';
            if ($title === '' || $value === '') { continue; }

            $href = '';
            $external = false;
            if ($type === 'phone') {
                $number = preg_replace('/[^0-9+]/', '', $value);
                $number = preg_replace('/(?!^)\+/', '', $number);
                if (strlen(preg_replace('/\D/', '', $number)) < 7) { continue; }
                $href = 'tel:' . $number;
                $value = $number;
            } elseif ($type === 'whatsapp') {
                $number = preg_replace('/\D/', '', $value);
                if (strpos($number, '00') === 0) { $number = substr($number, 2); }
                if (strlen($number) < 8 || strlen($number) > 15) { continue; }
                $href = 'https://wa.me/' . $number;
                $value = $number;
                $external = true;
            } elseif ($type === 'email') {
                $email = sanitize_email($value);
                if (!$email || !is_email($email)) { continue; }
                $href = 'mailto:' . $email;
                $value = $email;
            } elseif ($type === 'url') {
                $url = esc_url_raw($value, array('http', 'https'));
                $scheme = $url ? strtolower((string) wp_parse_url($url, PHP_URL_SCHEME)) : '';
                if (!$url || !in_array($scheme, array('http', 'https'), true)) { continue; }
                $href = $url;
                $value = $url;
                $external = true;
            }

            $methods[] = array(
                'type' => $type,
                'title' => $title,
                'value' => $value,
                'button' => $button !== '' ? $button : $defaults[$type],
                'href' => $href,
                'external' => $external,
            );
        }
        return $methods;
    }

    public static function default_fields()
    {
        $office_image = 'assets/images/photos/office-open-plan.svg';
        $building_image = 'assets/images/photos/building-exterior.svg';
        $home_image = 'assets/images/photos/apartment-living.svg';
        $meeting_image = 'assets/images/photos/office-meeting.svg';
        $clean_image = 'assets/images/photos/office-executive.svg';
        $warm_image = 'assets/images/photos/apartment-living.svg';
        $open_office_image = 'assets/images/photos/office-open-plan.svg';
        $private_office_image = 'assets/images/photos/office-executive.svg';
        $lobby_image = 'assets/images/photos/reception-lobby.svg';
        $corridor_image = 'assets/images/photos/office-meeting.svg';
        $facade_image = 'assets/images/photos/building-exterior.svg';
        $kitchen_image = 'assets/images/photos/apartment-kitchen.svg';
        $bedroom_image = 'assets/images/photos/apartment-bedroom.svg';
        $bathroom_image = 'assets/images/photos/apartment-bathroom.svg';
        $occupied_image = 'assets/images/photos/apartment-living.svg';
        $vacant_image = 'assets/images/photos/apartment-bedroom.svg';
        $new_unit_image = 'assets/images/photos/reception-lobby.svg';
        $industrial_image = 'assets/images/photos/office-meeting.svg';
        $classic_image = 'assets/images/photos/office-executive.svg';
        $functional_image = 'assets/images/photos/office-open-plan.svg';
        $warm_style_image = 'assets/images/photos/apartment-living.svg';

        return array(
            array('key' => 'company_name', 'label' => 'نام شرکت یا مجموعه', 'type' => 'text', 'section' => 'contact', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array()),
            array('key' => 'job_title', 'label' => 'سمت یا نقش شما', 'type' => 'text', 'section' => 'contact', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array()),
            array('key' => 'contact_email', 'label' => 'ایمیل برای مکاتبات (اختیاری)', 'type' => 'email', 'section' => 'contact', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array()),
            array('key' => 'city', 'label' => 'شهر پروژه', 'type' => 'text', 'section' => 'property', 'project_types' => array('all'), 'required' => 1, 'enabled' => 1, 'options' => array()),
            array('key' => 'area_sqm', 'label' => 'متراژ تقریبی ملک (مترمربع)', 'type' => 'number', 'section' => 'property', 'project_types' => array('all'), 'required' => 1, 'enabled' => 1, 'options' => array()),
            array('key' => 'building_age', 'label' => 'سن تقریبی ساختمان', 'type' => 'select', 'section' => 'property', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array('نوساز یا کمتر از ۵ سال', '۵ تا ۱۰ سال', '۱۰ تا ۲۰ سال', 'بیش از ۲۰ سال', 'نامشخص')),
            array('key' => 'floor_number', 'label' => 'طبقه واحد / محل پروژه', 'type' => 'number', 'section' => 'property', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array()),
            array('key' => 'employee_count', 'label' => 'تعداد تقریبی کارکنان', 'type' => 'number', 'section' => 'property', 'project_types' => array('office'), 'required' => 0, 'enabled' => 1, 'options' => array()),
            array('key' => 'office_work_style', 'label' => 'نحوه چیدمان فضای کار', 'type' => 'image_select', 'section' => 'property', 'project_types' => array('office'), 'required' => 0, 'enabled' => 1, 'options' => array('فضای باز و تیمی|open_plan|' . $open_office_image, 'اتاق‌های مستقل|private_offices|' . $private_office_image, 'ترکیبی|hybrid|' . $office_image)),
            array('key' => 'meeting_rooms', 'label' => 'تعداد اتاق جلسه', 'type' => 'select', 'section' => 'property', 'project_types' => array('office'), 'required' => 0, 'enabled' => 1, 'options' => array('بدون اتاق جلسه', 'یک اتاق', '۲ تا ۳ اتاق', 'بیش از ۳ اتاق')),
            array('key' => 'building_floors', 'label' => 'تعداد طبقات ساختمان', 'type' => 'number', 'section' => 'property', 'project_types' => array('administrative_building'), 'required' => 0, 'enabled' => 1, 'options' => array()),
            array('key' => 'building_use', 'label' => 'کاربری غالب ساختمان', 'type' => 'image_select', 'section' => 'property', 'project_types' => array('administrative_building'), 'required' => 0, 'enabled' => 1, 'options' => array('اداری و شرکتی|office_building|' . $building_image, 'درمانی یا کلینیک|clinic|' . $clean_image, 'آموزشی|education|' . $meeting_image, 'چندمنظوره|mixed_use|' . $office_image)),
            array('key' => 'building_occupied', 'label' => 'وضعیت بهره‌برداری ساختمان', 'type' => 'select', 'section' => 'property', 'project_types' => array('administrative_building'), 'required' => 0, 'enabled' => 1, 'options' => array('در حال استفاده است', 'تخلیه شده', 'بخشی فعال و بخشی خالی', 'در حال ساخت')),
            array('key' => 'bedroom_count', 'label' => 'تعداد اتاق خواب', 'type' => 'select', 'section' => 'property', 'project_types' => array('residential_apartment'), 'required' => 0, 'enabled' => 1, 'options' => array('یک خواب', 'دو خواب', 'سه خواب', 'چهار خواب یا بیشتر', 'نامشخص')),
            array('key' => 'unit_status', 'label' => 'وضعیت فعلی آپارتمان', 'type' => 'image_select', 'section' => 'property', 'project_types' => array('residential_apartment'), 'required' => 0, 'enabled' => 1, 'options' => array('در حال سکونت|occupied|' . $occupied_image, 'تخلیه و آماده بازسازی|vacant|' . $vacant_image, 'واحد نوساز|new_unit|' . $new_unit_image)),
            array('key' => 'project_goal', 'label' => 'هدف اصلی از بازسازی', 'type' => 'textarea', 'section' => 'needs', 'project_types' => array('all'), 'required' => 1, 'enabled' => 1, 'options' => array()),
            array('key' => 'office_areas', 'label' => 'کدام بخش‌های دفتر نیاز به نوسازی دارند؟', 'type' => 'image_multi_select', 'section' => 'needs', 'project_types' => array('office'), 'required' => 0, 'enabled' => 1, 'options' => array('فضای کار کارکنان|work_area|' . $open_office_image, 'اتاق مدیریت|management|' . $private_office_image, 'اتاق جلسات|meeting|' . $meeting_image, 'پذیرش و انتظار|reception|' . $lobby_image, 'همه بخش‌ها|all_areas|' . $warm_image)),
            array('key' => 'building_areas', 'label' => 'کدام بخش‌های ساختمان باید بازسازی شوند؟', 'type' => 'image_multi_select', 'section' => 'needs', 'project_types' => array('administrative_building'), 'required' => 0, 'enabled' => 1, 'options' => array('لابی و ورودی|lobby|' . $lobby_image, 'راهرو و مشاعات|corridors|' . $corridor_image, 'طبقات و واحدها|floors|' . $building_image, 'نما و محوطه|facade|' . $facade_image, 'بازسازی کل ساختمان|whole_building|' . $warm_image)),
            array('key' => 'apartment_areas', 'label' => 'کدام بخش‌های آپارتمان نیاز به نوسازی دارند؟', 'type' => 'image_multi_select', 'section' => 'needs', 'project_types' => array('residential_apartment'), 'required' => 0, 'enabled' => 1, 'options' => array('آشپزخانه|kitchen|' . $kitchen_image, 'پذیرایی و نشیمن|living|' . $warm_image, 'اتاق خواب‌ها|bedrooms|' . $bedroom_image, 'سرویس و حمام|bathrooms|' . $bathroom_image, 'کل واحد|whole_unit|' . $office_image)),
            array('key' => 'current_condition', 'label' => 'وضعیت کلی فضا از نظر شما', 'type' => 'select', 'section' => 'needs', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array('نیاز به تغییرات جزئی دارد', 'فرسوده یا قدیمی است', 'چیدمان فعلی مناسب نیست', 'نیازمند بازسازی اساسی است', 'هنوز مطمئن نیستم')),
            array('key' => 'budget_range', 'label' => 'بودجه تقریبی پروژه', 'type' => 'select', 'section' => 'preferences', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array('اقتصادی', 'متوسط', 'بالا', 'پروژه ویژه', 'هنوز مشخص نیست')),
            array('key' => 'preferred_style', 'label' => 'سبک طراحی مورد علاقه', 'type' => 'image_select', 'section' => 'preferences', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array('مدرن و مینیمال|modern_minimal|' . $clean_image, 'گرم و طبیعی|warm_natural|' . $warm_style_image, 'صنعتی و معاصر|industrial|' . $industrial_image, 'کلاسیک و لوکس|classic|' . $classic_image, 'ساده و کاربردی|functional|' . $functional_image)),
            array('key' => 'renovation_level', 'label' => 'مقیاس مورد انتظار پروژه', 'type' => 'select', 'section' => 'preferences', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array('بهسازی و نوسازی سبک', 'بازسازی بخشی', 'بازسازی کامل', 'نیاز به مشاوره دارم')),
            array('key' => 'preferred_start', 'label' => 'زمان مطلوب شروع پروژه', 'type' => 'select', 'section' => 'preferences', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array('در اسرع وقت', 'تا سه ماه آینده', 'تا شش ماه آینده', 'بعداً / زمان نامشخص')),
            array('key' => 'additional_notes', 'label' => 'توضیحات تکمیلی درباره پروژه', 'type' => 'textarea', 'section' => 'extra', 'project_types' => array('all'), 'required' => 0, 'enabled' => 1, 'options' => array()),
        );
    }

    public static function all()
    {
        $saved = get_option(self::OPTION_KEY, array());
        $settings = wp_parse_args(is_array($saved) ? $saved : array(), self::default_settings());

        if (!get_option('oria_contact_settings_migrated', false)) {
            $legacy_contact = get_option('oria_contact_box_settings', array());
            if (is_array($legacy_contact) && !empty($legacy_contact)) {
                $defaults = self::default_settings();
                if (isset($legacy_contact['enabled'])) {
                    $settings['contact_box_enabled'] = !empty($legacy_contact['enabled']) ? 1 : 0;
                }
                if (!empty($legacy_contact['title']) && $settings['contact_title'] === $defaults['contact_title']) {
                    $settings['contact_title'] = sanitize_text_field($legacy_contact['title']);
                }
                if (!empty($legacy_contact['message']) && $settings['contact_description'] === $defaults['contact_description']) {
                    $settings['contact_description'] = sanitize_textarea_field($legacy_contact['message']);
                }
                if (empty($settings['contact_methods'])) {
                    $legacy_methods = array();
                    foreach (array('phone', 'whatsapp', 'email', 'url') as $method_type) {
                        if (!empty($legacy_contact[$method_type])) {
                            $titles = array('phone' => 'تماس تلفنی', 'whatsapp' => 'واتساپ', 'email' => 'ایمیل', 'url' => 'صفحه مشاوره');
                            $buttons = array('phone' => 'تماس با مشاور', 'whatsapp' => 'گفت‌وگو در واتساپ', 'email' => 'ارسال ایمیل', 'url' => isset($legacy_contact['button_label']) ? $legacy_contact['button_label'] : 'درخواست مشاوره');
                            $legacy_methods[] = $method_type . '|' . $titles[$method_type] . '|' . sanitize_text_field($legacy_contact[$method_type]) . '|' . sanitize_text_field($buttons[$method_type]);
                        }
                    }
                    if (!empty($legacy_methods)) {
                        $settings['contact_methods'] = implode("\\n", $legacy_methods);
                    }
                }
                update_option(self::OPTION_KEY, $settings, false);
            }
            update_option('oria_contact_settings_migrated', 1, false);
        }

        // Move existing installations to GapGPT once; admins may choose another provider afterwards.
        if (!get_option('oria_gapgpt_provider_migrated', false)) {
            $settings['ai_provider'] = 'gapgpt';
            update_option(self::OPTION_KEY, $settings, false);
            update_option('oria_gapgpt_provider_migrated', 1, false);
        }
        return $settings;
    }

    public static function secret($key)
    {
        $constant_map = array(
            'sms_username' => 'ORIA_MELIPAYAMAK_USERNAME',
            'sms_password' => 'ORIA_MELIPAYAMAK_PASSWORD',
            'ai_api_key' => 'ORIA_GROQ_API_KEY',
            'gemini_api_key' => 'ORIA_GEMINI_API_KEY',
            'gapgpt_api_key' => 'ORIA_GAPGPT_API_KEY',
        );

        if (isset($constant_map[$key]) && defined($constant_map[$key])) {
            return trim((string) constant($constant_map[$key]));
        }

        $settings = self::all();
        return isset($settings[$key]) ? trim((string) $settings[$key]) : '';
    }

    public static function get($key, $default = null)
    {
        $settings = self::all();
        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public static function form_fields($include_disabled = true)
    {
        $defaults = self::default_fields();
        $version = (int) get_option('oria_form_schema_version', 0);
        $saved = get_option(self::FIELDS_KEY, null);

        if ($version < 2) {
            if (!is_array($saved)) {
                $fields = $defaults;
            } else {
                $saved_by_key = array();
                foreach ($saved as $field) {
                    if (is_array($field) && !empty($field['key'])) {
                        $saved_by_key[sanitize_key($field['key'])] = $field;
                    }
                }
                $fields = array();
                foreach ($defaults as $default) {
                    $key = $default['key'];
                    $fields[] = isset($saved_by_key[$key]) ? array_merge($default, $saved_by_key[$key]) : $default;
                    unset($saved_by_key[$key]);
                }
                foreach ($saved_by_key as $field) {
                    if (empty($field['section'])) {
                        $field['section'] = isset($field['key']) && $field['key'] === 'project_goal' ? 'needs' : 'property';
                    }
                    if (empty($field['project_types']) || !is_array($field['project_types'])) { $field['project_types'] = array('all'); }
                    $fields[] = $field;
                }
            }
            update_option(self::FIELDS_KEY, $fields, false);
            update_option('oria_form_schema_version', 2, false);
        } else {
            $fields = is_array($saved) ? $saved : $defaults;
        }

        if ($version < 3) {
            $defaults_by_key = array();
            foreach ($defaults as $default_field) {
                $defaults_by_key[$default_field['key']] = $default_field;
            }
            $present = array();
            foreach ($fields as &$saved_field) {
                if (!is_array($saved_field) || empty($saved_field['key'])) { continue; }
                $key = sanitize_key($saved_field['key']);
                $present[$key] = true;
                if (!isset($defaults_by_key[$key])) { continue; }
                $default_field = $defaults_by_key[$key];
                if (empty($saved_field['section'])) { $saved_field['section'] = $default_field['section']; }
                if (empty($saved_field['project_types']) || !is_array($saved_field['project_types'])) {
                    $saved_field['project_types'] = $default_field['project_types'];
                }
                if (in_array($key, array('office_areas', 'building_areas', 'apartment_areas'), true)
                    && isset($default_field['type']) && isset($saved_field['type'])
                    && $saved_field['type'] === 'image_select') {
                    $saved_field['type'] = 'image_multi_select';
                }
                if (isset($saved_field['options'], $default_field['options'])
                    && is_array($saved_field['options']) && is_array($default_field['options'])) {
                    $default_options = array();
                    foreach ($default_field['options'] as $default_option) {
                        $parts = explode('|', (string) $default_option, 3);
                        if (count($parts) === 3) {
                            $default_options[$parts[1]] = $parts[2];
                        }
                    }
                    foreach ($saved_field['options'] as &$saved_option) {
                        $parts = explode('|', (string) $saved_option, 3);
                        if (count($parts) === 3
                            && isset($default_options[$parts[1]])
                            && strpos($parts[2], 'images.unsplash.com/') !== false) {
                            $saved_option = $parts[0] . '|' . $parts[1] . '|' . $default_options[$parts[1]];
                        }
                    }
                    unset($saved_option);
                }
            }
            unset($saved_field);
            foreach ($defaults as $default_field) {
                if (empty($present[$default_field['key']])) {
                    $fields[] = $default_field;
                }
            }
            update_option(self::FIELDS_KEY, $fields, false);
            update_option('oria_form_schema_version', 3, false);
        }

        if ($version < 4) {
            foreach ($fields as &$saved_field) {
                if (!is_array($saved_field) || empty($saved_field['options']) || !is_array($saved_field['options'])) { continue; }
                foreach ($saved_field['options'] as &$saved_option) {
                    $parts = explode('|', (string) $saved_option, 3);
                    if (count($parts) !== 3) { continue; }
                    $image_path = trim($parts[2]);
                    $plugin_image_prefix = trailingslashit(ORIA_URL) . 'assets/images/';
                    if (strpos($image_path, $plugin_image_prefix) === 0) {
                        $image_path = 'assets/images/' . substr($image_path, strlen($plugin_image_prefix));
                    } elseif (strpos($image_path, 'assets/images/') !== 0) {
                        // Do not keep any third-party image dependency in saved form options.
                        $image_path = '';
                    }
                    $saved_option = trim($parts[0]) . '|' . trim($parts[1]) . '|' . $image_path;
                }
                unset($saved_option);
            }
            unset($saved_field);
            update_option(self::FIELDS_KEY, $fields, false);
            update_option('oria_form_schema_version', 4, false);
        }

        if ($version < 5) {
            $default_image_map = array();
            foreach ($defaults as $default_field) {
                if (empty($default_field['key']) || empty($default_field['options']) || !is_array($default_field['options'])) { continue; }
                foreach ($default_field['options'] as $default_option) {
                    $parts = explode('|', (string) $default_option, 3);
                    if (count($parts) === 3 && trim($parts[1]) !== '' && trim($parts[2]) !== '') {
                        $default_image_map[sanitize_key($default_field['key']) . '|' . trim($parts[1])] = trim($parts[2]);
                    }
                }
            }
            foreach ($fields as &$saved_field) {
                if (empty($saved_field['key']) || empty($saved_field['options']) || !is_array($saved_field['options'])) { continue; }
                $field_key = sanitize_key($saved_field['key']);
                foreach ($saved_field['options'] as &$saved_option) {
                    $parts = explode('|', (string) $saved_option, 3);
                    if (count($parts) !== 3) { continue; }
                    $map_key = $field_key . '|' . trim($parts[1]);
                    if (isset($default_image_map[$map_key])) {
                        $saved_option = trim($parts[0]) . '|' . trim($parts[1]) . '|' . $default_image_map[$map_key];
                    }
                }
                unset($saved_option);
            }
            unset($saved_field);
            update_option(self::FIELDS_KEY, $fields, false);
            update_option('oria_form_schema_version', 5, false);
        }

        if ($version < 6) {
            $default_image_map = array();
            foreach ($defaults as $default_field) {
                if (empty($default_field['key']) || empty($default_field['options']) || !is_array($default_field['options'])) { continue; }
                foreach ($default_field['options'] as $default_option) {
                    $parts = explode('|', (string) $default_option, 3);
                    if (count($parts) === 3 && trim($parts[1]) !== '') {
                        $default_image_map[sanitize_key($default_field['key']) . '|' . trim($parts[1])] = trim($parts[2]);
                    }
                }
            }
            foreach ($fields as &$saved_field) {
                if (empty($saved_field['key']) || empty($saved_field['options']) || !is_array($saved_field['options'])) { continue; }
                $field_key = sanitize_key($saved_field['key']);
                foreach ($saved_field['options'] as &$saved_option) {
                    $parts = explode('|', (string) $saved_option, 3);
                    if (count($parts) !== 3) { continue; }
                    $map_key = $field_key . '|' . trim($parts[1]);
                    if (isset($default_image_map[$map_key])) {
                        $saved_option = trim($parts[0]) . '|' . trim($parts[1]) . '|' . $default_image_map[$map_key];
                    }
                }
                unset($saved_option);
            }
            unset($saved_field);
            update_option(self::FIELDS_KEY, $fields, false);
            update_option('oria_form_schema_version', 6, false);
        }

        if ($version < 7) {
            $default_image_map = array();
            foreach ($defaults as $default_field) {
                if (empty($default_field['key']) || empty($default_field['options']) || !is_array($default_field['options'])) { continue; }
                foreach ($default_field['options'] as $default_option) {
                    $parts = explode('|', (string) $default_option, 3);
                    if (count($parts) === 3) {
                        $default_image_map[sanitize_key($default_field['key']) . '|' . trim($parts[1])] = trim($parts[2]);
                    }
                }
            }
            foreach ($fields as &$saved_field) {
                if (empty($saved_field['key']) || empty($saved_field['options']) || !is_array($saved_field['options'])) { continue; }
                $field_key = sanitize_key($saved_field['key']);
                foreach ($saved_field['options'] as &$saved_option) {
                    $parts = explode('|', (string) $saved_option, 3);
                    if (count($parts) !== 3) { continue; }
                    $map_key = $field_key . '|' . trim($parts[1]);
                    if (isset($default_image_map[$map_key])) {
                        $saved_option = trim($parts[0]) . '|' . trim($parts[1]) . '|' . $default_image_map[$map_key];
                        continue;
                    }
                    $image_path = ltrim(trim($parts[2]), '/');
                    if ($image_path !== '' && (strpos($image_path, 'assets/images/') !== 0 || !is_file(ORIA_PATH . $image_path))) {
                        $saved_option = trim($parts[0]) . '|' . trim($parts[1]) . '|';
                    }
                }
                unset($saved_option);
            }
            unset($saved_field);
            update_option(self::FIELDS_KEY, $fields, false);
            update_option('oria_form_schema_version', 7, false);
        }

        $fields = array_values(array_filter($fields, 'is_array'));
        foreach ($fields as &$field) {
            if (empty($field['section'])) {
                $field['section'] = isset($field['key']) && $field['key'] === 'project_goal' ? 'needs' : 'property';
            }
            if (empty($field['project_types']) || !is_array($field['project_types'])) {
                $field['project_types'] = array('all');
            }
        }
        unset($field);

        if (!$include_disabled) {
            $fields = array_values(array_filter($fields, function ($field) {
                return !empty($field['enabled']);
            }));
        }
        return $fields;
    }

    public static function handle_save()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('شما اجازه انجام این عملیات را ندارید.', 'office-renovation-ai'));
        }

        check_admin_referer('oria_save_settings');
        $tab = isset($_POST['oria_tab']) ? sanitize_key(wp_unslash($_POST['oria_tab'])) : 'general';

        if ($tab === 'fields') {
            self::save_fields();
        } else {
            self::save_settings($tab);
        }

        wp_safe_redirect(add_query_arg(
            array('page' => 'oria-settings', 'tab' => $tab, 'oria_saved' => '1'),
            admin_url('admin.php')
        ));
        exit;
    }

    private static function save_fields()
    {
        $raw_fields = isset($_POST['fields']) ? wp_unslash($_POST['fields']) : array();
        $clean_fields = array();
        $used_keys = array();
        $allowed_types = array('text', 'textarea', 'number', 'email', 'tel', 'select', 'image_select', 'image_multi_select', 'checkbox');

        if (is_array($raw_fields)) {
            foreach ($raw_fields as $raw_field) {
                if (!is_array($raw_field) || !empty($raw_field['delete'])) {
                    continue;
                }

                $key = isset($raw_field['key']) ? sanitize_key($raw_field['key']) : '';
                $label = isset($raw_field['label']) ? sanitize_text_field($raw_field['label']) : '';
                $type = isset($raw_field['type']) ? sanitize_key($raw_field['type']) : 'text';

                if ($key === '' || in_array($key, array('full_name', 'phone', 'privacy_consent', 'ai_processing_consent', 'project_type'), true) || $label === '' || !in_array($type, $allowed_types, true) || in_array($key, $used_keys, true)) {
                    continue;
                }

                $used_keys[] = $key;
                $raw_options = isset($raw_field['options']) ? sanitize_textarea_field($raw_field['options']) : '';
                $options = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $raw_options))));
                if (in_array($type, array('image_select', 'image_multi_select'), true)) {
                    foreach ($options as &$option_line) {
                        $parts = explode('|', (string) $option_line, 3);
                        if (count($parts) !== 3) { continue; }
                        $image_value = ltrim(trim($parts[2]), '/');
                        $slot = '';
                        if (preg_match('/^(.*?)(#slot-[0-5])$/', $image_value, $image_match)) {
                            $image_value = $image_match[1];
                            $slot = $image_match[2];
                        }
                        if (strpos($image_value, 'assets/images/') !== 0 || !is_file(ORIA_PATH . $image_value)) {
                            $image_value = '';
                            $slot = '';
                        }
                        $option_line = trim($parts[0]) . '|' . trim($parts[1]) . '|' . $image_value . $slot;
                    }
                    unset($option_line);
                }

                $section = isset($raw_field['section']) ? sanitize_key($raw_field['section']) : 'property';
                $allowed_sections = array('contact', 'property', 'needs', 'preferences', 'extra');
                if (!in_array($section, $allowed_sections, true)) { $section = 'property'; }
                $raw_scope = isset($raw_field['project_types']) ? (array) $raw_field['project_types'] : array('all');
                $allowed_scope = array('all', 'office', 'administrative_building', 'residential_apartment');
                $scope = array_values(array_unique(array_intersect($allowed_scope, array_map('sanitize_key', $raw_scope))));
                if (empty($scope)) { $scope = array('all'); }

                $clean_fields[] = array(
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'section' => $section,
                    'project_types' => $scope,
                    'required' => !empty($raw_field['required']) ? 1 : 0,
                    'enabled' => !empty($raw_field['enabled']) ? 1 : 0,
                    'options' => $options,
                );
            }
        }

        update_option(self::FIELDS_KEY, $clean_fields, false);
    }

    private static function save_settings($tab)
    {
        $settings = self::all();

        if ($tab === 'general') {
            $settings['form_enabled'] = !empty($_POST['form_enabled']) ? 1 : 0;
            $settings['max_images'] = 3;
            foreach (array('theme_gold', 'theme_black', 'theme_green') as $color_key) {
                $raw_color = isset($_POST[$color_key]) ? sanitize_text_field(wp_unslash($_POST[$color_key])) : $settings[$color_key];
                $settings[$color_key] = sanitize_hex_color($raw_color) ? sanitize_hex_color($raw_color) : $settings[$color_key];
            }
        } elseif ($tab === 'sms') {
            $settings['sms_enabled'] = !empty($_POST['sms_enabled']) ? 1 : 0;
            $settings['sms_username'] = isset($_POST['sms_username']) ? sanitize_text_field(wp_unslash($_POST['sms_username'])) : '';
            $settings['sms_sender_number'] = isset($_POST['sms_sender_number']) ? sanitize_text_field(wp_unslash($_POST['sms_sender_number'])) : '';
            $password = isset($_POST['sms_password']) ? trim((string) wp_unslash($_POST['sms_password'])) : '';
            if ($password !== '') {
                $settings['sms_password'] = $password;
            }
            $separator = isset($_POST['sms_pattern_separator']) ? sanitize_text_field(wp_unslash($_POST['sms_pattern_separator'])) : ';';
            $settings['sms_pattern_separator'] = in_array($separator, array(';', '|', ',', '،'), true) ? $separator : ';';
            $settings['sms_otp_body_id'] = isset($_POST['sms_otp_body_id']) ? absint(wp_unslash($_POST['sms_otp_body_id'])) : '';
            $settings['sms_customer_request_enabled'] = !empty($_POST['sms_customer_request_enabled']) ? 1 : 0;
            $settings['sms_customer_request_body_id'] = isset($_POST['sms_customer_request_body_id']) ? absint(wp_unslash($_POST['sms_customer_request_body_id'])) : '';
            $settings['sms_customer_request_values'] = isset($_POST['sms_customer_request_values']) ? sanitize_text_field(wp_unslash($_POST['sms_customer_request_values'])) : '{{name}};{{request_id}}';
            $settings['sms_admin_new_request_enabled'] = !empty($_POST['sms_admin_new_request_enabled']) ? 1 : 0;
            $settings['sms_admin_new_request_body_id'] = isset($_POST['sms_admin_new_request_body_id']) ? absint(wp_unslash($_POST['sms_admin_new_request_body_id'])) : '';
            $settings['sms_admin_phones'] = isset($_POST['sms_admin_phones']) ? sanitize_textarea_field(wp_unslash($_POST['sms_admin_phones'])) : '';
            $settings['sms_admin_new_request_values'] = isset($_POST['sms_admin_new_request_values']) ? sanitize_text_field(wp_unslash($_POST['sms_admin_new_request_values'])) : '{{name}};{{phone}};{{request_id}}';
            $settings['otp_length'] = 6;
            $settings['otp_ttl_minutes'] = self::bounded_int('otp_ttl_minutes', 5, 1, 15);
            $settings['otp_resend_seconds'] = self::bounded_int('otp_resend_seconds', 60, 30, 600);
            $settings['otp_max_attempts'] = self::bounded_int('otp_max_attempts', 5, 3, 10);
        } elseif ($tab === 'ai') {
            $provider = isset($_POST['ai_provider']) ? sanitize_key(wp_unslash($_POST['ai_provider'])) : 'gapgpt';
            $settings['ai_provider'] = in_array($provider, array('gapgpt', 'groq', 'gemini'), true) ? $provider : 'gapgpt';
            $settings['ai_model'] = isset($_POST['ai_model']) ? sanitize_text_field(wp_unslash($_POST['ai_model'])) : $settings['ai_model'];
            $settings['gemini_model'] = isset($_POST['gemini_model']) ? sanitize_text_field(wp_unslash($_POST['gemini_model'])) : $settings['gemini_model'];
            $settings['gapgpt_model'] = isset($_POST['gapgpt_model']) ? sanitize_text_field(wp_unslash($_POST['gapgpt_model'])) : $settings['gapgpt_model'];
            $settings['ai_auto_analyze'] = !empty($_POST['ai_auto_analyze']) ? 1 : 0;
            $settings['ai_retry_limit'] = self::bounded_int('ai_retry_limit', 1, 0, 2);
            $settings['ai_timeout_seconds'] = self::bounded_int('ai_timeout_seconds', 90, 30, 120);

            $groq_key = isset($_POST['ai_api_key']) ? trim((string) wp_unslash($_POST['ai_api_key'])) : '';
            $gemini_key = isset($_POST['gemini_api_key']) ? trim((string) wp_unslash($_POST['gemini_api_key'])) : '';
            $gapgpt_key = isset($_POST['gapgpt_api_key']) ? trim((string) wp_unslash($_POST['gapgpt_api_key'])) : '';
            if ($groq_key !== '') { $settings['ai_api_key'] = $groq_key; }
            if ($gemini_key !== '') { $settings['gemini_api_key'] = $gemini_key; }
            if ($gapgpt_key !== '') { $settings['gapgpt_api_key'] = $gapgpt_key; }
        } elseif ($tab === 'contact') {
            $settings['contact_box_enabled'] = !empty($_POST['contact_box_enabled']) ? 1 : 0;
            $settings['contact_title'] = isset($_POST['contact_title']) ? sanitize_text_field(wp_unslash($_POST['contact_title'])) : $settings['contact_title'];
            $settings['contact_description'] = isset($_POST['contact_description']) ? sanitize_textarea_field(wp_unslash($_POST['contact_description'])) : $settings['contact_description'];
            $settings['contact_methods'] = isset($_POST['contact_methods']) ? sanitize_textarea_field(wp_unslash($_POST['contact_methods'])) : '';
        } elseif ($tab === 'privacy') {
            $settings['image_retention_days'] = self::bounded_int('image_retention_days', 90, 1, 365);
            $settings['incomplete_retention_days'] = self::bounded_int('incomplete_retention_days', 30, 1, 180);
        }

        update_option(self::OPTION_KEY, $settings, false);
    }

    private static function bounded_int($key, $default, $min, $max)
    {
        $value = isset($_POST[$key]) ? absint(wp_unslash($_POST[$key])) : $default;
        return max($min, min($max, $value));
    }

    public static function render_page()
    {
        $tabs = array(
            'general' => 'عمومی',
            'fields' => 'فیلدهای فرم',
            'sms' => 'پیامک و تأیید موبایل',
            'ai' => 'هوش مصنوعی',
            'privacy' => 'حریم خصوصی',
            'contact' => 'مشاور آرتالند',
            'guide' => 'راهنمای راه‌اندازی',
        );

        $active = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
        if (!isset($tabs[$active])) {
            $active = 'general';
        }

        echo '<div class="wrap oria-admin-wrap oria-settings-wrap" dir="rtl"><div class="oria-settings-heading"><span>ARTALAND · CONTROL CENTER</span><h1>تنظیمات آرتالند</h1><p>پیکربندی فرم، پیامک، هوش مصنوعی و حریم خصوصی</p></div>';

        if (isset($_GET['oria_saved']) && sanitize_text_field(wp_unslash($_GET['oria_saved'])) === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>تنظیمات ذخیره شد.</p></div>';
        }
        if (isset($_GET['oria_update'])) {
            $update_status = sanitize_key(wp_unslash($_GET['oria_update']));
            if ($update_status === 'saved') {
                echo '<div class="notice notice-success is-dismissible"><p>اطلاعات پیگیری درخواست ذخیره شد.</p></div>';
            } elseif ($update_status === 'failed') {
                echo '<div class="notice notice-error is-dismissible"><p>ذخیره تغییرات درخواست انجام نشد.</p></div>';
            }
        }
        if (isset($_GET['oria_sms_test'])) {
            $test_status = sanitize_key(wp_unslash($_GET['oria_sms_test']));
            if ($test_status === 'sent') {
                echo '<div class="notice notice-success is-dismissible"><p>درخواست ارسال پترن آزمایشی توسط ملی پیامک پذیرفته شد. تحویل نهایی به گوشی را از گزارش پیامک بررسی کنید.</p></div>';
            } elseif ($test_status === 'failed') {
                echo '<div class="notice notice-error is-dismissible"><p>ارسال پترن آزمایشی انجام نشد. تنظیمات درگاه، شناسه پترن و گزارش پیامک‌ها را بررسی کنید.</p></div>';
            }
        }

        echo '<nav class="nav-tab-wrapper">';
        foreach ($tabs as $slug => $label) {
            $class = ($active === $slug) ? ' nav-tab-active' : '';
            $url = add_query_arg(array('page' => 'oria-settings', 'tab' => $slug), admin_url('admin.php'));
            echo '<a class="nav-tab' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav>';

        if ($active === 'fields') {
            self::render_fields_tab();
        } elseif ($active === 'guide') {
            self::render_guide_tab();
        } else {
            self::render_settings_tab($active);
        }

        echo '</div>';
    }

    private static function open_form($tab)
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="oria_save_settings">';
        echo '<input type="hidden" name="oria_tab" value="' . esc_attr($tab) . '">';
        wp_nonce_field('oria_save_settings');
    }

    private static function render_settings_tab($tab)
    {
        $s = self::all();
        self::open_form($tab);

        if ($tab === 'general') {
            echo '<h2>تنظیمات عمومی</h2><table class="form-table"><tbody>';
            echo '<tr><th scope="row">فعال بودن فرم درخواست</th><td><label><input type="checkbox" name="form_enabled" value="1" ' . checked(1, $s['form_enabled'], false) . '> پذیرش درخواست جدید فعال باشد</label></td></tr>';
            echo '<tr><th scope="row">تعداد تصاویر</th><td><strong>حداکثر ۳ تصویر</strong><p class="description">فقط JPG، PNG و WEBP؛ حداکثر ۸ مگابایت برای هر تصویر.</p></td></tr>';
            echo '</tbody></table>';
            echo '<h2>رنگ‌بندی برند افزونه</h2><table class="form-table"><tbody>';
            echo '<tr><th scope="row"><label for="theme_gold">طلایی</label></th><td><input type="color" id="theme_gold" name="theme_gold" value="' . esc_attr($s['theme_gold']) . '"> <code>' . esc_html($s['theme_gold']) . '</code></td></tr>';
            echo '<tr><th scope="row"><label for="theme_black">مشکی</label></th><td><input type="color" id="theme_black" name="theme_black" value="' . esc_attr($s['theme_black']) . '"> <code>' . esc_html($s['theme_black']) . '</code></td></tr>';
            echo '<tr><th scope="row"><label for="theme_green">سبز رویال</label></th><td><input type="color" id="theme_green" name="theme_green" value="' . esc_attr($s['theme_green']) . '"> <code>' . esc_html($s['theme_green']) . '</code></td></tr>';
            echo '</tbody></table>';
            echo '<p class="description">پیش‌فرض تم: طلایی، مشکی و سبز رویال. رنگ‌ها در فرم سمت سایت و اجزای هویتی افزونه استفاده می‌شوند.</p>';
        } elseif ($tab === 'sms') {
            echo '<div class="notice notice-info inline"><p><strong>مراحل:</strong> اطلاعات وب‌سرویس را وارد کنید، پترن OTP تأییدشده و Body ID را ثبت کنید، ذخیره کنید، پیام آزمایشی بفرستید و سپس درگاه را فعال کنید.</p></div>';
            $sms_ready = (ORIA_Settings::secret('sms_username') !== '' && ORIA_Settings::secret('sms_password') !== '' && absint($s['sms_otp_body_id']) > 0);
            echo '<div class="notice ' . ($sms_ready ? 'notice-success' : 'notice-warning') . ' inline"><p><strong>وضعیت راه‌اندازی:</strong> ' . ($sms_ready ? 'اطلاعات اتصال و شناسه پترن OTP وارد شده‌اند؛ ارسال آزمایشی را انجام دهید.' : 'هنوز کامل نیست؛ نام کاربری، رمز وب‌سرویس و شناسه پترن OTP را تکمیل کنید.') . '</p><p>نام کاربری: ' . (ORIA_Settings::secret('sms_username') !== '' ? 'ثبت شده' : 'ثبت نشده') . ' | رمز وب‌سرویس: ' . (ORIA_Settings::secret('sms_password') !== '' ? 'ثبت شده' : 'ثبت نشده') . ' | Body ID کد تأیید: ' . (absint($s['sms_otp_body_id']) ? 'ثبت شده' : 'ثبت نشده') . '</p></div>';
            echo '<h2>ملی پیامک — فقط پترن تأییدشده</h2>';
            echo '<p class="description">تمام پیام‌ها از الگوی تأییدشده و خط خدماتی اشتراکی ارسال می‌شوند. پیامک عادی و تبلیغاتی در این افزونه پیاده‌سازی نشده است.</p>';
            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row">فعال‌سازی درگاه</th><td><label><input type="checkbox" name="sms_enabled" value="1" ' . checked(1, $s['sms_enabled'], false) . '> ارسال پترن فعال باشد</label></td></tr>';
            echo '<tr><th scope="row"><label for="sms_username">نام کاربری ملی پیامک</label></th><td><input class="regular-text" id="sms_username" name="sms_username" value="' . esc_attr($s['sms_username']) . '"></td></tr>';
            echo '<tr><th scope="row"><label for="sms_password">رمز عبور یا کلید وب‌سرویس</label></th><td><input class="regular-text" type="password" autocomplete="new-password" id="sms_password" name="sms_password" value="" placeholder="' . (!empty($s['sms_password']) ? 'اطلاعات ذخیره شده است؛ برای تغییر مقدار جدید وارد کنید' : 'رمز یا کلید وب‌سرویس') . '"><p class="description">مقدار قبلی نمایش داده نمی‌شود. می‌توانید به‌جای ذخیره در دیتابیس، ثابت‌های ORIA_MELIPAYAMAK_USERNAME و ORIA_MELIPAYAMAK_PASSWORD را در wp-config.php تعریف کنید.</p></td></tr>';
            echo '<tr><th scope="row"><label for="sms_pattern_separator">جداکننده متغیرهای پترن</label></th><td><select id="sms_pattern_separator" name="sms_pattern_separator"><option value=";" ' . selected(';', $s['sms_pattern_separator'], false) . '>;</option><option value="|" ' . selected('|', $s['sms_pattern_separator'], false) . '>|</option><option value="," ' . selected(',', $s['sms_pattern_separator'], false) . '>,</option><option value="،" ' . selected('،', $s['sms_pattern_separator'], false) . '>،</option></select><p class="description">برای وب‌سرویس ملی پیامک معمولاً از ; استفاده می‌شود؛ ترتیب و تعداد مقادیر باید با متغیرهای پترن تأییدشده یکسان باشد.</p></td></tr>';
            echo '</tbody></table>';

            echo '<h3>۱. کد تأیید موبایل مشتری (ضروری)</h3><p class="description">در پنل ملی پیامک یک پترن خدماتی بسازید که دقیقاً یک جای‌نگهدار برای کد یک‌بارمصرف داشته باشد. پس از تأیید پترن، شناسه عددی Body ID را وارد کنید. کد شش‌رقمی توسط افزونه جای‌گذاری می‌شود.</p><table class="form-table"><tbody>';
            echo '<tr><th scope="row"><label for="sms_otp_body_id">شناسه پترن OTP</label></th><td><input type="number" min="1" id="sms_otp_body_id" name="sms_otp_body_id" value="' . esc_attr($s['sms_otp_body_id']) . '"><p class="description">پترن باید یک متغیر برای کد شش‌رقمی داشته باشد.</p></td></tr>';
            echo '<tr><th scope="row">اعتبار کد</th><td><input type="number" min="1" max="15" name="otp_ttl_minutes" value="' . esc_attr($s['otp_ttl_minutes']) . '"> دقیقه</td></tr>';
            echo '<tr><th scope="row">فاصله ارسال مجدد</th><td><input type="number" min="30" max="600" name="otp_resend_seconds" value="' . esc_attr($s['otp_resend_seconds']) . '"> ثانیه</td></tr>';
            echo '<tr><th scope="row">حداکثر تلاش تأیید</th><td><input type="number" min="3" max="10" name="otp_max_attempts" value="' . esc_attr($s['otp_max_attempts']) . '"></td></tr>';
            echo '</tbody></table>';

            echo '<h3>۲. پیام ثبت موفق درخواست به مشتری (اختیاری)</h3><div class="notice notice-info inline"><p><strong>متن دقیق پیشنهادی برای پترن ملی پیامک:</strong><br>مشتری گرامی {0}، درخواست بازسازی شما با شماره {1} در آرتالند ثبت شد. کارشناسان ما برای ادامه مراحل با شما در ارتباط خواهند بود.</p><p>ترتیب متغیرها: <code>{0}</code> نام و نام خانوادگی مشتری، <code>{1}</code> شماره درخواست. متن را عیناً در پنل ثبت و پس از تأیید Body ID را وارد کنید.</p></div><p class="description">ترتیب متغیرهای واردشده باید دقیقاً با ترتیب جای‌نگهدارهای پترن تأییدشده در پنل یکسان باشد.</p><table class="form-table"><tbody>';
            echo '<tr><th scope="row">فعال‌سازی</th><td><label><input type="checkbox" name="sms_customer_request_enabled" value="1" ' . checked(1, $s['sms_customer_request_enabled'], false) . '> پس از ثبت موفق درخواست، پیام پترنی به مشتری ارسال شود</label></td></tr>';
            echo '<tr><th scope="row"><label for="sms_customer_request_body_id">شناسه پترن مشتری</label></th><td><input type="number" min="1" id="sms_customer_request_body_id" name="sms_customer_request_body_id" value="' . esc_attr($s['sms_customer_request_body_id']) . '"></td></tr>';
            echo '<tr><th scope="row"><label for="sms_customer_request_values">ترتیب متغیرهای پترن</label></th><td><input class="large-text" id="sms_customer_request_values" name="sms_customer_request_values" value="' . esc_attr($s['sms_customer_request_values']) . '"><p class="description">ترتیب مقداردهی داخلی: {{name}};{{request_id}} — این فیلد فقط ترتیب مقادیر ارسالی را مشخص می‌کند؛ متن پترن پنل از {0} و {1} استفاده می‌کند.</p></td></tr>';
            echo '</tbody></table>';

            echo '<h3>۳. اعلان درخواست جدید به مدیر (اختیاری)</h3><div class="notice notice-info inline"><p><strong>متن دقیق پیشنهادی برای پترن مدیر در ملی پیامک:</strong><br>درخواست جدید از آرتالند؛ نام: {0}؛ موبایل: {1}؛ شماره درخواست: {2}. برای مشاهده جزئیات وارد پیشخوان شوید.</p><p>ترتیب متغیرها: <code>{0}</code> نام مشتری، <code>{1}</code> موبایل مشتری، <code>{2}</code> شماره درخواست. متن را عیناً در پنل ثبت و پس از تأیید Body ID را وارد کنید.</p></div><p class="description">برای هر شماره مدیر یک پیام جداگانه ارسال می‌شود؛ شماره‌ها را در خط‌های جداگانه وارد کنید.</p><table class="form-table"><tbody>';
            echo '<tr><th scope="row">فعال‌سازی</th><td><label><input type="checkbox" name="sms_admin_new_request_enabled" value="1" ' . checked(1, $s['sms_admin_new_request_enabled'], false) . '> برای هر درخواست جدید به مدیران پیام پترنی ارسال شود</label></td></tr>';
            echo '<tr><th scope="row"><label for="sms_admin_phones">شماره موبایل مدیران</label></th><td><textarea class="large-text" rows="3" id="sms_admin_phones" name="sms_admin_phones">' . esc_textarea($s['sms_admin_phones']) . '</textarea><p class="description">شماره‌ها را با ویرگول یا در خط‌های جدا وارد کنید.</p></td></tr>';
            echo '<tr><th scope="row"><label for="sms_admin_new_request_body_id">شناسه پترن مدیر</label></th><td><input type="number" min="1" id="sms_admin_new_request_body_id" name="sms_admin_new_request_body_id" value="' . esc_attr($s['sms_admin_new_request_body_id']) . '"></td></tr>';
            echo '<tr><th scope="row"><label for="sms_admin_new_request_values">ترتیب متغیرهای پترن</label></th><td><input class="large-text" id="sms_admin_new_request_values" name="sms_admin_new_request_values" value="' . esc_attr($s['sms_admin_new_request_values']) . '"><p class="description">ترتیب مقداردهی داخلی: {{name}};{{phone}};{{request_id}} — متن خود پترن از {0}، {1} و {2} استفاده می‌کند.</p></td></tr>';
            echo '</tbody></table>';

            echo '<p class="description"><strong>متغیرهای قابل استفاده:</strong> {{code}} فقط در پترن OTP از طریق مقدار مستقیم ارسال می‌شود؛ برای اعلان‌ها: {{name}}، {{phone}}، {{request_id}}، {{city}}، {{area_sqm}} و {{status}}.</p>';
        } elseif ($tab === 'ai') {
            echo '<h2>تنظیمات تحلیل هوشمند تصاویر</h2>';
            echo '<p class="description">با رضایت مستقل مشتری، حداکثر سه تصویر خصوصی و اطلاعات غیرهویتی پروژه به سرویس منتخب ارسال می‌شوند. هیچ تحلیل خودکاری بدون رضایت مشتری انجام نمی‌شود.</p>';
            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row"><label for="ai_provider">سرویس اصلی</label></th><td><select id="ai_provider" name="ai_provider"><option value="gapgpt" ' . selected('gapgpt', $s['ai_provider'], false) . '>GapGPT (پیشنهادی)</option><option value="groq" ' . selected('groq', $s['ai_provider'], false) . '>Groq Vision</option><option value="gemini" ' . selected('gemini', $s['ai_provider'], false) . '>Google Gemini</option></select></td></tr>';
            echo '<tr><th scope="row"><label for="gapgpt_model">مدل بینایی GapGPT</label></th><td><input class="regular-text" id="gapgpt_model" name="gapgpt_model" value="' . esc_attr($s['gapgpt_model']) . '"><p class="description">پیش‌فرض: gpt-4o-mini. در صورت نیاز مدل دیگری انتخاب کنید که در حساب شما ورودی تصویر (Vision) داشته باشد.</p></td></tr>';
            echo '<tr><th scope="row"><label for="gapgpt_api_key">کلید API گپ‌جی‌پی‌تی</label></th><td><input class="regular-text" type="password" autocomplete="new-password" id="gapgpt_api_key" name="gapgpt_api_key" value="" placeholder="' . (!empty($s['gapgpt_api_key']) ? 'کلید ذخیره شده است؛ برای تغییر مقدار جدید وارد کنید' : 'GapGPT API key') . '"><p class="description">یا ثابت ORIA_GAPGPT_API_KEY را در wp-config.php تعریف کنید. فقط خود کلید را وارد کنید؛ عبارت Bearer را اضافه نکنید.</p></td></tr>';
            echo '<tr><th scope="row"><label for="ai_model">مدل بینایی Groq</label></th><td><input class="regular-text" id="ai_model" name="ai_model" value="' . esc_attr($s['ai_model']) . '"><p class="description">مدل پیش‌فرض: qwen/qwen3.8-27b — از حداکثر سه تصویر در یک درخواست پشتیبانی می‌کند.</p></td></tr>';
            echo '<tr><th scope="row"><label for="ai_api_key">کلید API سرویس Groq</label></th><td><input class="regular-text" type="password" autocomplete="new-password" id="ai_api_key" name="ai_api_key" value="" placeholder="' . (!empty($s['ai_api_key']) ? 'کلید ذخیره شده است؛ برای تغییر مقدار جدید وارد کنید' : 'GROQ API key') . '"><p class="description">یا ثابت ORIA_GROQ_API_KEY را در wp-config.php تعریف کنید.</p></td></tr>';
            echo '<tr><th scope="row"><label for="gemini_model">مدل بینایی Gemini</label></th><td><input class="regular-text" id="gemini_model" name="gemini_model" value="' . esc_attr($s['gemini_model']) . '"><p class="description">پیش‌فرض فعلی: gemini-3.5-flash-lite. این مدل برای ورودی متنی و تصویری در مستندات فعلی Gemini درج شده است.</p></td></tr>';
            echo '<tr><th scope="row"><label for="gemini_api_key">کلید API سرویس Gemini</label></th><td><input class="regular-text" type="password" autocomplete="new-password" id="gemini_api_key" name="gemini_api_key" value="" placeholder="' . (!empty($s['gemini_api_key']) ? 'کلید ذخیره شده است؛ برای تغییر مقدار جدید وارد کنید' : 'Gemini API key') . '"><p class="description">یا ثابت ORIA_GEMINI_API_KEY را در wp-config.php تعریف کنید.</p></td></tr>';
            echo '<tr><th scope="row">اجرای خودکار پس از ثبت</th><td><label><input type="checkbox" name="ai_auto_analyze" value="1" ' . checked(1, $s['ai_auto_analyze'], false) . '> درخواست‌های دارای رضایت تحلیل، خودکار وارد صف شوند</label></td></tr>';
            echo '<tr><th scope="row">تلاش مجدد خودکار</th><td><input type="number" min="0" max="2" name="ai_retry_limit" value="' . esc_attr($s['ai_retry_limit']) . '"> بار برای خطاهای موقت شبکه یا محدودیت سرویس</td></tr>';
            echo '<tr><th scope="row">مهلت پاسخ API</th><td><input type="number" min="30" max="120" name="ai_timeout_seconds" value="' . esc_attr($s['ai_timeout_seconds']) . '"> ثانیه</td></tr>';
            echo '</tbody></table>';
            echo '<div class="notice notice-info inline"><p><strong>اتصال GapGPT:</strong> آدرس API سازگار با OpenAI به‌صورت داخلی روی https://api.gapgpt.app/v1 تنظیم شده است. کلید را از حساب GapGPT دریافت و بدون پیشوند Bearer در فیلد بالا قرار دهید. برای تحلیل تصاویر باید مدل انتخابی از ورودی تصویر پشتیبانی کند.</p><p><strong>دریافت کلید Groq (اختیاری):</strong> وارد <a href="https://console.groq.com/" target="_blank" rel="noopener noreferrer">کنسول Groq</a> شوید، حساب بسازید یا وارد شوید، بخش API Keys را باز کنید، کلید جدید بسازید و آن را در فیلد Groq وارد کنید.</p><p><strong>دریافت کلید Gemini:</strong> وارد <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">Google AI Studio – API keys</a> شوید، با حساب Google وارد شوید، Create API key را بزنید و کلید را در فیلد Gemini وارد کنید.</p></div>';
            echo '<p class="description"><strong>پس از ورود کلید:</strong> سرویس اصلی را انتخاب و تنظیمات را ذخیره کنید. این صفحه تست هزینه‌دار API انجام نمی‌دهد؛ نخستین تحلیل واقعی بعد از ثبت درخواست و رضایت مستقل مشتری اجرا می‌شود. کلید را محرمانه نگه دارید. در پلن رایگان Gemini ممکن است محتوا برای بهبود سرویس استفاده شود؛ پیش از ارسال تصاویر حساس شرایط جاری ارائه‌دهنده را بررسی کنید.</p>';
        } elseif ($tab === 'contact') {
            echo '<h2>راه‌های تماس با مشاور آرتالند</h2>';
            echo '<p class="description">گزینه‌های این بخش پس از نمایش گزارش تحلیل، در انتهای گزارش برای مشتری نشان داده می‌شوند. هر خط یک دکمه تماس مستقل می‌سازد.</p>';
            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row">نمایش باکس مشاوره</th><td><label><input type="checkbox" name="contact_box_enabled" value="1" ' . checked(1, $s['contact_box_enabled'], false) . '> بعد از گزارش، باکس تماس با مشاور نمایش داده شود</label></td></tr>';
            echo '<tr><th scope="row"><label for="contact_title">عنوان باکس</label></th><td><input class="large-text" id="contact_title" name="contact_title" value="' . esc_attr($s['contact_title']) . '"></td></tr>';
            echo '<tr><th scope="row"><label for="contact_description">متن توضیح</label></th><td><textarea class="large-text" rows="3" id="contact_description" name="contact_description">' . esc_textarea($s['contact_description']) . '</textarea></td></tr>';
            echo '<tr><th scope="row"><label for="contact_methods">گزینه‌های تماس</label></th><td><textarea class="large-text code" rows="8" id="contact_methods" name="contact_methods" placeholder="phone|تماس تلفنی|02112345678|تماس با مشاور&#10;whatsapp|واتساپ|989121234567|گفت‌وگو در واتساپ&#10;email|ایمیل|info@example.com|ارسال ایمیل&#10;url|فرم رزرو مشاوره|https://example.com/contact|ثبت درخواست جلسه">' . esc_textarea($s['contact_methods']) . '</textarea><p class="description">قالب هر خط: <code>نوع|عنوان|مقدار|متن دکمه</code>. نوع‌های مجاز: <code>phone</code>، <code>whatsapp</code>، <code>email</code> و <code>url</code>. برای واتساپ شماره را با کد کشور و فقط رقم وارد کنید؛ برای لینک، آدرس کامل http یا https باشد. نمونه‌ها را با اطلاعات واقعی آرتالند جایگزین کنید.</p></td></tr>';
            echo '</tbody></table>';
            $preview_methods = self::contact_methods();
            echo '<div class="notice notice-info inline"><p><strong>تعداد گزینه‌های معتبر فعلی:</strong> ' . count($preview_methods) . '</p></div>';
        } elseif ($tab === 'privacy') {
            echo '<h2>نگهداری و حریم خصوصی</h2><p class="description">این مقادیر پیش‌فرض عملیاتی هستند و پیش از انتشار عمومی باید با سیاست حقوقی شرکت هماهنگ شوند.</p>';
            echo '<table class="form-table"><tbody>';
            echo '<tr><th scope="row">نگهداری تصاویر پروژه‌های تحلیل‌شده</th><td><input type="number" min="1" max="365" name="image_retention_days" value="' . esc_attr($s['image_retention_days']) . '"> روز</td></tr>';
            echo '<tr><th scope="row">نگهداری پروژه‌های ناقص</th><td><input type="number" min="1" max="180" name="incomplete_retention_days" value="' . esc_attr($s['incomplete_retention_days']) . '"> روز</td></tr>';
            echo '<tr><th scope="row">رضایت ارسال تصویر به AI</th><td><strong>الزامی و مستقل از رضایت تماس خواهد بود</strong></td></tr></tbody></table>';
        }

        submit_button('ذخیره تنظیمات');
        echo '</form>';

        if ($tab === 'sms') {
            self::render_sms_test_form();
        }
    }

    private static function render_guide_tab()
    {
        echo '<h2>راهنمای شروع سریع افزونه آرتالند</h2>';
        echo '<p>برای راه‌اندازی اولیه، مراحل زیر را به‌ترتیب انجام دهید؛ نیازی به کدنویسی ندارید.</p>';
        echo '<ol>';
        echo '<li><strong>ساخت صفحه فرم:</strong> در پیشخوان به «برگه‌ها ← افزودن برگه» بروید، عنوانی مانند «درخواست بازسازی دفتر» بگذارید و کد کوتاه <code>[office_renovation_assistant]</code> را در بلوک «کد کوتاه / Shortcode» قرار دهید؛ سپس برگه را منتشر کنید.</li>';
        echo '<li><strong>اتصال پیامک:</strong> در «Office Renovation AI ← تنظیمات ← پیامک و تأیید موبایل» نام کاربری و رمز وب‌سرویس ملی پیامک را وارد کنید. در پنل ملی پیامک پترن خدماتی OTP بسازید و پس از تأیید، Body ID را ثبت کنید. تنظیمات را ذخیره و از بخش آزمایش به شماره خودتان پیام بفرستید. بعد از موفقیت، درگاه را فعال کنید.</li>';
        echo '<li><strong>اتصال هوش مصنوعی:</strong> در تب هوش مصنوعی GapGPT را انتخاب کنید، کلید API آن را بدون پیشوند Bearer وارد کنید و مدل دارای ورودی تصویر را انتخاب کنید. آدرس API به‌صورت خودکار تنظیم می‌شود. برای Groq از <a href="https://console.groq.com/" target="_blank" rel="noopener noreferrer">console.groq.com</a> حساب بسازید و از API Keys کلید بگیرید؛ برای Gemini از <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">Google AI Studio</a> کلید بسازید. کلید را در فیلد متناظر وارد و ذخیره کنید.</li>';
        echo '<li><strong>آماده‌سازی فرم:</strong> در تب فیلدهای فرم، فیلدها را به بخش‌های تماس، مشخصات ملک، نیازها، ترجیحات یا توضیحات تکمیلی منتقل کنید و برای دفتر کار، ساختمان اداری یا آپارتمان محدود کنید. گزینه تصویری را با قالب عنوان|مقدار|URL عکس بسازید؛ در تب عمومی پذیرش درخواست را فعال و رنگ‌ها را بررسی کنید.</li>';
        echo '<li><strong>آزمایش از دید مشتری:</strong> صفحه منتشرشده را باز کنید، با شماره خودتان OTP بگیرید، نوع ملک را انتخاب کنید و یک درخواست آزمایشی با تصاویر غیرمحرمانه ثبت کنید. گزارش اولیه در همان صفحه نمایش داده می‌شود. برای تحلیل AI باید رضایت مستقل آن انتخاب شده باشد.</li>';
        echo '<li><strong>مدیریت درخواست‌ها:</strong> از منوی «Office Renovation AI ← درخواست‌ها» پرونده را باز کنید، گزارش تحلیل را ببینید و وضعیت را به‌روزرسانی کنید. برای بررسی خطاهای ارسال، «گزارش پیامک‌ها» را باز کنید؛ اگر تحلیل 401/403 داد، کلید، موجودی کیف پول API و مجوز مدل را در GapGPT بررسی کنید.</li>';
        echo '</ol>';
        echo '<h3>چک‌لیست قبل از انتشار</h3><ul><li>فرم روی موبایل و دسکتاپ آزمایش شده باشد.</li><li>پترن OTP واقعاً به گوشی برسد و شناسه آن درست باشد.</li><li>کلید GapGPT و مدل انتخابی در حساب شما فعال و دارای اعتبار API باشند.</li><li>رضایت حریم خصوصی و رضایت مستقل تحلیل AI برای مشتری روشن باشد.</li><li>WP-Cron فعال باشد؛ برای سایت کم‌ترافیک Cron واقعی سرور تنظیم شود.</li></ul>';
        echo '<p><strong>توجه:</strong> ذخیره کلید یا موفقیت بررسی syntax، اعتبار عملی API را ثابت نمی‌کند. نخستین تحلیل را با یک درخواست کنترل‌شده بررسی کنید. افزونه تصویر «بعد از بازسازی» تولید نمی‌کند؛ گزارش آن ارزیابی اولیه است.</p>';
    }

    private static function render_sms_test_form()
    {
        $separator = self::get('sms_pattern_separator', ';');
        echo '<hr><h2>آزمایش ارسال پترن</h2>';
        echo '<p class="description">برای اطمینان از شناسه پترن و ترتیب متغیرها، پیام آزمایشی را فقط به شماره‌ای که وارد می‌کنید بفرستید. این ابزار نیز فقط از ارسال پترنی استفاده می‌کند و قبل از ارسال، درگاه باید فعال باشد.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="oria_send_test_pattern">';
        wp_nonce_field('oria_send_test_pattern');
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="oria_test_phone">شماره موبایل آزمایشی</label></th><td><input class="regular-text" id="oria_test_phone" name="test_phone" inputmode="tel" required placeholder="09123456789"></td></tr>';
        echo '<tr><th scope="row"><label for="oria_test_body_id">شناسه پترن تأییدشده</label></th><td><input type="number" min="1" id="oria_test_body_id" name="test_body_id" required></td></tr>';
        echo '<tr><th scope="row"><label for="oria_test_values">مقادیر متغیرهای الگو به ترتیب</label></th><td><input class="large-text" id="oria_test_values" name="test_values" required placeholder="مقدار اول' . esc_attr($separator) . 'مقدار دوم"><p class="description">جداکننده انتخاب‌شده: ' . esc_html($separator) . ' — دقیقاً مطابق تعداد و ترتیب متغیرهای پترن وارد کنید؛ حداکثر ۵ متغیر.</p></td></tr>';
        echo '</tbody></table>';
        submit_button('ارسال پیام آزمایشی', 'secondary');
        echo '</form>';
    }

    public static function handle_test_pattern()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('شما اجازه انجام این عملیات را ندارید.', 'office-renovation-ai'));
        }

        check_admin_referer('oria_send_test_pattern');

        $user_id = get_current_user_id();
        $lock_key = 'oria_sms_test_lock_' . absint($user_id);
        if (get_transient($lock_key)) {
            self::redirect_sms_test('failed');
        }
        set_transient($lock_key, 1, 30);

        $phone = isset($_POST['test_phone']) ? ORIA_OTP_Service::normalize_phone(wp_unslash($_POST['test_phone'])) : false;
        $body_id = isset($_POST['test_body_id']) ? absint(wp_unslash($_POST['test_body_id'])) : 0;
        $raw_values = isset($_POST['test_values']) ? sanitize_text_field(wp_unslash($_POST['test_values'])) : '';
        $separator = (string) self::get('sms_pattern_separator', '|');
        if (!in_array($separator, array('|', ';', ',', '،'), true)) {
            $separator = '|';
        }

        $values = array_map('trim', explode($separator, $raw_values));
        if (!$phone || !$body_id || $raw_values === '' || count($values) > 5 || in_array('', $values, true)) {
            delete_transient($lock_key);
            self::redirect_sms_test('failed');
        }

        $result = ORIA_Melipayamak::send_pattern($phone, $values, $body_id, 'manual_test');
        delete_transient($lock_key);
        self::redirect_sms_test(is_wp_error($result) ? 'failed' : 'sent');
    }

    private static function redirect_sms_test($status)
    {
        $url = add_query_arg(
            array('page' => 'oria-settings', 'tab' => 'sms', 'oria_sms_test' => sanitize_key($status)),
            admin_url('admin.php')
        );
        wp_safe_redirect($url);
        exit;
    }

    private static function render_fields_tab()
    {
        $fields = self::form_fields(true);
        $types = array('text' => 'متن کوتاه', 'textarea' => 'متن بلند', 'number' => 'عدد', 'email' => 'ایمیل', 'tel' => 'تلفن', 'select' => 'فهرست انتخابی', 'image_select' => 'انتخاب تصویری', 'image_multi_select' => 'انتخاب چندتصویری', 'checkbox' => 'چک‌باکس');

        self::open_form('fields');
        echo '<h2>مدیریت فیلدهای فرم مشتری</h2>';
        echo '<p class="description">نام، موبایل و OTP به‌عنوان فیلدهای امنیتی ثابت باقی می‌مانند. فیلدهای دیگر را در بخش‌های تماس، مشخصات ملک، نیازها، ترجیحات و توضیحات تکمیلی اضافه/حذف کنید و برای هر نوع ملک محدود کنید. برای «انتخاب تصویری» و «انتخاب چندتصویری» هر گزینه را به شکل عنوان|مقدار|مسیر تصویر در assets/images افزونه وارد کنید؛ مانند assets/images/style-minimal.svg. تصویر بیرونی پذیرفته نمی‌شود.</p>';
        echo '<table class="widefat striped oria-fields-table"><thead><tr><th>فعال</th><th>کلید فنی</th><th>عنوان نمایشی</th><th>نوع</th><th>بخش فرم</th><th>مخصوص نوع ملک</th><th>اجباری</th><th>گزینه‌ها</th><th>حذف</th><th>ترتیب</th></tr></thead><tbody id="oria-fields-body">';

        foreach ($fields as $index => $field) {
            self::render_field_row($index, $field, $types);
        }

        echo '</tbody></table><p><button type="button" class="button" id="oria-add-field">افزودن فیلد جدید</button></p>';
        echo '<p class="description">برای انتخاب چند نوع ملک، در فهرست محدوده با Ctrl یا Command چند مورد را انتخاب کنید. برای همه انواع گزینه «همه انواع» را انتخاب کنید. نام و موبایل به‌صورت ثابت و همراه OTP تأیید می‌شوند.</p>';
        submit_button('ذخیره فیلدها');
        echo '</form>';

        echo '<script type="text/template" id="oria-field-row-template">';
        self::render_field_row('__INDEX__', array('key' => '', 'label' => '', 'type' => 'text', 'required' => 0, 'enabled' => 1, 'options' => array()), $types, true);
        echo '</script>';
    }

    private static function render_field_row($index, $field, $types, $template = false)
    {
        $name = 'fields[' . $index . ']';
        $options = isset($field['options']) && is_array($field['options']) ? implode("\n", $field['options']) : '';

        echo '<tr class="oria-field-row">';
        echo '<td><input type="checkbox" name="' . esc_attr($name) . '[enabled]" value="1" ' . checked(1, !empty($field['enabled']) ? 1 : 0, false) . '></td>';
        echo '<td><input type="text" class="regular-text" maxlength="60" pattern="[a-z0-9_]+" name="' . esc_attr($name) . '[key]" value="' . esc_attr($field['key']) . '" ' . ($template ? 'placeholder="custom_field"' : '') . '></td>';
        echo '<td><input type="text" class="regular-text" maxlength="120" name="' . esc_attr($name) . '[label]" value="' . esc_attr($field['label']) . '"></td>';
        echo '<td><select name="' . esc_attr($name) . '[type]">';
        foreach ($types as $type => $label) {
            echo '<option value="' . esc_attr($type) . '" ' . selected($type, $field['type'], false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td>';
        $sections = array('contact' => 'اطلاعات تماس', 'property' => 'مشخصات ملک', 'needs' => 'نیازها', 'preferences' => 'ترجیحات', 'extra' => 'توضیحات تکمیلی');
        echo '<td><select name="' . esc_attr($name) . '[section]">';
        foreach ($sections as $section_key => $section_label) {
            echo '<option value="' . esc_attr($section_key) . '" ' . selected(isset($field['section']) ? $field['section'] : 'property', $section_key, false) . '>' . esc_html($section_label) . '</option>';
        }
        echo '</select></td>';
        $scopes = array('all' => 'همه انواع', 'office' => 'دفتر کار', 'administrative_building' => 'ساختمان اداری', 'residential_apartment' => 'آپارتمان مسکونی');
        $field_scopes = isset($field['project_types']) && is_array($field['project_types']) ? $field['project_types'] : array('all');
        echo '<td><select name="' . esc_attr($name) . '[project_types][]" multiple size="2">';
        foreach ($scopes as $scope_key => $scope_label) {
            echo '<option value="' . esc_attr($scope_key) . '" ' . selected(in_array($scope_key, $field_scopes, true), true, false) . '>' . esc_html($scope_label) . '</option>';
        }
        echo '</select></td>';
        echo '<td><input type="checkbox" name="' . esc_attr($name) . '[required]" value="1" ' . checked(1, !empty($field['required']) ? 1 : 0, false) . '></td>';
        echo '<td><textarea rows="2" name="' . esc_attr($name) . '[options]" placeholder="فقط برای فیلد انتخابی">' . esc_textarea($options) . '</textarea></td>';
        echo '<td><label><input type="checkbox" name="' . esc_attr($name) . '[delete]" value="1"> حذف</label></td>';
        echo '<td><button type="button" class="button button-small oria-move-up" aria-label="انتقال به بالا">↑</button> <button type="button" class="button button-small oria-move-down" aria-label="انتقال به پایین">↓</button></td>';
        echo '</tr>';
    }
}
