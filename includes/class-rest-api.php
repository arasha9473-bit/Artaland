<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_REST_API
{
    public static function init()
    {
        add_action('rest_api_init', array('ORIA_OTP_Service', 'register_routes'));
        add_action('rest_api_init', array('ORIA_Request_Service', 'register_routes'));
    }
}
