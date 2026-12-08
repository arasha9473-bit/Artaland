<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Lead_Scoring
{
    /**
     * Transparent internal prioritization only. Not a judgment about customers.
     */
    public static function calculate(array $form_data, array $preferences)
    {
        $score = 0;
        $area = isset($form_data['area_sqm']) && is_numeric($form_data['area_sqm']) ? (float) $form_data['area_sqm'] : 0;
        if ($area >= 300) { $score += 20; }
        elseif ($area >= 150) { $score += 16; }
        elseif ($area >= 80) { $score += 12; }
        elseif ($area > 0) { $score += 8; }

        $budget = isset($preferences['budget_range']) ? sanitize_key($preferences['budget_range']) : '';
        $budget_points = array('premium' => 20, 'high' => 16, 'medium' => 12, 'low' => 8);
        $score += isset($budget_points[$budget]) ? $budget_points[$budget] : 0;

        $level = isset($preferences['renovation_level']) ? sanitize_key($preferences['renovation_level']) : '';
        $level_points = array('full' => 20, 'partial' => 15, 'refresh' => 9);
        $score += isset($level_points[$level]) ? $level_points[$level] : 0;

        $start = isset($preferences['preferred_start']) ? sanitize_key($preferences['preferred_start']) : '';
        $start_points = array('urgent' => 20, 'within_3_months' => 16, 'within_6_months' => 10, 'later' => 4);
        $score += isset($start_points[$start]) ? $start_points[$start] : 0;

        $filled = 0;
        foreach ($form_data as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') { $filled++; }
        }
        $score += min(20, $filled * 4);
        return min(100, max(0, (int) $score));
    }

    public static function label($score)
    {
        $score = absint($score);
        if ($score >= 75) { return 'اولویت پیگیری بالا'; }
        if ($score >= 50) { return 'اولویت پیگیری متوسط'; }
        return 'پیگیری معمول';
    }
}
