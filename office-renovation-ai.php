<?php
/**
 * Plugin Name: Office Renovation AI
 * Description: دستیار هوشمند دریافت و ارزیابی درخواست‌های نوسازی دفتر کار، ساختمان اداری و آپارتمان مسکونی.
 * Version: 0.9.8
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Artaland
 * Text Domain: office-renovation-ai
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ORIA_VERSION', '0.9.8');
define('ORIA_FILE', __FILE__);
define('ORIA_PATH', plugin_dir_path(__FILE__));
define('ORIA_URL', plugin_dir_url(__FILE__));
define('ORIA_DB_VERSION', '1.3.0');

require_once ORIA_PATH . 'includes/class-database.php';
require_once ORIA_PATH . 'includes/class-settings.php';
require_once ORIA_PATH . 'includes/class-contact-settings.php';
require_once ORIA_PATH . 'includes/class-activator.php';
require_once ORIA_PATH . 'includes/class-admin.php';
require_once ORIA_PATH . 'includes/class-sms-provider.php';
require_once ORIA_PATH . 'includes/class-otp-service.php';
require_once ORIA_PATH . 'includes/class-notifications.php';
require_once ORIA_PATH . 'includes/class-media-storage.php';
require_once ORIA_PATH . 'includes/class-lead-scoring.php';
require_once ORIA_PATH . 'includes/class-analysis-prompt.php';
require_once ORIA_PATH . 'includes/class-analysis-engine.php';
require_once ORIA_PATH . 'includes/class-request-service.php';
require_once ORIA_PATH . 'includes/class-rest-api.php';
require_once ORIA_PATH . 'includes/class-frontend.php';
require_once ORIA_PATH . 'includes/class-plugin.php';

register_activation_hook(__FILE__, array('ORIA_Activator', 'activate'));
register_deactivation_hook(__FILE__, array('ORIA_Activator', 'deactivate'));

add_action('plugins_loaded', array('ORIA_Plugin', 'init'));
