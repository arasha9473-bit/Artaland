<?php
if (!defined('ABSPATH')) { exit; }

final class ORIA_Frontend
{
    public static function init()
    {
        add_shortcode('office_renovation_assistant', array(__CLASS__, 'render_shortcode'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'maybe_enqueue_assets'), 20);
    }

    public static function maybe_enqueue_assets()
    {
        if (!is_singular()) { return; }
        $post = get_queried_object();
        if ($post instanceof WP_Post && has_shortcode((string) $post->post_content, 'office_renovation_assistant')) {
            self::enqueue_assets();
        }
    }

    private static function photo_source($relative_path)
    {
        $relative_path = ltrim(str_replace('\\\\', '/', (string) $relative_path), '/');
        if (strpos($relative_path, 'assets/images/') !== 0) { return ''; }
        $file = ORIA_PATH . $relative_path;
        if (!is_file($file) || !is_readable($file)) { return ''; }
        $contents = file_get_contents($file);
        if (is_string($contents) && preg_match('/<image\\b[^>]*\\bhref=["\\']data:image\\/webp;base64,([A-Za-z0-9+\\/=]+)["\\']/i', $contents, $matches)) {
            return 'data:image/webp;base64,' . $matches[1];
        }
        return ORIA_URL . $relative_path . '?ver=' . rawurlencode(ORIA_VERSION);
    }

    private static function enqueue_assets()
    {
        wp_enqueue_style('oria-frontend', ORIA_URL . 'assets/css/frontend.css', array(), ORIA_VERSION);
        wp_enqueue_script('oria-frontend', ORIA_URL . 'assets/js/frontend.js', array(), ORIA_VERSION, true);
        wp_localize_script('oria-frontend', 'ORIA_FRONTEND', array(
            'restUrl' => esc_url_raw(rest_url('oria/v1/')),
            'maxImages' => 3,
            'maxFileBytes' => ORIA_Media_Storage::MAX_FILE_BYTES,
            'texts' => array(
                'loading' => 'در حال دریافت اطلاعات فرم...',
                'networkError' => 'ارتباط با سرور برقرار نشد. دوباره تلاش کنید.',
                'fileLimit' => 'حداکثر سه تصویر مجاز است.',
                'fileSize' => 'حجم هر تصویر باید حداکثر ۸ مگابایت باشد.',
            ),
        ));
    }

    public static function render_shortcode($atts = array())
    {
        if (!ORIA_Settings::get('form_enabled', 1)) {
            return '<div class="oria-notice" dir="rtl">ثبت درخواست بازسازی در حال حاضر غیرفعال است.</div>';
        }

        $settings = ORIA_Settings::all();
        $gold = sanitize_hex_color($settings['theme_gold']) ? $settings['theme_gold'] : '#C9A646';
        $black = sanitize_hex_color($settings['theme_black']) ? $settings['theme_black'] : '#111714';
        $green = sanitize_hex_color($settings['theme_green']) ? $settings['theme_green'] : '#087A55';
        $contact_box_enabled = !empty($settings['contact_box_enabled']);
        $contact_title = isset($settings['contact_title']) ? $settings['contact_title'] : 'برای ادامه مسیر بازسازی، با مشاور آرتالند در ارتباط باشید';
        $contact_description = isset($settings['contact_description']) ? $settings['contact_description'] : '';
        $contact_methods = ORIA_Settings::contact_methods();
        self::enqueue_assets();

        ob_start();
        ?>
        <div class="oria-app oria-app-v2" dir="rtl" style="<?php echo esc_attr('--oria-gold:' . $gold . ';--oria-black:' . $black . ';--oria-green:' . $green . ';'); ?>">
            <div class="oria-shell">
                <header class="oria-hero oria-hero-v2">
                    <div class="oria-brand-line">
                        <span class="oria-brand-mark" aria-hidden="true">A</span>
                        <span class="oria-brand-name">ARTALAND <i>ARCHITECTURE · RENOVATION · INTERIOR</i></span>
                    </div>
                    <div class="oria-hero-copy">
                        <span class="oria-eyebrow">ARTALAND PROJECT STUDIO</span>
                        <h2>فضایی برای <em>زندگی بهتر</em> طراحی کنیم.</h2>
                        <p>نوع ملک، نیازها و سلیقه خود را مرحله‌به‌مرحله مشخص کنید. در پایان، یک ارزیابی اولیه متناسب با پروژه‌تان دریافت می‌کنید.</p>
                    </div>
                    <div class="oria-hero-meta"><span>مشاوره و ارزیابی اولیه</span><span>·</span><span>دفتر کار، ساختمان اداری و آپارتمان</span></div>
                </header>

                <div class="oria-content oria-content-v2">
                    <div class="oria-wizard-top">
                        <div class="oria-progress" aria-label="مراحل ثبت درخواست">
                            <div class="oria-progress-step is-active" data-progress="1"><b>۱</b><span>اطلاعات تماس</span></div>
                            <div class="oria-progress-line"></div>
                            <div class="oria-progress-step" data-progress="2"><b>۲</b><span>مشخصات ملک</span></div>
                            <div class="oria-progress-line"></div>
                            <div class="oria-progress-step" data-progress="3"><b>۳</b><span>نیازها</span></div>
                            <div class="oria-progress-line"></div>
                            <div class="oria-progress-step" data-progress="4"><b>۴</b><span>جزئیات و سلیقه</span></div>
                            <div class="oria-progress-line"></div>
                            <div class="oria-progress-step" data-progress="5"><b>۵</b><span>تصاویر و ثبت</span></div>
                        </div>
                        <div class="oria-step-counter"><span data-step-counter>مرحله ۱ از ۵</span><span data-step-caption>اطلاعات تماس و تأیید موبایل</span></div>
                    </div>

                    <div class="oria-alert" data-oria-alert role="status" aria-live="polite" hidden></div>

                    <section class="oria-stage oria-project-step" data-stage="contact">
                        <div class="oria-step-heading">
                            <span class="oria-kicker">گام ۰۱ · شروع درخواست</span>
                            <h3>راه ارتباطی شما</h3>
                            <p>برای حفظ امنیت درخواست، شماره موبایل پیش از ارسال نهایی تأیید می‌شود.</p>
                        </div>
                        <div class="oria-form-section">
                            <div class="oria-field-grid">
                                <label class="oria-field"><span>نام و نام خانوادگی <i>*</i></span><input type="text" name="full_name" autocomplete="name" maxlength="150" placeholder="نام شما" required></label>
                                <label class="oria-field"><span>شماره موبایل <i>*</i></span><input type="tel" name="phone" inputmode="tel" autocomplete="tel" maxlength="16" placeholder="0912xxxxxxx" required></label>
                            </div>
                            <div class="oria-field-grid oria-dynamic-grid" data-fields="contact"><div class="oria-loading">در حال آماده‌سازی فیلدها...</div></div>
                        </div>
                        <div class="oria-otp-panel" data-otp-panel hidden>
                            <label class="oria-field"><span>کد تأیید پیامکی</span><input type="text" name="otp_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="کد ۶ رقمی"></label>
                            <p>کد ارسال‌شده را وارد کنید تا بتوانید مراحل بعدی را تکمیل کنید.</p>
                            <div class="oria-otp-controls">
                                <button type="button" class="oria-button oria-button-primary" data-verify-otp>تأیید شماره و ادامه</button>
                                <button type="button" class="oria-button oria-button-ghost" data-resend-otp hidden disabled>ارسال مجدد کد</button>
                            </div>
                            <small class="oria-resend-countdown" data-resend-countdown aria-live="polite"></small>
                        </div>
                        <div class="oria-step-actions"><button type="button" class="oria-button oria-button-primary" data-send-otp>ارسال کد تأیید <span>←</span></button></div>
                    </section>

                    <section class="oria-stage oria-project-step" data-stage="project" hidden>
                        <section class="oria-substep" data-substep="property">
                            <div class="oria-step-heading">
                                <span class="oria-kicker">گام ۰۲ · نوع پروژه</span>
                                <h3>روی چه فضایی می‌خواهید کار کنیم؟</h3>
                                <p>نوع ملک را انتخاب کنید تا پرسش‌های تخصصی همان پروژه نمایش داده شود.</p>
                            </div>
                            <div class="oria-property-type-grid">
                                <label class="oria-property-card">
                                    <input type="radio" name="project_type" value="office">
                                    <span class="oria-property-image"><img src="<?php echo esc_attr(self::photo_source('assets/images/photos/office-open-plan.svg')); ?>" alt="فضای داخلی دفتر کار مدرن" loading="eager" decoding="async"></span>
                                    <span class="oria-property-card-copy"><strong>دفتر کار و فضای شرکتی</strong><small>اتاق کار، فضای تیمی، مدیریت، جلسه و پذیرش</small></span>
                                    <span class="oria-property-check">✓</span>
                                </label>
                                <label class="oria-property-card">
                                    <input type="radio" name="project_type" value="administrative_building">
                                    <span class="oria-property-image"><img src="<?php echo esc_attr(self::photo_source('assets/images/photos/building-exterior.svg')); ?>" alt="نمای مدرن ساختمان اداری" loading="eager" decoding="async"></span>
                                    <span class="oria-property-card-copy"><strong>ساختمان اداری</strong><small>لابی، مشاعات، طبقات، راهروها و نمای ساختمان</small></span>
                                    <span class="oria-property-check">✓</span>
                                </label>
                                <label class="oria-property-card">
                                    <input type="radio" name="project_type" value="residential_apartment">
                                    <span class="oria-property-image"><img src="<?php echo esc_attr(self::photo_source('assets/images/photos/apartment-living.svg')); ?>" alt="فضای داخلی آپارتمان مسکونی مدرن" loading="eager" decoding="async"></span>
                                    <span class="oria-property-card-copy"><strong>آپارتمان مسکونی</strong><small>پذیرایی، آشپزخانه، اتاق‌ها، سرویس و بالکن</small></span>
                                    <span class="oria-property-check">✓</span>
                                </label>
                            </div>
                            <div class="oria-section-divider"><span>مشخصات پایه ملک</span></div>
                            <div class="oria-field-grid oria-dynamic-grid" data-fields="property"></div>
                            <div class="oria-step-actions"><button type="button" class="oria-button oria-button-primary" data-next-substep="needs">ادامه و انتخاب نیازها <span>←</span></button></div>
                        </section>

                        <section class="oria-substep" data-substep="needs" hidden>
                            <div class="oria-step-heading">
                                <span class="oria-kicker">گام ۰۳ · شرح نیازها</span>
                                <h3>چه بخش‌هایی نیاز به نوسازی دارند؟</h3>
                                <p>محدوده پروژه را انتخاب کنید. لازم نیست پاسخ همه موارد را از ابتدا بدانید.</p>
                            </div>
                            <div class="oria-field-grid oria-dynamic-grid" data-fields="needs"></div>
                            <div class="oria-step-actions oria-step-actions-between">
                                <button type="button" class="oria-button oria-button-ghost" data-prev-substep="property">بازگشت</button>
                                <button type="button" class="oria-button oria-button-primary" data-next-substep="preferences">ادامه <span>←</span></button>
                            </div>
                        </section>

                        <section class="oria-substep" data-substep="preferences" hidden>
                            <div class="oria-step-heading">
                                <span class="oria-kicker">گام ۰۴ · طراحی و اولویت‌ها</span>
                                <h3>فضای مطلوب شما چه ویژگی‌هایی دارد؟</h3>
                                <p>سبک، بودجه و زمان‌بندی کمک می‌کند پیشنهادهای اولیه واقع‌بینانه‌تری دریافت کنید.</p>
                            </div>
                            <div class="oria-field-grid oria-dynamic-grid" data-fields="preferences"></div>
                            <div class="oria-section-divider"><span>توضیحات تکمیلی</span></div>
                            <div class="oria-field-grid oria-dynamic-grid" data-fields="extra"></div>
                            <div class="oria-step-actions oria-step-actions-between">
                                <button type="button" class="oria-button oria-button-ghost" data-prev-substep="needs">بازگشت</button>
                                <button type="button" class="oria-button oria-button-primary" data-next-substep="upload">ادامه به تصاویر <span>←</span></button>
                            </div>
                        </section>

                        <section class="oria-substep" data-substep="upload" hidden>
                            <div class="oria-step-heading">
                                <span class="oria-kicker">گام ۰۵ · تصاویر و ثبت درخواست</span>
                                <h3>تصاویر فضا را اضافه کنید</h3>
                                <p>تصاویر فعلی به ارزیابی اولیه کمک می‌کنند. حداکثر سه عکس واضح از بخش‌های اصلی انتخاب کنید.</p>
                            </div>
                            <div class="oria-upload-layout">
                                <label class="oria-dropzone oria-dropzone-v2">
                                    <input type="file" name="images" accept="image/jpeg,image/png,image/webp" multiple data-image-input>
                                    <span class="oria-upload-icon">＋</span>
                                    <strong>انتخاب تصاویر پروژه</strong>
                                    <small>نمای کلی، جزئیات فضا، آشپزخانه، اتاق‌ها، لابی یا فضای کار</small>
                                    <em>JPG · PNG · WEBP · حداکثر ۸ مگابایت برای هر عکس</em>
                                </label>
                                <div class="oria-upload-side"><strong>برای ارزیابی بهتر</strong><p>در صورت امکان یک عکس از نمای کلی و چند تصویر از بخش‌هایی که قصد نوسازی آن‌ها را دارید ارسال کنید. اطلاعات شخصی را از تصاویر حذف کنید.</p><div class="oria-upload-tip">حداکثر ۳ تصویر</div></div>
                            </div>
                            <div class="oria-image-preview" data-image-preview></div>
                            <div class="oria-consents oria-consents-v2">
                                <label><input type="checkbox" name="privacy_consent" required><span>با قوانین و مقررات و سیاست حفظ حریم خصوصی آرتالند موافقم. <i>*</i></span></label>
                            </div>
                            <div class="oria-step-actions oria-step-actions-between">
                                <button type="button" class="oria-button oria-button-ghost" data-prev-substep="preferences">بازگشت</button>
                                <button type="button" class="oria-button oria-button-primary" data-submit-request>ثبت درخواست و دریافت ارزیابی <span>←</span></button>
                            </div>
                        </section>
                    </section>

                    <section class="oria-stage oria-success-stage oria-success-v2" data-stage="success" hidden>
                        <div class="oria-success-mark">✓</div>
                        <span class="oria-kicker">ARTALAND · REQUEST RECEIVED</span>
                        <h3>درخواست شما ثبت شد.</h3>
                        <p>شماره پیگیری شما <strong data-request-id>—</strong> است. گزارش ارزیابی پس از تکمیل پردازش در همین صفحه نمایش داده می‌شود.</p>
                        <section class="oria-tracking-panel" data-tracking-panel hidden>
                            <div class="oria-tracking-copy"><strong>لینک اختصاصی پیگیری و مشاهده تحلیل</strong><small>این لینک را ذخیره کنید تا در زمان دیگری دوباره گزارش پروژه را باز کنید. هر فردی که لینک را داشته باشد می‌تواند گزارش را مشاهده کند؛ آن را خصوصی نگه دارید.</small></div>
                            <div class="oria-tracking-controls">
                                <input type="text" data-tracking-url readonly aria-label="لینک اختصاصی پیگیری و گزارش">
                                <button type="button" class="oria-button oria-button-primary" data-copy-tracking>کپی لینک پیگیری</button>
                                <a class="oria-button oria-button-ghost" data-open-report href="#">باز کردن صفحه تحلیل</a>
                            </div>
                            <small class="oria-tracking-feedback" data-tracking-feedback role="status" aria-live="polite"></small>
                        </section>
                        <section class="oria-analysis-wait" data-analysis-wait role="status" aria-live="polite">
                            <div class="oria-spinner-wrap" aria-hidden="true">
                                <span class="oria-spinner-orbit"></span>
                                <span class="oria-spinner-core"></span>
                                <span class="oria-spinner-spark">A</span>
                            </div>
                            <div class="oria-analysis-wait-copy">
                                <span class="oria-analysis-overline">ARTALAND · SMART ASSESSMENT</span>
                                <h4>در حال تجزیه و تحلیل داده‌های پروژه شما</h4>
                                <p data-analysis-state>تصاویر و اطلاعات پروژه در حال بررسی هستند تا گزارش اختصاصی شما آماده شود.</p>
                                <div class="oria-thinking-dots" aria-hidden="true"><i></i><i></i><i></i></div>
                                <small>در حال بررسی تصاویر، چیدمان، نورپردازی و تدوین پیشنهادهای متناسب با پروژه</small>
                            </div>
                        </section>
                        <section class="oria-customer-report" data-customer-report hidden>
                            <div class="oria-customer-report-head">
                                <div><span class="oria-kicker">ARTALAND · MIXED ASSESSMENT</span><h4>ارزیابی اولیه پروژه شما</h4></div>
                                <button type="button" class="oria-button oria-button-ghost" data-print-report>چاپ / ذخیره PDF</button>
                            </div>
                            <div data-report-body></div>
                            <p class="oria-report-note">این گزارش ارزیابی اولیه بر اساس تصاویر و اطلاعات ثبت‌شده است و جایگزین بازدید فنی، نقشه اجرایی یا برآورد قیمت نیست. پیشنهاد طراحی اختصاصی و مراحل اجرایی پس از بررسی کارشناسی ارائه می‌شود.</p>
                        </section>
                        <?php if ($contact_box_enabled) : ?>
                            <section class="oria-consultant-contact" data-customer-contact hidden>
                                <div class="oria-consultant-contact-copy">
                                    <span class="oria-kicker">ARTALAND · CONSULTATION</span>
                                    <h4><?php echo esc_html($contact_title); ?></h4>
                                    <?php if ($contact_description !== '') : ?><p><?php echo esc_html($contact_description); ?></p><?php endif; ?>
                                </div>
                                <?php if (!empty($contact_methods)) : ?>
                                    <div class="oria-consultant-contact-methods">
                                        <?php foreach ($contact_methods as $method) : ?>
                                            <a class="oria-contact-method oria-contact-<?php echo esc_attr($method['type']); ?>" href="<?php echo esc_url($method['href']); ?>"<?php echo !empty($method['external']) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                                                <span><?php echo esc_html($method['title']); ?></span>
                                                <strong><?php echo esc_html($method['button']); ?></strong>
                                                <small><?php echo esc_html($method['value']); ?></small>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else : ?>
                                    <p class="oria-contact-unconfigured">راه‌های ارتباطی مشاور هنوز در تنظیمات سایت ثبت نشده است.</p>
                                <?php endif; ?>
                            </section>
                        <?php endif; ?>
                        <div class="oria-analysis-actions"><button type="button" class="oria-button oria-button-ghost" data-check-report hidden>تلاش دوباره برای دریافت گزارش</button></div>
                        <p class="oria-footnote">درخواست شما به تیم آرتالند ارسال شده است. لطفاً شماره پیگیری را برای مراجعات بعدی نگهداری کنید.</p>
                    </section>
                </div>
                <footer class="oria-footer"><span>ARTALAND</span><span>SPACE · PEOPLE · POSSIBILITY</span></footer>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
