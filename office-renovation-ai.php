<?php
/**
 * Plugin Name: Office Renovation AI
 * Description: دستیار هوشمند دریافت و مدیریت درخواست‌های بازسازی فضاهای اداری.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Artaland
 * Text Domain: office-renovation-ai
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ORIA_VERSION', '0.1.0');
define('ORIA_FILE', __FILE__);
define('ORIA_PATH', plugin_dir_path(__FILE__));
define('ORIA_URL', plugin_dir_url(__FILE__));
define('ORIA_DB_VERSION', '1.0.0');

require_once ORIA_PATH . 'includes/class-database.php';
require_once ORIA_PATH . 'includes/class-settings.php';
require_once ORIA_PATH . 'includes/class-activator.php';
require_once ORIA_PATH . 'includes/class-admin.php';
require_once ORIA_PATH . 'includes/class-plugin.php';

register_activation_hook(__FILE__, array('ORIA_Activator', 'activate'));
register_deactivation_hook(__FILE__, array('ORIA_Activator', 'deactivate'));

add_action('plugins_loaded', array('ORIA_Plugin', 'init'));
