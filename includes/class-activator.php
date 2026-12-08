<?php
if (!defined('ABSPATH')) {
    exit;
}

final class ORIA_Activator
{
    public static function activate()
    {
        self::create_tables();

        add_option('oria_db_version', ORIA_DB_VERSION, '', false);
        add_option('oria_settings', ORIA_Settings::default_settings(), '', false);
        add_option('oria_form_fields', ORIA_Settings::default_fields(), '', false);

        if (!wp_next_scheduled('oria_daily_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'oria_daily_cleanup');
        }
    }

    public static function maybe_upgrade()
    {
        if (get_option('oria_db_version') !== ORIA_DB_VERSION) {
            self::create_tables();
            update_option('oria_db_version', ORIA_DB_VERSION, false);
        }

        // Migrate retired model IDs, legacy SMS pattern delimiters, and runtime settings safely.
        $settings = get_option('oria_settings', array());
        if (!is_array($settings)) { $settings = array(); }
        if (empty($settings['gemini_model']) || in_array($settings['gemini_model'], array('gemini-2.5-flash', 'gemini-2.5-flash-lite'), true)) {
            $settings['gemini_model'] = 'gemini-3.5-flash-lite';
        }
        if (!array_key_exists('sms_pattern_separator', $settings) || $settings['sms_pattern_separator'] === '|') {
            $settings['sms_pattern_separator'] = ';';
            foreach (array('sms_customer_request_values', 'sms_admin_new_request_values') as $template_key) {
                if (isset($settings[$template_key]) && is_string($settings[$template_key])) {
                    $settings[$template_key] = str_replace('|', ';', $settings[$template_key]);
                }
            }
        }
        if (!array_key_exists('ai_auto_analyze', $settings)) { $settings['ai_auto_analyze'] = 1; }
        if (!array_key_exists('ai_retry_limit', $settings)) { $settings['ai_retry_limit'] = 1; }
        if (!array_key_exists('ai_timeout_seconds', $settings)) { $settings['ai_timeout_seconds'] = 90; }
        update_option('oria_settings', $settings, false);
    }

    public static function deactivate()
    {
        wp_clear_scheduled_hook('oria_daily_cleanup');
    }

    private static function create_tables()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $customers = ORIA_Database::table('customers');
        $requests = ORIA_Database::table('requests');
        $otp = ORIA_Database::table('otp');
        $media = ORIA_Database::table('media');
        $analyses = ORIA_Database::table('analyses');
        $events = ORIA_Database::table('events');
        $sms_logs = ORIA_Database::table('sms_logs');

        $sql = array();

        $sql[] = "CREATE TABLE {$customers} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            full_name VARCHAR(150) NOT NULL,
            phone VARCHAR(30) NOT NULL,
            phone_verified TINYINT(1) NOT NULL DEFAULT 0,
            email VARCHAR(190) DEFAULT NULL,
            company_name VARCHAR(150) DEFAULT NULL,
            job_title VARCHAR(100) DEFAULT NULL,
            source VARCHAR(50) NOT NULL DEFAULT 'website',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY phone (phone),
            KEY phone_verified (phone_verified),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE {$requests} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            public_token CHAR(64) NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'draft',
            project_type VARCHAR(40) NOT NULL DEFAULT 'office',
            city VARCHAR(100) DEFAULT NULL,
            area_sqm DECIMAL(10,2) DEFAULT NULL,
            form_data LONGTEXT DEFAULT NULL,
            preferences LONGTEXT DEFAULT NULL,
            privacy_consent TINYINT(1) NOT NULL DEFAULT 0,
            ai_processing_consent TINYINT(1) NOT NULL DEFAULT 0,
            analysis_status VARCHAR(30) NOT NULL DEFAULT 'not_started',
            assigned_user_id BIGINT UNSIGNED DEFAULT NULL,
            sales_notes LONGTEXT DEFAULT NULL,
            lead_score SMALLINT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY public_token (public_token),
            KEY customer_id (customer_id),
            KEY status (status),
            KEY analysis_status (analysis_status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE {$otp} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            phone VARCHAR(30) NOT NULL,
            code_hash CHAR(64) NOT NULL,
            challenge_hash CHAR(64) NOT NULL DEFAULT '',
            verification_hash CHAR(64) DEFAULT NULL,
            purpose VARCHAR(30) NOT NULL DEFAULT 'request_verification',
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            provider_message_id VARCHAR(120) DEFAULT NULL,
            expires_at DATETIME NOT NULL,
            verified_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY phone_purpose (phone, purpose),
            KEY status (status),
            KEY expires_at (expires_at)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE {$media} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            storage_key VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) DEFAULT NULL,
            mime_type VARCHAR(80) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL,
            image_width INT DEFAULT NULL,
            image_height INT DEFAULT NULL,
            sha256_hash CHAR(64) NOT NULL,
            space_label VARCHAR(80) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY request_id (request_id),
            KEY sha256_hash (sha256_hash)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE {$analyses} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            provider VARCHAR(40) NOT NULL,
            model VARCHAR(120) NOT NULL,
            prompt_version VARCHAR(30) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'queued',
            report_json LONGTEXT DEFAULT NULL,
            error_code VARCHAR(80) DEFAULT NULL,
            latency_ms INT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            completed_at DATETIME DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY request_id (request_id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE {$events} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED DEFAULT NULL,
            actor_user_id BIGINT UNSIGNED DEFAULT NULL,
            event_type VARCHAR(60) NOT NULL,
            event_data LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY request_id (request_id),
            KEY customer_id (customer_id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql[] = "CREATE TABLE {$sms_logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id BIGINT UNSIGNED DEFAULT NULL,
            recipient_masked VARCHAR(30) NOT NULL,
            purpose VARCHAR(50) NOT NULL,
            provider VARCHAR(40) NOT NULL DEFAULT 'melipayamak',
            body_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            provider_message_id VARCHAR(120) DEFAULT NULL,
            status VARCHAR(20) NOT NULL,
            error_code VARCHAR(80) DEFAULT NULL,
            response_meta LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY request_id (request_id),
            KEY purpose (purpose),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        foreach ($sql as $statement) {
            dbDelta($statement);
        }
    }
}
