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

        if (is_admin()) {
            ORIA_Admin::init();
        }

        add_action('oria_daily_cleanup', array(__CLASS__, 'run_cleanup'));
        add_filter('plugin_action_links_' . plugin_basename(ORIA_FILE), array(__CLASS__, 'plugin_action_links'));
    }

    public static function run_cleanup()
    {
        /**
         * Cleanup implementation will be added with the private media and OTP
         * lifecycle in a later milestone. Keeping the scheduled hook registered
         * here allows the retention policy to be completed without schema changes.
         */
        do_action('oria_before_daily_cleanup');
    }

    public static function plugin_action_links($links)
    {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=oria-settings')) . '">تنظیمات</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}
