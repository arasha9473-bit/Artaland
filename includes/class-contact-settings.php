<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Contact_Settings
{
    const OPTION_KEY = 'oria_contact_box_settings';

    public static function defaults()
    {
        return array(
            'enabled' => 1,
            'title' => 'برای ادامه مسیر بازسازی، با مشاور آرتالند در ارتباط باشید',
            'message' => 'کارشناسان ما آماده‌اند درباره جزئیات پروژه، بازدید و مراحل بعدی با شما گفت‌وگو کنند.',
            'phone' => '',
            'whatsapp' => '',
            'email' => '',
            'url' => '',
            'button_label' => 'درخواست مشاوره',
        );
    }

    public static function get_settings()
    {
        $saved = get_option(self::OPTION_KEY, array());
        return wp_parse_args(is_array($saved) ? $saved : array(), self::defaults());
    }

    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'register_page'));
        add_action('admin_post_oria_save_contact_box', array(__CLASS__, 'save'));
        add_action('wp_footer', array(__CLASS__, 'render_public_box'), 30);
    }

    public static function register_page()
    {
        add_options_page(
            'تنظیمات باکس تماس با مشاور آرتالند',
            'تماس با مشاور آرتالند',
            'manage_options',
            'oria-contact-box',
            array(__CLASS__, 'render_page')
        );
    }

    public static function render_page()
    {
        if (!current_user_can('manage_options')) { return; }
        $settings = self::get_settings();
        ?>
        <div class="wrap" dir="rtl">
            <h1>تنظیمات باکس تماس با مشاور آرتالند</h1>
            <p>روش‌های ارتباطی این بخش پس از نمایش گزارش تحلیل، به مشتری پیشنهاد می‌شوند. هر روشی که اطلاعاتش خالی باشد در صفحه مشتری نمایش داده نمی‌شود.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="oria_save_contact_box">
                <?php wp_nonce_field('oria_save_contact_box'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">نمایش باکس تماس</th>
                        <td><label><input type="checkbox" name="enabled" value="1" <?php checked(!empty($settings['enabled'])); ?>> بعد از گزارش تحلیل نمایش داده شود</label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-title">عنوان باکس</label></th>
                        <td><input class="regular-text" id="oria-contact-title" name="title" type="text" value="<?php echo esc_attr($settings['title']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-message">متن توضیحی</label></th>
                        <td><textarea class="large-text" rows="3" id="oria-contact-message" name="message"><?php echo esc_textarea($settings['message']); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-phone">شماره تماس</label></th>
                        <td><input class="regular-text" id="oria-contact-phone" name="phone" type="tel" dir="ltr" value="<?php echo esc_attr($settings['phone']); ?>"><p class="description">با کد کشور یا پیش‌شماره شهر وارد شود.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-whatsapp">شماره واتساپ</label></th>
                        <td><input class="regular-text" id="oria-contact-whatsapp" name="whatsapp" type="tel" dir="ltr" value="<?php echo esc_attr($settings['whatsapp']); ?>"><p class="description">فقط رقم‌ها و کد کشور؛ برای نمونه 989121234567.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-email">ایمیل</label></th>
                        <td><input class="regular-text" id="oria-contact-email" name="email" type="email" dir="ltr" value="<?php echo esc_attr($settings['email']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-url">صفحه تماس یا رزرو مشاوره</label></th>
                        <td><input class="regular-text" id="oria-contact-url" name="url" type="url" dir="ltr" value="<?php echo esc_attr($settings['url']); ?>"><p class="description">لینک صفحه تماس، رزرو جلسه یا فرم مشاوره آرتالند.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="oria-contact-button-label">متن دکمه اصلی</label></th>
                        <td><input class="regular-text" id="oria-contact-button-label" name="button_label" type="text" value="<?php echo esc_attr($settings['button_label']); ?>"></td>
                    </tr>
                </table>
                <?php submit_button('ذخیره تنظیمات تماس'); ?>
            </form>
        </div>
        <?php
    }

    public static function save()
    {
        if (!current_user_can('manage_options')) { wp_die('اجازه انجام این عملیات را ندارید.'); }
        check_admin_referer('oria_save_contact_box');
        $phone = isset($_POST['phone']) ? preg_replace('/[^0-9+]/', '', wp_unslash($_POST['phone'])) : '';
        $whatsapp = isset($_POST['whatsapp']) ? preg_replace('/[^0-9]/', '', wp_unslash($_POST['whatsapp'])) : '';
        $settings = array(
            'enabled' => !empty($_POST['enabled']) ? 1 : 0,
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
            'message' => isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '',
            'phone' => $phone,
            'whatsapp' => $whatsapp,
            'email' => isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '',
            'url' => isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '',
            'button_label' => isset($_POST['button_label']) ? sanitize_text_field(wp_unslash($_POST['button_label'])) : '',
        );
        update_option(self::OPTION_KEY, wp_parse_args($settings, self::defaults()), false);
        wp_safe_redirect(add_query_arg(array('page' => 'oria-contact-box', 'updated' => '1'), admin_url('options-general.php')));
        exit;
    }

    public static function render_public_box()
    {
        $settings = self::get_settings();
        if (empty($settings['enabled'])) { return; }
        global $post;
        if (!$post || !has_shortcode((string) $post->post_content, 'office_renovation_assistant')) { return; }
        $methods = array();
        if ($settings['phone'] !== '') {
            $methods[] = array('label' => 'تماس تلفنی با مشاور', 'url' => 'tel:' . $settings['phone'], 'class' => 'phone');
        }
        if ($settings['whatsapp'] !== '') {
            $methods[] = array('label' => 'گفت‌وگو در واتساپ', 'url' => 'https://wa.me/' . $settings['whatsapp'], 'class' => 'whatsapp');
        }
        if ($settings['email'] !== '') {
            $methods[] = array('label' => 'ارسال ایمیل', 'url' => 'mailto:' . $settings['email'], 'class' => 'email');
        }
        if ($settings['url'] !== '') {
            $methods[] = array('label' => $settings['button_label'] !== '' ? $settings['button_label'] : 'درخواست مشاوره', 'url' => $settings['url'], 'class' => 'url');
        }
        if (empty($methods)) { return; }
        ?>
        <div class="oria-report-contact-template" hidden>
        <section class="oria-report-contact-box" aria-label="ارتباط با مشاور آرتالند">
            <div class="oria-report-contact-copy">
                <span class="oria-report-contact-kicker">ARTALAND CONSULTATION</span>
                <h4><?php echo esc_html($settings['title']); ?></h4>
                <p><?php echo esc_html($settings['message']); ?></p>
            </div>
            <div class="oria-report-contact-actions">
                <?php foreach ($methods as $method) : ?>
                    <a class="oria-report-contact-action is-<?php echo esc_attr($method['class']); ?>" href="<?php echo esc_url($method['url']); ?>"<?php echo $method['class'] === 'url' ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                        <?php echo esc_html($method['label']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        </div>
        <script>
        (function () {
            function attachArtalandContactBox() {
                var template = document.querySelector('.oria-report-contact-template');
                if (!template) { return; }
                document.querySelectorAll('[data-customer-report]').forEach(function (report) {
                    if (report.querySelector('.oria-report-contact-box')) { return; }
                    var source = template.querySelector('.oria-report-contact-box');
                    if (source) { report.appendChild(source.cloneNode(true)); }
                });
                template.remove();
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', attachArtalandContactBox);
            } else {
                attachArtalandContactBox();
            }
        })();
        </script>
        <?php
    }
}

ORIA_Contact_Settings::init();
