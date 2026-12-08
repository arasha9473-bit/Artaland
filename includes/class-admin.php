<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Admin
{
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'register_menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('admin_post_oria_update_request', array(__CLASS__, 'handle_update_request'));
        add_action('admin_post_oria_private_media', array(__CLASS__, 'handle_private_media'));
        add_action('admin_post_oria_run_analysis', array(__CLASS__, 'handle_run_analysis'));
        add_action('admin_post_oria_issue_tracking_link', array(__CLASS__, 'handle_issue_tracking_link'));
    }

    public static function register_menu()
    {
        add_menu_page('Office Renovation AI', 'Office Renovation AI', 'manage_options', 'oria-dashboard', array(__CLASS__, 'render_dashboard'), 'dashicons-building', 58);
        add_submenu_page('oria-dashboard', 'داشبورد', 'داشبورد', 'manage_options', 'oria-dashboard', array(__CLASS__, 'render_dashboard'));
        add_submenu_page('oria-dashboard', 'مشتریان', 'مشتریان', 'manage_options', 'oria-customers', array(__CLASS__, 'render_customers'));
        add_submenu_page('oria-dashboard', 'درخواست‌ها', 'درخواست‌ها', 'manage_options', 'oria-requests', array(__CLASS__, 'render_requests'));
        add_submenu_page('oria-dashboard', 'گزارش پیامک‌ها', 'گزارش پیامک‌ها', 'manage_options', 'oria-sms-logs', array(__CLASS__, 'render_sms_logs'));
        add_submenu_page('oria-dashboard', 'تنظیمات', 'تنظیمات', 'manage_options', 'oria-settings', array('ORIA_Settings', 'render_page'));
    }

    public static function enqueue_assets($hook)
    {
        if (strpos((string) $hook, 'oria-') === false) { return; }

        wp_enqueue_script('oria-admin-settings', ORIA_URL . 'assets/js/admin-settings.js', array(), ORIA_VERSION, true);
        wp_enqueue_style('oria-admin', ORIA_URL . 'assets/css/admin.css', array(), ORIA_VERSION);

        $gold = ORIA_Settings::get('theme_gold', '#C9A646');
        $black = ORIA_Settings::get('theme_black', '#111714');
        $green = ORIA_Settings::get('theme_green', '#087A55');
        $custom = ':root{--oria-admin-gold:' . sanitize_hex_color($gold) . ';--oria-admin-black:' . sanitize_hex_color($black) . ';--oria-admin-green:' . sanitize_hex_color($green) . ';}';
        wp_add_inline_style('oria-admin', $custom);
    }

    public static function render_dashboard()
    {
        if (!current_user_can('manage_options')) { return; }

        $customers = self::count_rows('customers');
        $requests = self::count_rows('requests');
        $verified = self::count_rows('customers', 'phone_verified = 1');
        $new_requests = self::count_rows('requests', "status IN ('submitted','new')");
        $contacted = self::count_rows('requests', "status = 'contacted'");
        $sms_errors = self::count_rows('sms_logs', "status = 'failed'");
        $analysis_waiting = self::count_rows('requests', "analysis_status IN ('queued','retrying','processing')");
        $analysis_failed = self::count_rows('requests', "analysis_status = 'failed'");

        echo '<div class="wrap oria-admin-wrap" dir="rtl">';
        echo '<div class="oria-admin-hero"><span>ARTALAND · RENOVATION INTELLIGENCE</span><h1>Office Renovation AI</h1><p>مدیریت مشتریان، پروژه‌ها و ارتباطات بازسازی فضاهای اداری</p></div>';
        echo '<div class="oria-dashboard-cards">';
        self::dashboard_card('کل مشتریان', $customers, 'oria-customers');
        self::dashboard_card('کل درخواست‌ها', $requests, 'oria-requests');
        self::dashboard_card('موبایل تأییدشده', $verified, 'oria-customers');
        self::dashboard_card('در انتظار پیگیری', $new_requests, 'oria-requests');
        self::dashboard_card('پیگیری‌شده', $contacted, 'oria-requests');
        self::dashboard_card('خطاهای پیامک', $sms_errors, 'oria-sms-logs');
        self::dashboard_card('تحلیل‌های در صف', $analysis_waiting, 'oria-requests');
        self::dashboard_card('تحلیل‌های ناموفق', $analysis_failed, 'oria-requests');
        echo '</div>';
        echo '<div class="oria-admin-quicklinks"><a href="' . esc_url(admin_url('admin.php?page=oria-requests')) . '">مشاهده درخواست‌ها ←</a><a href="' . esc_url(admin_url('admin.php?page=oria-customers')) . '">مدیریت مشتریان ←</a><a href="' . esc_url(admin_url('admin.php?page=oria-settings')) . '">تنظیمات افزونه ←</a></div>';
        echo '</div>';
    }

    private static function dashboard_card($label, $value, $page)
    {
        $url = admin_url('admin.php?page=' . $page);
        echo '<a class="oria-dashboard-card" href="' . esc_url($url) . '"><span>' . esc_html($label) . '</span><strong>' . esc_html(number_format_i18n((int) $value)) . '</strong></a>';
    }

    private static function count_rows($name, $where = '1=1')
    {
        global $wpdb;
        $table = ORIA_Database::table($name);
        if (!$table) { return 0; }
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
    }

    public static function render_customers()
    {
        if (!current_user_can('manage_options')) { return; }

        global $wpdb;
        $table = ORIA_Database::table('customers');
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $per_page = 30;
        $where = '1=1';
        $params = array();

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where = '(full_name LIKE %s OR phone LIKE %s OR company_name LIKE %s OR email LIKE %s)';
            $params = array($like, $like, $like, $like);
        }

        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        $total = $params ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);
        $offset = ($page - 1) * $per_page;
        $sql = "SELECT id, full_name, phone, phone_verified, email, company_name, job_title, created_at FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
        $query_params = array_merge($params, array($per_page, $offset));
        $rows = $wpdb->get_results($wpdb->prepare($sql, $query_params));

        echo '<div class="wrap oria-admin-wrap" dir="rtl"><h1>مشتریان</h1><p>هر شماره موبایل تأییدشده یک پرونده مشتری دارد و می‌تواند چند درخواست پروژه ایجاد کند.</p>';
        echo '<form method="get" class="oria-admin-search"><input type="hidden" name="page" value="oria-customers"><input type="search" name="s" value="' . esc_attr($search) . '" placeholder="جست‌وجو بر اساس نام، موبایل یا شرکت"><button class="button">جست‌وجو</button></form>';
        echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>نام</th><th>موبایل</th><th>وضعیت موبایل</th><th>شرکت</th><th>ایمیل</th><th>تاریخ ثبت</th></tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="7">مشتری‌ای با این مشخصات پیدا نشد.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $badge = !empty($row->phone_verified) ? '<span class="oria-admin-status is-success">تأیید شده</span>' : '<span class="oria-admin-status">تأیید نشده</span>';
                echo '<tr><td>' . esc_html($row->id) . '</td><td><strong>' . esc_html($row->full_name) . '</strong><br><small>' . esc_html($row->job_title) . '</small></td><td dir="ltr">' . esc_html($row->phone) . '</td><td>' . $badge . '</td><td>' . esc_html($row->company_name) . '</td><td>' . esc_html($row->email) . '</td><td>' . esc_html($row->created_at) . '</td></tr>';
            }
        }

        echo '</tbody></table>';
        self::render_pagination('oria-customers', $page, $per_page, $total, $search);
        echo '</div>';
    }

    public static function render_requests()
    {
        if (!current_user_can('manage_options')) { return; }

        $request_id = isset($_GET['request_id']) ? absint($_GET['request_id']) : 0;
        if ($request_id) {
            self::render_request_detail($request_id);
            return;
        }

        global $wpdb;
        $requests = ORIA_Database::table('requests');
        $customers = ORIA_Database::table('customers');
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $per_page = 30;
        $where = array('1=1');
        $params = array();

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(c.full_name LIKE %s OR c.phone LIKE %s OR r.city LIKE %s)';
            array_push($params, $like, $like, $like);
        }

        $allowed_statuses = array('submitted', 'contacted', 'visit_scheduled', 'proposal_sent', 'won', 'lost');
        if (in_array($status, $allowed_statuses, true)) {
            $where[] = 'r.status = %s';
            $params[] = $status;
        }

        $where_sql = implode(' AND ', $where);
        $count_sql = "SELECT COUNT(*) FROM {$requests} r LEFT JOIN {$customers} c ON c.id = r.customer_id WHERE {$where_sql}";
        $total = $params ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);
        $offset = ($page - 1) * $per_page;
        $sql = "SELECT r.id, r.status, r.analysis_status, r.lead_score, r.city, r.area_sqm, r.created_at, c.full_name, c.phone,
                       (SELECT COUNT(*) FROM " . ORIA_Database::table('media') . " m WHERE m.request_id = r.id) AS image_count
                FROM {$requests} r
                LEFT JOIN {$customers} c ON c.id = r.customer_id
                WHERE {$where_sql}
                ORDER BY r.id DESC
                LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($params, array($per_page, $offset))));

        echo '<div class="wrap oria-admin-wrap" dir="rtl"><h1>درخواست‌های بازسازی</h1><p>از این بخش می‌توانید اطلاعات اولیه هر پروژه، تصاویر، وضعیت درخواست و گزارش ارزیابی را مشاهده کنید.</p>';
        echo '<form method="get" class="oria-admin-search"><input type="hidden" name="page" value="oria-requests"><input type="search" name="s" value="' . esc_attr($search) . '" placeholder="جست‌وجو نام مشتری، موبایل یا شهر"><select name="status"><option value="">همه وضعیت‌ها</option>';
        foreach (self::status_labels() as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($status, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select><button class="button">اعمال فیلتر</button></form>';

        echo '<table class="widefat striped"><thead><tr><th>شماره</th><th>مشتری</th><th>موبایل</th><th>شهر</th><th>متراژ</th><th>تصاویر</th><th>امتیاز پیگیری</th><th>وضعیت فروش</th><th>تحلیل</th><th>تاریخ</th><th>جزئیات</th></tr></thead><tbody>';
        if (empty($rows)) {
            echo '<tr><td colspan="11">درخواستی با این مشخصات پیدا نشد.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $detail_url = add_query_arg(array('page' => 'oria-requests', 'request_id' => (int) $row->id), admin_url('admin.php'));
                echo '<tr><td>#' . esc_html($row->id) . '</td><td><strong>' . esc_html($row->full_name ? $row->full_name : '—') . '</strong></td><td dir="ltr">' . esc_html($row->phone ? $row->phone : '—') . '</td><td>' . esc_html($row->city ? $row->city : '—') . '</td><td>' . esc_html($row->area_sqm ? $row->area_sqm : '—') . '</td><td>' . esc_html((int) $row->image_count) . '</td><td><span class="oria-admin-status is-gold">' . esc_html((int) $row->lead_score) . '/100</span></td><td>' . esc_html(self::status_label($row->status)) . '</td><td>' . esc_html(self::analysis_status_label($row->analysis_status)) . '</td><td>' . esc_html($row->created_at) . '</td><td><a class="button button-small" href="' . esc_url($detail_url) . '">مشاهده پرونده</a></td></tr>';
            }
        }
        echo '</tbody></table>';
        self::render_pagination('oria-requests', $page, $per_page, $total, $search, $status);
        echo '</div>';
    }

    private static function render_request_detail($request_id)
    {
        global $wpdb;

        $requests = ORIA_Database::table('requests');
        $customers = ORIA_Database::table('customers');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT r.*, c.full_name, c.phone, c.email, c.company_name, c.job_title
             FROM {$requests} r
             LEFT JOIN {$customers} c ON c.id = r.customer_id
             WHERE r.id = %d LIMIT 1",
            absint($request_id)
        ));

        if (!$row) {
            echo '<div class="wrap" dir="rtl"><h1>درخواست پیدا نشد.</h1></div>';
            return;
        }

        $form_data = json_decode((string) $row->form_data, true);
        $preferences = json_decode((string) $row->preferences, true);
        $form_data = is_array($form_data) ? $form_data : array();
        $preferences = is_array($preferences) ? $preferences : array();
        $fields = ORIA_Settings::form_fields(true);
        $field_labels = array();
        $field_options = array();
        foreach ($fields as $field) {
            if (empty($field['key'])) { continue; }
            $field_key = sanitize_key($field['key']);
            $field_labels[$field_key] = isset($field['label']) ? $field['label'] : $field_key;
            $field_options[$field_key] = array();
            if (isset($field['options']) && is_array($field['options'])) {
                foreach ($field['options'] as $raw_option) {
                    $parts = explode('|', (string) $raw_option, 3);
                    $option_label = isset($parts[0]) ? trim($parts[0]) : '';
                    $option_value = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : $option_label;
                    if ($option_value !== '') { $field_options[$field_key][$option_value] = $option_label; }
                }
            }
        }

        $media_table = ORIA_Database::table('media');
        $media = $wpdb->get_results($wpdb->prepare("SELECT id, mime_type, image_width, image_height, file_size, space_label, created_at FROM {$media_table} WHERE request_id = %d ORDER BY id ASC", $request_id));
        $events_table = ORIA_Database::table('events');
        $events = $wpdb->get_results($wpdb->prepare("SELECT event_type, event_data, created_at FROM {$events_table} WHERE request_id = %d ORDER BY id DESC LIMIT 30", $request_id));

        $back_url = admin_url('admin.php?page=oria-requests');
        echo '<div class="wrap oria-admin-wrap" dir="rtl"><p><a href="' . esc_url($back_url) . '">← بازگشت به درخواست‌ها</a></p>';
        if (isset($_GET['oria_analysis'])) {
            $analysis_notice = sanitize_key(wp_unslash($_GET['oria_analysis']));
            if ($analysis_notice === 'queued') { echo '<div class="notice notice-success"><p>درخواست تحلیل در صف اجرا قرار گرفت.</p></div>'; }
            elseif ($analysis_notice === 'failed') { echo '<div class="notice notice-error"><p>امکان برنامه‌ریزی تحلیل نبود؛ رضایت مشتری و کلید API را بررسی کنید.</p></div>'; }
        }
        if (isset($_GET['oria_update']) && sanitize_key(wp_unslash($_GET['oria_update'])) === 'saved') {
            echo '<div class="notice notice-success is-dismissible"><p>وضعیت درخواست ذخیره شد.</p></div>';
        } elseif (isset($_GET['oria_update']) && sanitize_key(wp_unslash($_GET['oria_update'])) === 'failed') {
            echo '<div class="notice notice-error is-dismissible"><p>ذخیره تغییرات انجام نشد.</p></div>';
        }
        echo '<div class="oria-admin-detail-head"><div><span>پرونده پروژه</span><h1>درخواست شماره #' . esc_html($row->id) . '</h1><p>' . esc_html($row->created_at) . '</p></div><span class="oria-admin-status is-gold">' . esc_html(self::status_label($row->status)) . '</span></div>';

        $tracking_key = 'oria_admin_tracking_link_' . get_current_user_id() . '_' . absint($request_id);
        $issued_tracking_url = get_transient($tracking_key);
        if (isset($_GET['oria_tracking']) && sanitize_key(wp_unslash($_GET['oria_tracking'])) === 'issued') {
            echo '<div class="notice notice-success inline"><p>لینک اختصاصی جدید صادر شد. لینک قبلی این درخواست دیگر معتبر نیست؛ لینک زیر را برای مشتری ارسال کنید.</p></div>';
        }
        echo '<section class="oria-admin-panel oria-admin-tracking-panel"><div class="oria-admin-panel-title"><h2>لینک اختصاصی پیگیری مشتری</h2><span class="oria-admin-status is-green">دسترسی امن</span></div>';
        echo '<p>مشتری با این لینک می‌تواند صفحه گزارش را دوباره باز کند. صدور لینک جدید، لینک قبلی همین درخواست را باطل می‌کند.</p>';
        if ($issued_tracking_url) {
            echo '<label class="oria-admin-tracking-label" for="oria-customer-tracking-link">لینک آماده ارسال به مشتری</label>';
            echo '<div class="oria-admin-tracking-controls"><input type="text" id="oria-customer-tracking-link" readonly value="' . esc_attr($issued_tracking_url) . '"><button type="button" class="button button-primary" data-copy-request-link>کپی لینک</button><a class="button" href="' . esc_url($issued_tracking_url) . '" target="_blank" rel="noopener noreferrer">باز کردن صفحه مشتری</a></div>';
        } else {
            echo '<p class="oria-admin-info">برای این پرونده لینک تازه‌ای از پیشخوان صادر نشده است. در صورت نیاز می‌توانید لینک جدید بسازید.</p>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="oria-issue-tracking-form">';
        echo '<input type="hidden" name="action" value="oria_issue_tracking_link"><input type="hidden" name="request_id" value="' . esc_attr($request_id) . '">';
        wp_nonce_field('oria_issue_tracking_link_' . $request_id);
        submit_button('صدور لینک جدید برای مشتری', 'secondary', 'submit', false);
        echo '</form><small class="description">لینک را فقط از طریق راه ارتباطی تأییدشده برای همان مشتری ارسال کنید.</small></section>';

        echo '<div class="oria-admin-detail-grid"><section class="oria-admin-panel"><h2>اطلاعات مشتری</h2>';
        echo '<dl class="oria-detail-list">';
        self::detail_item('نام مشتری', $row->full_name);
        self::detail_item('شماره موبایل', $row->phone);
        self::detail_item('ایمیل', $row->email);
        self::detail_item('شرکت', $row->company_name);
        self::detail_item('سمت', $row->job_title);
        echo '</dl></section>';

        echo '<section class="oria-admin-panel"><h2>مشخصات پروژه</h2><dl class="oria-detail-list">';
        $project_type_labels = array('office' => 'دفتر کار و فضای شرکتی', 'administrative_building' => 'ساختمان اداری', 'residential_apartment' => 'آپارتمان مسکونی');
        $project_type_label = isset($project_type_labels[$row->project_type]) ? $project_type_labels[$row->project_type] : 'پروژه نوسازی';
        self::detail_item('نوع پروژه', $project_type_label);
        foreach ($form_data as $key => $value) {
            $label = isset($field_labels[$key]) ? $field_labels[$key] : $key;
            self::detail_item($label, self::display_field_value($key, $value, $field_options));
        }
        foreach ($preferences as $key => $value) {
            self::detail_item(self::preference_label($key), self::display_field_value($key, $value, $field_options));
        }
        self::detail_item('رضایت پردازش هوش مصنوعی', $row->ai_processing_consent ? 'داده شده' : 'داده نشده');
        self::detail_item('امتیاز اولویت پیگیری (داخلی)', (int) $row->lead_score . ' از ۱۰۰ — ' . ORIA_Lead_Scoring::label($row->lead_score));
        self::detail_item('وضعیت تحلیل هوشمند', self::analysis_status_label($row->analysis_status));
        echo '</dl></section></div>';

        $latest_analysis = ORIA_Analysis_Engine::latest_analysis($request_id);
        $analysis_history = $wpdb->get_results($wpdb->prepare(
            "SELECT id, provider, model, status, error_code, latency_ms, created_at, completed_at
             FROM " . ORIA_Database::table('analyses') . " WHERE request_id = %d ORDER BY id DESC LIMIT 8",
            $request_id
        ));
        echo '<section class="oria-admin-panel oria-admin-report-panel"><div class="oria-admin-panel-title"><h2>گزارش تحلیل هوشمند (Mixed)</h2><span class="oria-admin-status is-green">' . esc_html(self::analysis_status_label($row->analysis_status)) . '</span></div>';

        if (!$row->ai_processing_consent) {
            echo '<div class="oria-admin-info">مشتری اجازه ارسال تصاویر به سرویس هوش مصنوعی را نداده است. گزارش خودکار در این پرونده قابل اجرا نیست.</div>';
        } elseif ($latest_analysis && $latest_analysis->status === 'completed') {
            $report_data = json_decode((string) $latest_analysis->report_json, true);
            if (is_array($report_data)) {
                self::render_analysis_report($report_data);
            } else {
                echo '<div class="oria-admin-info is-warning">داده گزارش قابل خواندن نیست؛ تحلیل را دوباره اجرا کنید.</div>';
            }
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="oria-analysis-run-form">';
            echo '<input type="hidden" name="action" value="oria_run_analysis"><input type="hidden" name="request_id" value="' . esc_attr($request_id) . '">';
            wp_nonce_field('oria_run_analysis_' . $request_id);
            submit_button('اجرای دوباره تحلیل', 'secondary', 'submit', false);
            echo '</form>';
        } else {
            echo '<div class="oria-admin-info">';
            if ($row->analysis_status === 'queued' || $row->analysis_status === 'retrying') {
                echo 'تحلیل در صف اجرا قرار دارد. اجرای WP-Cron به بازدید سایت یا cron سرور وابسته است.';
            } elseif ($row->analysis_status === 'failed') {
                echo 'تحلیل قبلی ناموفق بوده است. کلید API، سهمیه سرویس و دسترسی تصاویر را بررسی و سپس دوباره اجرا کنید.';
            } elseif ($row->analysis_status === 'awaiting_configuration') {
                echo 'کلید API یا سرویس بینایی هنوز تنظیم نشده است. ابتدا تنظیمات هوش مصنوعی را کامل کنید.';
            } elseif ($row->analysis_status === 'awaiting_manual') {
                echo 'اجرای خودکار غیرفعال است؛ مدیر می‌تواند تحلیل را از همین پرونده به‌صورت دستی شروع کند.';
            } else {
                echo 'برای این درخواست هنوز گزارش تحلیل تولید نشده است.';
            }
            echo '</div>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="oria-analysis-run-form">';
            echo '<input type="hidden" name="action" value="oria_run_analysis"><input type="hidden" name="request_id" value="' . esc_attr($request_id) . '">';
            wp_nonce_field('oria_run_analysis_' . $request_id);
            submit_button('اجرای تحلیل / تلاش مجدد', 'primary', 'submit', false);
            echo '</form>';
        }

        if (!empty($analysis_history)) {
            echo '<details class="oria-analysis-history"><summary>تاریخچه اجراهای تحلیل (' . esc_html(count($analysis_history)) . ')</summary>';
            echo '<table class="widefat striped"><thead><tr><th>زمان</th><th>سرویس</th><th>مدل</th><th>وضعیت</th><th>مدت</th><th>کد خطا</th></tr></thead><tbody>';
            foreach ($analysis_history as $analysis_row) {
                echo '<tr><td>' . esc_html($analysis_row->created_at) . '</td><td>' . esc_html($analysis_row->provider) . '</td><td><code>' . esc_html($analysis_row->model) . '</code></td><td>' . esc_html($analysis_row->status) . '</td><td>' . esc_html($analysis_row->latency_ms ? $analysis_row->latency_ms . ' ms' : '—') . '</td><td>' . esc_html($analysis_row->error_code ? $analysis_row->error_code : '—') . '</td></tr>';
            }
            echo '</tbody></table></details>';
        }
        echo '</section>';

        echo '<section class="oria-admin-panel oria-admin-media-panel"><h2>تصاویر بارگذاری‌شده (' . esc_html(count($media)) . ')</h2><div class="oria-admin-media-grid">';
        if (empty($media)) {
            echo '<p>تصویری برای این درخواست ثبت نشده است.</p>';
        } else {
            foreach ($media as $item) {
                $url = wp_nonce_url(
                    add_query_arg(array('action' => 'oria_private_media', 'media_id' => (int) $item->id), admin_url('admin-post.php')),
                    'oria_private_media_' . (int) $item->id
                );
                $image_label = isset($item->space_label) && $item->space_label === 'customer_additional' ? 'تصویر تکمیلی مشتری' : 'تصویر اولیه';
                echo '<a class="oria-admin-media-item" href="' . esc_url($url) . '" target="_blank" rel="noopener"><img src="' . esc_url($url) . '" alt="تصویر پروژه"><span>' . esc_html($item->image_width . ' × ' . $item->image_height . ' · ' . $image_label) . '</span></a>';
            }
        }
        echo '</div><p class="description">تصاویر در مسیر خصوصی نگهداری می‌شوند و فقط مدیران مجاز می‌توانند آن‌ها را مشاهده کنند.</p></section>';

        echo '<section class="oria-admin-panel"><h2>وضعیت درخواست</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="oria_update_request"><input type="hidden" name="request_id" value="' . esc_attr($row->id) . '">';
        wp_nonce_field('oria_update_request_' . (int) $row->id);
        echo '<div class="oria-admin-edit-grid"><label>وضعیت پروژه<select name="status">';
        foreach (self::status_labels() as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($row->status, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label></div>';
        submit_button('ذخیره پیگیری');
        echo '</form></section>';

        echo '<section class="oria-admin-panel"><h2>تاریخچه فعالیت</h2><ul class="oria-event-list">';
        if (empty($events)) {
            echo '<li>رویدادی ثبت نشده است.</li>';
        } else {
            foreach ($events as $event) {
                $data = json_decode((string) $event->event_data, true);
                $label = self::event_label($event->event_type);
                if (is_array($data) && !empty($data['note'])) { $label .= ' — ' . sanitize_text_field($data['note']); }
                echo '<li><strong>' . esc_html($label) . '</strong><time>' . esc_html($event->created_at) . '</time>';
                if (is_array($data) && !empty($data['provider_message'])) {
                    echo '<small class="oria-provider-diagnostic">' . esc_html(($data['provider'] ?? '') . ' · ' . ($data['provider_code'] ?? '') . ' · ' . $data['provider_message']) . '</small>';
                } elseif (is_array($data) && !empty($data['reason'])) {
                    echo '<small class="oria-provider-diagnostic">کد تشخیصی: ' . esc_html($data['reason']) . '</small>';
                }
                echo '</li>';
            }
        }
        echo '</ul></section></div>';
    }

    private static function render_analysis_report(array $report)
    {
        echo '<div class="oria-report-summary"><span>خلاصه ارزیابی اولیه</span><p>' . esc_html(isset($report['summary']) ? $report['summary'] : '') . '</p><small>نوع فضای قابل مشاهده: ' . esc_html(isset($report['space_type']) ? $report['space_type'] : 'نامشخص') . '</small></div>';

        self::render_report_list('نقاط قوت قابل مشاهده', isset($report['strengths']) ? $report['strengths'] : array(), 'oria-report-strengths');
        self::render_report_list('فرصت‌های بهبود', isset($report['improvement_opportunities']) ? $report['improvement_opportunities'] : array(), 'oria-report-improvements');

        $recommendations = isset($report['recommendations']) && is_array($report['recommendations']) ? $report['recommendations'] : array();
        if (!empty($recommendations)) {
            echo '<h3>پیشنهادهای بازسازی</h3><div class="oria-report-recommendations">';
            foreach ($recommendations as $item) {
                if (!is_array($item)) { continue; }
                $priority = isset($item['priority']) ? $item['priority'] : 'medium';
                echo '<article><div><strong>' . esc_html(isset($item['title']) ? $item['title'] : '') . '</strong><span class="oria-priority-badge is-' . esc_attr($priority) . '">' . esc_html(self::priority_label($priority)) . '</span></div><p>' . esc_html(isset($item['detail']) ? $item['detail'] : '') . '</p></article>';
            }
            echo '</div>';
        }

        $observations = isset($report['visual_observations']) && is_array($report['visual_observations']) ? $report['visual_observations'] : array();
        if (!empty($observations)) {
            echo '<h3>مشاهدات تصویری</h3><ul class="oria-report-observations">';
            foreach ($observations as $item) {
                if (!is_array($item)) { continue; }
                $confidence = isset($item['confidence']) ? $item['confidence'] : 'low';
                $confidence_label = ($confidence === 'high') ? 'زیاد' : (($confidence === 'medium') ? 'متوسط' : 'محدود');
                echo '<li><strong>' . esc_html(isset($item['area']) ? $item['area'] : '') . '</strong><span>' . esc_html(isset($item['detail']) ? $item['detail'] : '') . '</span><small>اطمینان مشاهده: ' . esc_html($confidence_label) . '</small></li>';
            }
            echo '</ul>';
        }

        self::render_report_list('جهت‌گیری سبک و طراحی', isset($report['style_direction']) ? $report['style_direction'] : array());
        self::render_report_list('اقدام‌های اولویت‌دار', isset($report['priority_actions']) ? $report['priority_actions'] : array());
        self::render_report_list('پرسش‌های جلسه مشاوره', isset($report['consultation_questions']) ? $report['consultation_questions'] : array());
        self::render_report_list('موارد نیازمند بررسی حضوری', isset($report['on_site_checks']) ? $report['on_site_checks'] : array());
        self::render_report_list('محدودیت‌های تحلیل تصویری', isset($report['limitations']) ? $report['limitations'] : array());

        echo '<div class="oria-report-handoff"><strong>جمع‌بندی برای تیم طراحی و فروش</strong><p>' . esc_html(isset($report['sales_handoff']) ? $report['sales_handoff'] : '') . '</p></div>';
        echo '<p class="oria-report-disclaimer">این گزارش ارزیابی اولیه مبتنی بر تصاویر و اطلاعات ثبت‌شده است؛ جایگزین بازدید، بررسی فنی، نقشه اجرایی یا برآورد قیمت نیست.</p>';
    }

    private static function render_report_list($title, $items, $class = '')
    {
        if (!is_array($items) || empty($items)) { return; }
        echo '<div class="oria-report-list ' . esc_attr($class) . '"><h3>' . esc_html($title) . '</h3><ul>';
        foreach ($items as $item) {
            if (is_scalar($item)) { echo '<li>' . esc_html((string) $item) . '</li>'; }
        }
        echo '</ul></div>';
    }

    private static function priority_label($priority)
    {
        $labels = array('high' => 'اولویت بالا', 'medium' => 'اولویت متوسط', 'low' => 'اولویت پایین');
        return isset($labels[$priority]) ? $labels[$priority] : 'اولویت متوسط';
    }

    private static function analysis_status_label($status)
    {
        $labels = array(
            'not_started' => 'شروع نشده',
            'not_consented' => 'بدون رضایت تحلیل',
            'awaiting_manual' => 'در انتظار اجرای دستی',
            'awaiting_configuration' => 'در انتظار تنظیم سرویس هوش مصنوعی',
            'queued' => 'در صف تحلیل',
            'processing' => 'در حال تحلیل',
            'retrying' => 'تلاش مجدد برنامه‌ریزی شده',
            'completed' => 'تحلیل تکمیل شد',
            'failed' => 'تحلیل ناموفق',
        );
        return isset($labels[$status]) ? $labels[$status] : sanitize_text_field($status);
    }

    public static function handle_issue_tracking_link()
    {
        if (!current_user_can('manage_options')) { wp_die('دسترسی غیرمجاز', 403); }

        $request_id = isset($_POST['request_id']) ? absint(wp_unslash($_POST['request_id'])) : 0;
        check_admin_referer('oria_issue_tracking_link_' . $request_id);
        if (!$request_id) { wp_die('شناسه درخواست معتبر نیست.', 400); }

        global $wpdb;
        $requests_table = ORIA_Database::table('requests');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, customer_id FROM {$requests_table} WHERE id = %d LIMIT 1",
            $request_id
        ));
        if (!$row) { wp_die('درخواست پیدا نشد.', 404); }

        $page_url = self::customer_form_page_url();
        if (!$page_url) { wp_die('برای ساخت لینک، ابتدا یک برگه منتشرشده شامل کد کوتاه [office_renovation_assistant] ایجاد کنید.', 400); }

        try {
            $token = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            wp_die('ساخت توکن امن ممکن نشد.', 500);
        }

        $updated = $wpdb->update(
            $requests_table,
            array('public_token' => hash_hmac('sha256', $token, wp_salt('auth'))),
            array('id' => $request_id),
            array('%s'),
            array('%d')
        );
        if ($updated === false) { wp_die('ذخیره لینک اختصاصی انجام نشد.', 500); }

        $tracking_url = $page_url . '#oria-request=' . $request_id . '.' . $token;
        $transient_key = 'oria_admin_tracking_link_' . get_current_user_id() . '_' . $request_id;
        set_transient($transient_key, $tracking_url, 30 * MINUTE_IN_SECONDS);

        $events_table = ORIA_Database::table('events');
        $wpdb->insert($events_table, array(
            'request_id' => $request_id,
            'customer_id' => (int) $row->customer_id,
            'actor_user_id' => get_current_user_id(),
            'event_type' => 'customer_tracking_link_issued',
            'event_data' => wp_json_encode(array('source' => 'admin', 'previous_token_invalidated' => true)),
            'created_at' => ORIA_Database::now(),
        ));

        wp_safe_redirect(add_query_arg(
            array('page' => 'oria-requests', 'request_id' => $request_id, 'oria_tracking' => 'issued'),
            admin_url('admin.php')
        ));
        exit;
    }

    private static function customer_form_page_url()
    {
        $pages = get_posts(array(
            'post_type' => 'page',
            'post_status' => 'publish',
            'numberposts' => 100,
            'orderby' => 'ID',
            'order' => 'ASC',
        ));
        foreach ($pages as $page) {
            if ($page instanceof WP_Post && has_shortcode((string) $page->post_content, 'office_renovation_assistant')) {
                return get_permalink($page->ID);
            }
        }
        return false;
    }

    public static function handle_run_analysis()
    {
        if (!current_user_can('manage_options')) { wp_die('دسترسی غیرمجاز', 403); }
        $request_id = isset($_POST['request_id']) ? absint(wp_unslash($_POST['request_id'])) : 0;
        check_admin_referer('oria_run_analysis_' . $request_id);

        $result = ORIA_Analysis_Engine::schedule_manual($request_id);
        $status = is_wp_error($result) ? 'failed' : 'queued';
        wp_safe_redirect(add_query_arg(array(
            'page' => 'oria-requests',
            'request_id' => $request_id,
            'oria_analysis' => $status,
        ), admin_url('admin.php')));
        exit;
    }

    public static function handle_update_request()
    {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی غیرمجاز', 403);
        }

        $request_id = isset($_POST['request_id']) ? absint(wp_unslash($_POST['request_id'])) : 0;
        check_admin_referer('oria_update_request_' . $request_id);

        $allowed = array_keys(self::status_labels());
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'submitted';
        if (!in_array($status, $allowed, true)) { $status = 'submitted'; }


        global $wpdb;
        $table = ORIA_Database::table('requests');
        $old = $wpdb->get_row($wpdb->prepare("SELECT status FROM {$table} WHERE id = %d", $request_id));
        if (!$old) { wp_die('درخواست پیدا نشد.', 404); }

        $updated = $wpdb->update($table, array(
            'status' => $status,
            'updated_at' => ORIA_Database::now(),
        ), array('id' => $request_id));

        if ($updated === false) {
            wp_safe_redirect(add_query_arg(array('page' => 'oria-requests', 'request_id' => $request_id, 'oria_update' => 'failed'), admin_url('admin.php')));
            exit;
        }

        $events = ORIA_Database::table('events');
        $wpdb->insert($events, array(
            'request_id' => $request_id,
            'customer_id' => null,
            'actor_user_id' => get_current_user_id(),
            'event_type' => 'sales_updated',
            'event_data' => wp_json_encode(array(
                'status' => $status,
                'status_changed' => ($old->status !== $status),
            )),
            'created_at' => ORIA_Database::now(),
        ));

        wp_safe_redirect(add_query_arg(array('page' => 'oria-requests', 'request_id' => $request_id, 'oria_update' => 'saved'), admin_url('admin.php')));
        exit;
    }

    public static function handle_private_media()
    {
        $media_id = isset($_GET['media_id']) ? absint(wp_unslash($_GET['media_id'])) : 0;
        check_admin_referer('oria_private_media_' . $media_id);
        ORIA_Media_Storage::send_to_browser($media_id);
    }

    private static function render_pagination($slug, $page, $per_page, $total, $search = '', $status = '')
    {
        $pages = (int) ceil($total / max(1, $per_page));
        if ($pages <= 1) { return; }

        echo '<div class="oria-admin-pagination">';
        for ($number = max(1, $page - 2); $number <= min($pages, $page + 2); $number++) {
            $url = add_query_arg(array(
                'page' => $slug,
                'paged' => $number,
                's' => $search,
                'status' => $status,
            ), admin_url('admin.php'));
            $class = ($number === $page) ? ' is-current' : '';
            echo '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($number) . '</a>';
        }
        echo '</div>';
    }

    private static function display_field_value($key, $value, array $field_options)
    {
        $key = sanitize_key((string) $key);
        $options = isset($field_options[$key]) && is_array($field_options[$key]) ? $field_options[$key] : array();
        if (is_array($value)) {
            $display = array();
            foreach ($value as $item) {
                if (!is_scalar($item)) { continue; }
                $item = sanitize_text_field((string) $item);
                $display[] = isset($options[$item]) ? $options[$item] : $item;
            }
            return empty($display) ? '—' : implode('، ', $display);
        }
        if (!is_scalar($value) || (string) $value === '') { return '—'; }
        $value = sanitize_text_field((string) $value);
        if (isset($options[$value])) { return $options[$value]; }

        $known_values = array(
            'preferred_style' => array(
                'modern_minimal' => 'مدرن و مینیمال',
                'warm_natural' => 'گرم و طبیعی',
                'industrial' => 'صنعتی و معاصر',
                'classic' => 'کلاسیک و لوکس',
                'functional' => 'ساده و کاربردی',
            ),
            'office_work_style' => array(
                'open_plan' => 'فضای باز و تیمی',
                'private_offices' => 'اتاق‌های مستقل',
                'hybrid' => 'ترکیبی',
            ),
        );
        if (isset($known_values[$key][$value])) { return $known_values[$key][$value]; }
        return $value;
    }

    private static function detail_item($label, $value)
    {
        if ($value === '' || $value === null) { $value = '—'; }
        echo '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html((string) $value) . '</dd></div>';
    }

    private static function status_labels()
    {
        return array(
            'submitted' => 'ثبت‌شده / در انتظار تماس',
            'contacted' => 'تماس گرفته شد',
            'visit_scheduled' => 'بازدید تنظیم شد',
            'proposal_sent' => 'پیشنهاد ارسال شد',
            'won' => 'تبدیل به قرارداد',
            'lost' => 'بسته‌شده / ناموفق',
        );
    }

    private static function status_label($status)
    {
        $labels = self::status_labels();
        return isset($labels[$status]) ? $labels[$status] : sanitize_text_field($status);
    }

    private static function preference_label($key)
    {
        $labels = array(
            'budget_range' => 'بودجه',
            'preferred_style' => 'سبک دلخواه',
            'renovation_level' => 'سطح بازسازی',
            'preferred_start' => 'زمان شروع',
            'project_goal' => 'هدف پروژه',
        );
        return isset($labels[$key]) ? $labels[$key] : $key;
    }

    private static function event_label($type)
    {
        $labels = array(
            'request_created' => 'درخواست ثبت شد',
            'customer_followup' => 'پیام یا درخواست تماس مشتری',
            'customer_tracking_link_issued' => 'لینک پیگیری مشتری صادر شد',
            'customer_images_added' => 'تصاویر تکمیلی از طرف مشتری ارسال شد',
            'sales_updated' => 'اطلاعات پیگیری فروش به‌روزرسانی شد',
            'analysis_completed' => 'تحلیل تکمیل شد',
            'analysis_queued' => 'تحلیل در صف قرار گرفت',
            'analysis_retry_scheduled' => 'تلاش مجدد تحلیل زمان‌بندی شد',
            'analysis_failed' => 'تحلیل ناموفق بود',
            'analysis_waiting_configuration' => 'تحلیل منتظر تنظیم سرویس است',
        );
        return isset($labels[$type]) ? $labels[$type] : sanitize_text_field($type);
    }

    public static function render_sms_logs()
    {
        if (!current_user_can('manage_options')) { return; }

        global $wpdb;
        $table = ORIA_Database::table('sms_logs');
        $rows = $wpdb->get_results("SELECT id, request_id, recipient_masked, purpose, body_id, provider_message_id, status, error_code, created_at FROM {$table} ORDER BY id DESC LIMIT 100");

        echo '<div class="wrap oria-admin-wrap" dir="rtl"><h1>گزارش پیامک‌های پترنی</h1>';
        echo '<p>برای حفظ حریم خصوصی، متن پیام و کد تأیید ذخیره نمی‌شوند و شماره مقصد به‌صورت ماسک‌شده نمایش داده می‌شود.</p>';
        echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>درخواست</th><th>گیرنده</th><th>کاربرد</th><th>شناسه پترن</th><th>شناسه ارسال</th><th>وضعیت</th><th>کد خطا</th><th>تاریخ</th></tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="9">هنوز گزارشی از ارسال پیامک ثبت نشده است.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $status_label = ($row->status === 'sent') ? 'پذیرفته‌شده توسط سرویس' : 'ناموفق';
                echo '<tr><td>' . esc_html($row->id) . '</td><td>' . esc_html($row->request_id ? $row->request_id : '—') . '</td><td dir="ltr">' . esc_html($row->recipient_masked) . '</td><td>' . esc_html($row->purpose) . '</td><td>' . esc_html($row->body_id) . '</td><td>' . esc_html($row->provider_message_id ? $row->provider_message_id : '—') . '</td><td>' . esc_html($status_label) . '</td><td>' . esc_html($row->error_code ? $row->error_code : '—') . '</td><td>' . esc_html($row->created_at) . '</td></tr>';
            }
        }

        echo '</tbody></table></div>';
    }
}
