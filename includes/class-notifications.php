<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Notifications
{
    public static function customer_request_received(array $customer, array $request)
    {
        if (!ORIA_Settings::get('sms_customer_request_enabled', 0)) { return false; }
        $body_id = absint(ORIA_Settings::get('sms_customer_request_body_id', 0));
        if (!$body_id) { return false; }

        $context = self::context($customer, $request);
        $values = self::template_values(ORIA_Settings::get('sms_customer_request_values', '{{name}}|{{request_id}}'), $context);
        if (is_wp_error($values)) { return $values; }

        return ORIA_Melipayamak::send_pattern($customer['phone'], $values, $body_id, 'customer_request_received', isset($request['id']) ? absint($request['id']) : 0);
    }

    public static function admin_new_request(array $customer, array $request)
    {
        if (!ORIA_Settings::get('sms_admin_new_request_enabled', 0)) { return false; }
        $body_id = absint(ORIA_Settings::get('sms_admin_new_request_body_id', 0));
        $recipients = self::admin_recipients();
        if (!$body_id || empty($recipients)) { return false; }

        $context = self::context($customer, $request);
        $values = self::template_values(ORIA_Settings::get('sms_admin_new_request_values', '{{name}}|{{phone}}|{{request_id}}'), $context);
        if (is_wp_error($values)) { return $values; }

        $results = array();
        foreach ($recipients as $recipient) {
            $results[] = ORIA_Melipayamak::send_pattern($recipient, $values, $body_id, 'admin_new_request', isset($request['id']) ? absint($request['id']) : 0);
        }
        return $results;
    }

    public static function context(array $customer, array $request)
    {
        $form_data = (!empty($request['form_data']) && is_array($request['form_data'])) ? $request['form_data'] : array();
        $city = isset($request['city']) ? $request['city'] : (isset($form_data['city']) ? $form_data['city'] : '');
        $area = isset($request['area_sqm']) ? $request['area_sqm'] : (isset($form_data['area_sqm']) ? $form_data['area_sqm'] : '');

        return array(
            'name' => isset($customer['full_name']) ? sanitize_text_field($customer['full_name']) : '',
            'phone' => isset($customer['phone']) ? ORIA_OTP_Service::normalize_phone($customer['phone']) : '',
            'request_id' => isset($request['id']) ? absint($request['id']) : '',
            'city' => sanitize_text_field((string) $city),
            'area_sqm' => sanitize_text_field((string) $area),
            'status' => isset($request['status']) ? sanitize_text_field($request['status']) : 'ثبت‌شده',
        );
    }

    public static function template_values($template, array $context)
    {
        $separator = (string) ORIA_Settings::get('sms_pattern_separator', '|');
        if (!in_array($separator, array('|', ';', ',', '،'), true)) { $separator = '|'; }

        $tokens = array_map('trim', explode($separator, (string) $template));
        if (empty($tokens)) { return new WP_Error('oria_empty_sms_template', 'قالب متغیرهای پترن خالی است.'); }

        $values = array();
        foreach ($tokens as $token) {
            if (!preg_match('/^\{\{([a-z_]+)\}\}$/', $token, $match) || !array_key_exists($match[1], $context)) {
                return new WP_Error('oria_invalid_sms_template', 'قالب متغیرهای پترن نامعتبر است: ' . sanitize_text_field($token));
            }
            $values[] = (string) $context[$match[1]];
        }
        return $values;
    }

    private static function admin_recipients()
    {
        $raw = (string) ORIA_Settings::get('sms_admin_phones', '');
        $parts = preg_split('/[\s,;،]+/u', $raw);
        $numbers = array();
        foreach ($parts as $part) {
            $phone = ORIA_OTP_Service::normalize_phone($part);
            if ($phone && !in_array($phone, $numbers, true)) { $numbers[] = $phone; }
        }
        return $numbers;
    }
}
