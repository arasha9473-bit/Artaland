<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Minimal REST adapter for MelliPayamak approved pattern messages.
 * Ordinary SMS, bulk SMS, voice and marketing endpoints are intentionally absent.
 */
final class ORIA_Melipayamak
{
    const ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber';

    public static function send_pattern($to, array $values, $body_id, $purpose, $request_id = 0)
    {
        $settings = ORIA_Settings::all();
        $phone = ORIA_OTP_Service::normalize_phone($to);
        $body_id = absint($body_id);

        if (empty($settings['sms_enabled'])) {
            return new WP_Error('oria_sms_disabled', 'ارسال پیامک در تنظیمات غیرفعال است.', array('status' => 503));
        }

        $username = ORIA_Settings::secret('sms_username');
        $password = ORIA_Settings::secret('sms_password');

        if ($username === '' || $password === '') {
            return new WP_Error('oria_sms_credentials_missing', 'اطلاعات اتصال ملی پیامک کامل نیست.', array('status' => 503));
        }

        if (!$phone || !$body_id || empty($values)) {
            return new WP_Error('oria_sms_invalid_pattern_data', 'شماره مقصد، کد پترن یا مقادیر الگو معتبر نیستند.', array('status' => 400));
        }

        $separator = isset($settings['sms_pattern_separator']) ? (string) $settings['sms_pattern_separator'] : ';';
        if (!in_array($separator, array(';', '|', ',', '،'), true)) { $separator = ';'; }

        $clean_values = array();
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                return new WP_Error('oria_sms_invalid_pattern_value', 'یکی از مقادیر پترن معتبر نیست.', array('status' => 400));
            }
            $clean_values[] = trim(sanitize_text_field((string) $value));
        }

        $pattern_text = implode($separator, $clean_values);
        $response = wp_remote_post(self::ENDPOINT, array(
            'timeout' => 20,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array(
                'Accept' => 'application/json',
                'Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8',
            ),
            'body' => array(
                'username' => $username,
                'password' => $password,
                'text' => $pattern_text,
                'to' => $phone,
                'bodyId' => $body_id,
            ),
        ));

        if (is_wp_error($response)) {
            self::log_result($phone, $purpose, $body_id, '', 'failed', 'transport_error', array(), $request_id);
            return new WP_Error('oria_sms_transport_error', 'ارتباط با سرویس ملی پیامک برقرار نشد.', array('status' => 502));
        }

        $http_code = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($http_code < 200 || $http_code >= 300 || !is_array($decoded)) {
            self::log_result($phone, $purpose, $body_id, '', 'failed', 'invalid_provider_response', array('http_status' => $http_code), $request_id);
            return new WP_Error('oria_sms_provider_response', 'پاسخ سرویس پیامک قابل تأیید نیست.', array('status' => 502));
        }

        // MelliPayamak documents Value as either a record ID or an error number.
        // Require RetStatus=1 as well as a positive numeric record ID to avoid
        // treating a positive provider error code as a successful submission.
        $value = isset($decoded['Value']) ? $decoded['Value'] : (isset($decoded['value']) ? $decoded['value'] : null);
        $message_id = (is_scalar($value) && preg_match('/^\\d+$/', (string) $value) && (float) $value > 0)
            ? sanitize_text_field((string) $value)
            : '';
        $ret_status = isset($decoded['RetStatus']) ? (int) $decoded['RetStatus'] : 0;
        $success = ($ret_status === 1 && $message_id !== '');
        $provider_message = isset($decoded['StrRetStatus']) ? sanitize_text_field((string) $decoded['StrRetStatus']) : '';
        $error_code = $success ? '' : (is_scalar($value) ? sanitize_text_field((string) $value) : 'provider_rejected');
        $meta = array(
            'http_status' => $http_code,
            'ret_status' => $ret_status,
            'provider_message' => substr($provider_message, 0, 180),
        );

        self::log_result($phone, $purpose, $body_id, $message_id, $success ? 'sent' : 'failed', $error_code, $meta, $request_id);

        if (!$success) {
            return new WP_Error('oria_sms_rejected', 'ملی پیامک درخواست ارسال پترن را نپذیرفت. کد پاسخ: ' . ($error_code !== '' ? $error_code : 'نامشخص'), array('status' => 502));
        }

        return array('success' => true, 'message_id' => $message_id, 'body_id' => $body_id, 'recipient' => self::mask_phone($phone));
    }

    private static function log_result($phone, $purpose, $body_id, $message_id, $status, $error_code, array $meta, $request_id)
    {
        global $wpdb;
        $table = ORIA_Database::table('sms_logs');
        if (!$table) { return; }

        $wpdb->insert($table, array(
            'request_id' => absint($request_id) ?: null,
            'recipient_masked' => self::mask_phone($phone),
            'purpose' => sanitize_key($purpose),
            'provider' => 'melipayamak',
            'body_id' => absint($body_id),
            'provider_message_id' => sanitize_text_field((string) $message_id),
            'status' => sanitize_key($status),
            'error_code' => sanitize_text_field((string) $error_code),
            'response_meta' => wp_json_encode($meta),
            'created_at' => ORIA_Database::now(),
        ));
    }

    public static function mask_phone($phone)
    {
        $phone = (string) $phone;
        if (strlen($phone) < 7) { return '***'; }
        return substr($phone, 0, 4) . '****' . substr($phone, -3);
    }
}
