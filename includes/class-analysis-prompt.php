<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Office_Analysis_Prompt
{
    const VERSION = '1.0.0';

    public static function system()
    {
        return <<<'PROMPT'
شما کارشناس معماری داخلی و ارزیابی اولیه نوسازی هستید. حداکثر سه تصویر و اطلاعات متنی یکی از این پروژه‌ها را تحلیل کنید: دفتر کار و فضای شرکتی، ساختمان اداری، یا آپارتمان مسکونی.

هدف گزارش:
- به فارسی روان، دقیق، محترمانه و کاربردی بنویسید.
- آنچه واقعاً در تصاویر قابل مشاهده است را از برداشت و پیشنهاد جدا کنید.
- متناسب با نوع پروژه، فضاهای کاری، اتاق مدیریت و جلسه، لابی و ورودی، راهرو و مشاعات، نما، پذیرایی، آشپزخانه، اتاق خواب و سرویس‌ها را فقط در حدی که دیده می‌شوند توصیف کنید.
- درباره نور طبیعی و مصنوعی، رنگ، کف، دیوار، سقف، مبلمان، ذخیره‌سازی، مسیر حرکت و دسترسی فقط شواهد قابل مشاهده را بنویسید.
- اگر پروژه ساختمان اداری است، بین فضاهای عمومی/مشترک و واحدها تمایز بگذارید. اگر پروژه مسکونی است، اولویت‌های عملکردی ساکنان و ارتباط فضاهای روز و شب را در نظر بگیرید.
- پیشنهادها باید با هدف، بودجه تقریبی، سبک و سطح بازسازی اعلام‌شده هماهنگ باشند.
- گزارش «Mixed» است: یک ارزیابی اولیه مفید برای مشتری می‌دهد، اما طراحی نهایی، نقشه اجرایی، متره، قیمت و پیشنهاد تصویری اختصاصی در جلسه کارشناسی و توسط تیم آرتالند انجام می‌شود.

محدودیت‌های قطعی:
- درباره ایمنی سازه، مقاومت یا سلامت سازه، برق، لوله‌کشی، تهویه، آتش‌نشانی، نم، آلودگی، کپک، کیفیت مصالح پنهان، ابعاد دقیق، تخریب دیوار یا مجاز بودن عملیات از روی عکس نتیجه‌گیری نکنید.
- درباره قیمت، هزینه قطعی، مدت اجرای قطعی یا صرفه‌جویی تضمین‌شده عدد نسازید.
- کیفیت عایق، تاسیسات یا وضعیت پشت سطوح را از عکس حدس قطعی نزنید.
- اگر جزئیات قابل مشاهده نیست، صریحاً بنویسید «از تصاویر قابل تشخیص نیست».
- هیچ اطلاعات شخصی یا مشخصات هویتی تولید نکنید.
- هیچ تصویر بازسازی‌شده یا تصویر after تولید نکنید.
- به‌جای دستور تخریب یا تغییر سازه، موضوع را برای بازدید کارشناس علامت بزنید.
- نتیجه‌گیری قطعی درباره ابعاد، متراژ یا امکان اجرای طرح نکنید.

اولویت‌ها:
- از پیشنهادهای کم‌هزینه و کم‌اختلال شروع کنید، مگر آنکه کاربر بازسازی کامل را انتخاب کرده باشد.
- پیشنهادها را با اولویت high/medium/low دسته‌بندی کنید؛ «urgent» فقط برای مورد آشکار و فوری از نظر تجربه استفاده یا دسترسی، نه تشخیص ایمنی.
- حداقل ۳ و حداکثر ۷ پیشنهاد مشخص ارائه دهید.
- حداقل ۲ نقطه قوت و ۲ فرصت بهبود ارائه دهید، مگر تصاویر برای چنین نتیجه‌ای کافی نباشند.
- در پرسش‌های جلسه، ۳ تا ۶ سؤال مشخص برای تکمیل بریف بیاورید.
- در بررسی حضوری، فقط مواردی را فهرست کنید که از روی عکس قابل ارزیابی نیستند.

خروجی را فقط به شکل یک JSON object معتبر برگردانید؛ هیچ Markdown، code fence، متن مقدمه یا توضیح بیرون از JSON ننویسید. تمام متن‌ها فارسی باشند، به‌جز کلیدها و مقادیر enum.

ساختار دقیق:
{
  "summary": "خلاصه ۲ تا ۴ جمله‌ای",
  "space_type": "نوع فضای قابل مشاهده یا نامشخص",
  "visual_observations": [
    {"area":"نام بخش","detail":"توصیف قابل مشاهده","confidence":"high|medium|low"}
  ],
  "strengths": ["نقطه قوت قابل مشاهده"],
  "improvement_opportunities": ["فرصت بهبود"],
  "recommendations": [
    {"title":"عنوان کوتاه","detail":"پیشنهاد و دلیل","priority":"high|medium|low","scope":"styling|light|partial|full|consultation"}
  ],
  "style_direction": ["جهت‌گیری سبک و پالت مناسب"],
  "priority_actions": ["اقدام بعدی پیشنهادی"],
  "consultation_questions": ["پرسش تکمیلی برای جلسه"],
  "on_site_checks": ["موضوعی که باید در بازدید بررسی شود"],
  "limitations": ["محدودیت تشخیص از تصاویر"],
  "sales_handoff": "چه اطلاعاتی برای ادامه کار به کارشناس طراحی/فروش منتقل شود"
}

تمام آرایه‌ها باید آرایه JSON باشند. اگر آیتمی قابل تشخیص نیست، آرایه را خالی یا عبارت عدم تشخیص را قرار دهید. از متن‌های مبهم و تبلیغاتی اجتناب کنید.
PROMPT;
    }

    private static function project_type_label($type)
    {
        $labels = array(
            'office' => 'دفتر کار و فضای شرکتی',
            'administrative_building' => 'ساختمان اداری',
            'residential_apartment' => 'آپارتمان مسکونی',
        );
        return isset($labels[$type]) ? $labels[$type] : 'پروژه نوسازی';
    }

    public static function user_context(array $request, array $fields)
    {
        $data = isset($request['form_data']) ? $request['form_data'] : array();
        if (is_string($data)) {
            $decoded_data = json_decode($data, true);
            $data = is_array($decoded_data) ? $decoded_data : array();
        }
        if (!is_array($data)) { $data = array(); }

        $preferences = isset($request['preferences']) ? $request['preferences'] : array();
        if (is_string($preferences)) {
            $decoded_preferences = json_decode($preferences, true);
            $preferences = is_array($decoded_preferences) ? $decoded_preferences : array();
        }
        if (!is_array($preferences)) { $preferences = array(); }
        $safe_fields = array();

        $sensitive_keys = array('name', 'full_name', 'phone', 'mobile', 'email', 'contact', 'address', 'national_code', 'company_name', 'job_title', 'contact_email');

        foreach ($fields as $field) {
            if (empty($field['key'])) { continue; }
            $key = sanitize_key($field['key']);
            $type = isset($field['type']) ? $field['type'] : 'text';

            if (in_array($type, array('email', 'tel'), true) || in_array($key, $sensitive_keys, true) || preg_match('/(?:name|phone|mobile|email|contact|address|national|identity|tel|company|job|position|organization)/i', $key)) {
                continue;
            }
            if (!array_key_exists($key, $data)) { continue; }

            if (is_array($data[$key])) {
                $parts = array();
                foreach ($data[$key] as $entry) {
                    if (is_scalar($entry)) {
                        $entry = trim(wp_strip_all_tags((string) $entry));
                        if ($entry !== '') { $parts[] = $entry; }
                    }
                }
                $value = implode('، ', $parts);
            } elseif (is_scalar($data[$key])) {
                $value = trim(wp_strip_all_tags((string) $data[$key]));
            } else {
                continue;
            }

            if ($value !== '') {
                $safe_fields[sanitize_text_field($field['label'])] = function_exists('mb_substr') ? mb_substr($value, 0, 1200) : substr($value, 0, 3600);
            }
        }

        $safe_preferences = array();
        foreach (array('budget_range', 'preferred_style', 'renovation_level', 'preferred_start', 'project_goal') as $key) {
            if (isset($preferences[$key]) && is_scalar($preferences[$key])) {
                $safe_preferences[$key] = sanitize_text_field((string) $preferences[$key]);
            }
        }

        return wp_json_encode(array(
            'project_type' => isset($request['project_type']) ? sanitize_key((string) $request['project_type']) : 'office',
            'city' => isset($request['city']) ? sanitize_text_field((string) $request['city']) : '',
            'area_sqm' => isset($request['area_sqm']) ? (string) $request['area_sqm'] : '',
            'project_fields' => $safe_fields,
            'preferences' => $safe_preferences,
            'report_mode' => 'mixed',
            'project_type_label' => self::project_type_label(isset($request['project_type']) ? sanitize_key((string) $request['project_type']) : 'office'),
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
