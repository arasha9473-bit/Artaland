<?php
if (!defined('ABSPATH')) {
    exit;
}

final class ORIA_Database
{
    public static function table($name)
    {
        global $wpdb;

        $allowed = array('customers', 'requests', 'otp', 'media', 'analyses', 'events', 'sms_logs');
        if (!in_array($name, $allowed, true)) {
            return '';
        }

        return $wpdb->prefix . 'oria_' . $name;
    }

    public static function now()
    {
        return current_time('mysql', true);
    }
}
