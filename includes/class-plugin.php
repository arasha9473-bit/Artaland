<?php
if (!defined('ABSPATH')) {
    exit;
}

final class ORIA_Plugin
{
    public static function init()
    {
        ORIA_Activator::maybe_upgrade();
        ORIA_Settings::init();
        ORIA_REST_API::init();
        ORIA_Analysis_Engine::init();
        ORIA_Frontend::init();

        if (is_admin()) {
            ORIA_Admin::init();
        }

        add_action('oria_daily_cleanup', array(__CLASS__, 'run_cleanup'));
        add_filter('plugin_action_links_' . plugin_basename(ORIA_FILE), array(__CLASS__, 'plugin_action_links'));
    }

    public static function run_cleanup()
    {
        do_action('oria_before_daily_cleanup');

        $image_days = max(1, min(365, absint(ORIA_Settings::get('image_retention_days', 90))));
        ORIA_Media_Storage::cleanup_older_than($image_days);

        global $wpdb;
        $otp_table = ORIA_Database::table('otp');
        $otp_cutoff = gmdate('Y-m-d H:i:s', time() - (7 * DAY_IN_SECONDS));
        $wpdb->query($wpdb->prepare("DELETE FROM {$otp_table} WHERE created_at < %s", $otp_cutoff));

        $sms_table = ORIA_Database::table('sms_logs');
        $sms_cutoff = gmdate('Y-m-d H:i:s', time() - (365 * DAY_IN_SECONDS));
        $wpdb->query($wpdb->prepare("DELETE FROM {$sms_table} WHERE created_at < %s", $sms_cutoff));
    }

    public static function plugin_action_links($links)
    {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=oria-settings')) . '">تنظیمات</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}
