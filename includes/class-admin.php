<?php
if (!defined('ABSPATH')) {
    exit;
}

final class ORIA_Admin
{
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'register_menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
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
        if (strpos((string) $hook, 'oria-') === false) {
            return;
        }

        wp_enqueue_script('oria-admin-settings', ORIA_URL . 'assets/js/admin-settings.js', array(), ORIA_VERSION, true);
        wp_enqueue_style('oria-admin', ORIA_URL . 'assets/css/admin.css', array(), ORIA_VERSION);
    }

    public static function render_dashboard()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $customers = self::count_rows('customers');
        $requests = self::count_rows('requests');
        $verified = self::count_rows('customers', 'phone_verified = 1');

        echo '<div class="wrap" dir="rtl"><h1>داشبورد Office Renovation AI</h1><p>نمای کلی مشتریان و درخواست‌های بازسازی دفتر کار.</p><div class="oria-dashboard-cards">';
        self::dashboard_card('کل مشتریان', $customers, 'oria-customers');
        self::dashboard_card('کل درخواست‌ها', $requests, 'oria-requests');
        self::dashboard_card('موبایل تأییدشده', $verified, 'oria-customers');
        echo '</div><p class="description">در این نسخه زیرساخت تنظیمات، کد تأیید پیامکی و گزارش ارسال پترن آماده شده است. فرم ثبت درخواست و اتصال کامل چرخه فروش در مراحل بعدی تکمیل می‌شود.</p></div>';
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
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
    }

    public static function render_customers()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        global $wpdb;
        $table = ORIA_Database::table('customers');
        $rows = $wpdb->get_results("SELECT id, full_name, phone, phone_verified, company_name, created_at FROM {$table} ORDER BY id DESC LIMIT 50");

        echo '<div class="wrap" dir="rtl"><h1>مشتریان</h1><p>فهرست مشتریان ثبت‌شده و وضعیت تأیید شماره موبایل.</p>';
        echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>نام</th><th>موبایل</th><th>وضعیت موبایل</th><th>شرکت</th><th>تاریخ ثبت</th></tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="6">هنوز مشتری‌ای ثبت نشده است.</td></tr>';
        } else {
            foreach ($rows as $row) {
                echo '<tr><td>' . esc_html($row->id) . '</td><td>' . esc_html($row->full_name) . '</td><td dir="ltr">' . esc_html($row->phone) . '</td><td>' . (!empty($row->phone_verified) ? '<span class="oria-status-success">تأیید شده</span>' : 'تأیید نشده') . '</td><td>' . esc_html($row->company_name) . '</td><td>' . esc_html($row->created_at) . '</td></tr>';
            }
        }

        echo '</tbody></table></div>';
    }

    public static function render_requests()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        global $wpdb;
        $requests = ORIA_Database::table('requests');
        $customers = ORIA_Database::table('customers');
        $rows = $wpdb->get_results(
            "SELECT r.id, r.status, r.analysis_status, r.city, r.area_sqm, r.created_at, c.full_name, c.phone
             FROM {$requests} r
             LEFT JOIN {$customers} c ON c.id = r.customer_id
             ORDER BY r.id DESC LIMIT 50"
        );

        echo '<div class="wrap" dir="rtl"><h1>درخواست‌های بازسازی</h1><p>هر درخواست پروژه به یک مشتری متصل است؛ یک مشتری می‌تواند چند درخواست ثبت کند.</p>';
        echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>مشتری</th><th>موبایل</th><th>شهر</th><th>متراژ</th><th>وضعیت درخواست</th><th>تحلیل</th><th>تاریخ ثبت</th></tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="8">هنوز درخواستی ثبت نشده است.</td></tr>';
        } else {
            foreach ($rows as $row) {
                echo '<tr><td>' . esc_html($row->id) . '</td><td>' . esc_html($row->full_name ? $row->full_name : '—') . '</td><td dir="ltr">' . esc_html($row->phone ? $row->phone : '—') . '</td><td>' . esc_html($row->city ? $row->city : '—') . '</td><td>' . esc_html($row->area_sqm ? $row->area_sqm : '—') . '</td><td>' . esc_html($row->status) . '</td><td>' . esc_html($row->analysis_status) . '</td><td>' . esc_html($row->created_at) . '</td></tr>';
            }
        }

        echo '</tbody></table></div>';
    }

    public static function render_sms_logs()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        global $wpdb;
        $table = ORIA_Database::table('sms_logs');
        $rows = $wpdb->get_results("SELECT id, request_id, recipient_masked, purpose, body_id, provider_message_id, status, error_code, created_at FROM {$table} ORDER BY id DESC LIMIT 100");

        echo '<div class="wrap" dir="rtl"><h1>گزارش پیامک‌های پترنی</h1>';
        echo '<p>برای حفظ حریم خصوصی، متن پیام و کد تأیید ذخیره نمی‌شوند و شماره مقصد به‌صورت ماسک‌شده نمایش داده می‌شود.</p>';
        echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>درخواست</th><th>گیرنده</th><th>کاربرد</th><th>شناسه پترن</th><th>شناسه ارسال</th><th>وضعیت</th><th>کد خطا</th><th>تاریخ</th></tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="9">هنوز گزارشی از ارسال پیامک ثبت نشده است.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $status_label = ($row->status === 'sent') ? 'پذیرفته‌شده توسط سرویس' : 'ناموفق';
                echo '<tr>';
                echo '<td>' . esc_html($row->id) . '</td>';
                echo '<td>' . esc_html($row->request_id ? $row->request_id : '—') . '</td>';
                echo '<td dir="ltr">' . esc_html($row->recipient_masked) . '</td>';
                echo '<td>' . esc_html($row->purpose) . '</td>';
                echo '<td>' . esc_html($row->body_id) . '</td>';
                echo '<td>' . esc_html($row->provider_message_id ? $row->provider_message_id : '—') . '</td>';
                echo '<td>' . esc_html($status_label) . '</td>';
                echo '<td>' . esc_html($row->error_code ? $row->error_code : '—') . '</td>';
                echo '<td>' . esc_html($row->created_at) . '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table></div>';
    }

}
