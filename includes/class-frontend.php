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

    private static function enqueue_assets()
    {
        if (wp_style_is('oria-frontend', 'enqueued') && wp_script_is('oria-frontend', 'enqueued')) {
            return;
        }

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

        // Usually enqueued before wp_head. For builders that render shortcodes late,
        // print the stylesheet at the shortcode location rather than leave it unstyled.
        self::enqueue_assets();
        $late_styles = '';
        if (did_action('wp_head') && !wp_style_is('oria-frontend', 'done')) {
            ob_start();
            wp_print_styles(array('oria-frontend'));
            $late_styles = ob_get_clean();
        }

        ob_start();
        ?>
        <div class="oria-app" dir="rtl" style="<?php echo esc_attr('--oria-gold:' . $gold . ';--oria-black:' . $black . ';--oria-green:' . $green . ';'); ?>">
            <div class="oria-shell">
                <header class="oria-hero">
                    <div class="oria-brand-line">
                        <span class="oria-brand-mark" aria-hidden="true">A</span>
                        <span class="oria-brand-name">ARTALAND <i>RENOVATION INTELLIGENCE</i></span>
                    </div>
                    <div class="oria-hero-copy">
                        <span class="oria-eyebrow">OFFICE RENOVATION AI</span>
                        <h2>دفتر کارتان را <em>دوباره تصور کنید.</em></h2>
                        <p>فضای فعلی را معرفی کنید، تصاویر را بفرستید و مسیر بهبود دفترتان را با یک ارزیابی تخصصی شروع کنید.</p>
                    </div>
                    <div class="oria-hero-orbit" aria-hidden="true"><span></span><span></span><span></span></div>
                </header>

                <div class="oria-content">
                    <div class="oria-progress" aria-label="مراحل ثبت درخواست">
                        <div class="oria-progress-step is-active" data-progress="1"><b>۱</b><span>تأیید موبایل</span></div>
                        <div class="oria-progress-line"></div>
                        <div class="oria-progress-step" data-progress="2"><b>۲</b><span>مشخصات دفتر</span></div>
                        <div class="oria-progress-line"></div>
                        <div class="oria-progress-step" data-progress="3"><b>۳</b><span>پیگیری درخواست</span></div>
                    </div>

                    <div class="oria-alert" data-oria-alert role="status" aria-live="polite" hidden></div>

                    <section class="oria-stage" data-stage="contact">
                        <div class="oria-section-heading">
                            <span class="oria-kicker">مرحله اول</span>
                            <h3>برای شروع، شماره موبایلتان را تأیید کنید</h3>
                            <p>شماره شما فقط برای پیگیری همین درخواست و ارتباط کارشناسان استفاده می‌شود.</p>
                        </div>
                        <div class="oria-field-grid">
                            <label class="oria-field">
                                <span>نام و نام خانوادگی <i>*</i></span>
                                <input type="text" name="full_name" autocomplete="name" maxlength="150" placeholder="مثلاً آرش رضایی" required>
                            </label>
                            <label class="oria-field">
                                <span>شماره موبایل <i>*</i></span>
                                <input type="tel" name="phone" inputmode="tel" autocomplete="tel" maxlength="16" placeholder="0912xxxxxxx" required>
                            </label>
                            <label class="oria-field">
                                <span>نام شرکت <small>اختیاری</small></span>
                                <input type="text" name="company_name" maxlength="150" placeholder="نام مجموعه یا شرکت">
                            </label>
                            <label class="oria-field">
                                <span>سمت شما <small>اختیاری</small></span>
                                <input type="text" name="job_title" maxlength="100" placeholder="مثلاً مدیر اداری">
                            </label>
                        </div>
                        <div class="oria-otp-panel" data-otp-panel hidden>
                            <label class="oria-field">
                                <span>کد تأیید پیامکی</span>
                                <input type="text" name="otp_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="کد ۶ رقمی">
                            </label>
                            <p>کد ارسال‌شده را وارد کنید. در صورت نرسیدن پیامک، پس از پایان زمان محدودیت می‌توانید دوباره درخواست دهید.</p>
                            <div class="oria-otp-controls">
                                <button type="button" class="oria-button oria-button-primary" data-verify-otp>تأیید شماره و ادامه</button>
                                <button type="button" class="oria-button oria-button-ghost" data-resend-otp hidden disabled>ارسال مجدد کد</button>
                            </div>
                            <small class="oria-resend-countdown" data-resend-countdown aria-live="polite"></small>
                        </div>
                        <div class="oria-actions">
                            <button type="button" class="oria-button oria-button-primary" data-send-otp>ارسال کد تأیید <span>←</span></button>
                        </div>
                        <p class="oria-footnote">با ادامه فرایند، با استفاده از شماره تماس برای پیگیری درخواست موافقت می‌کنید.</p>
                    </section>

                    <section class="oria-stage" data-stage="project" hidden>
                        <div class="oria-section-heading">
                            <span class="oria-kicker">مرحله دوم</span>
                            <h3>کمی درباره دفترتان بگویید</h3>
                            <p>جزئیات دقیق‌تر باعث می‌شود ارزیابی اولیه و پیشنهادهای بهبود مرتبط‌تری دریافت کنید.</p>
                        </div>
                        <div class="oria-field-grid" data-dynamic-fields>
                            <div class="oria-loading">در حال دریافت فیلدهای فرم...</div>
                        </div>

                        <div class="oria-preferences">
                            <h4>ترجیحات بازسازی</h4>
                            <div class="oria-field-grid">
                                <label class="oria-field"><span>بودجه تقریبی</span>
                                    <select name="budget_range">
                                        <option value="">هنوز مشخص نیست</option>
                                        <option value="low">اقتصادی</option>
                                        <option value="medium">متوسط</option>
                                        <option value="high">بالا</option>
                                        <option value="premium">پروژه ویژه</option>
                                    </select>
                                </label>
                                <label class="oria-field"><span>سبک مورد علاقه</span>
                                    <select name="preferred_style">
                                        <option value="">هنوز انتخاب نکرده‌ام</option>
                                        <option value="modern">مدرن</option>
                                        <option value="minimal">مینیمال</option>
                                        <option value="industrial">صنعتی</option>
                                        <option value="classic">کلاسیک</option>
                                        <option value="corporate">شرکتی و رسمی</option>
                                        <option value="warm">گرم و صمیمی</option>
                                    </select>
                                </label>
                                <label class="oria-field"><span>سطح بازسازی</span>
                                    <select name="renovation_level">
                                        <option value="">نیاز به مشاوره دارم</option>
                                        <option value="refresh">بهسازی و نوسازی سبک</option>
                                        <option value="partial">بازسازی بخشی</option>
                                        <option value="full">بازسازی کامل</option>
                                    </select>
                                </label>
                                <label class="oria-field"><span>زمان احتمالی شروع</span>
                                    <select name="preferred_start">
                                        <option value="">هنوز مشخص نیست</option>
                                        <option value="urgent">در اسرع وقت</option>
                                        <option value="within_3_months">تا سه ماه آینده</option>
                                        <option value="within_6_months">تا شش ماه آینده</option>
                                        <option value="later">بعداً</option>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <div class="oria-upload-block">
                            <div>
                                <h4>تصاویر دفتر فعلی</h4>
                                <p>حداقل یک و حداکثر سه تصویر واضح از فضاها انتخاب کنید. JPG، PNG یا WEBP؛ حداکثر ۸ مگابایت برای هر تصویر.</p>
                            </div>
                            <label class="oria-dropzone">
                                <input type="file" name="images" accept="image/jpeg,image/png,image/webp" multiple data-image-input>
                                <span class="oria-upload-icon">＋</span>
                                <strong>انتخاب تصاویر دفتر</strong>
                                <small>نمای کلی، فضای کار، اتاق جلسات یا پذیرش</small>
                            </label>
                            <div class="oria-image-preview" data-image-preview></div>
                        </div>

                        <div class="oria-consents">
                            <label><input type="checkbox" name="privacy_consent" required><span>با ثبت درخواست و سیاست حفظ حریم خصوصی موافقم. <i>*</i></span></label>
                            <label><input type="checkbox" name="ai_processing_consent"><span>موافقم تصاویر و اطلاعات پروژه برای تحلیل هوش مصنوعی به سرویس پردازش خارجی ارسال شوند. <small>اختیاری؛ تصاویر و اطلاعات غیرهویتی به سرویس منتخب ارسال می‌شوند. در برخی پلن‌های رایگان ممکن است محتوا برای بهبود سرویس استفاده شود. در صورت عدم موافقت، تحلیل خودکار انجام نمی‌شود.</small></span></label>
                        </div>

                        <div class="oria-actions oria-actions-between">
                            <button type="button" class="oria-button oria-button-ghost" data-back-contact>بازگشت</button>
                            <button type="button" class="oria-button oria-button-primary" data-submit-request>ثبت درخواست <span>←</span></button>
                        </div>
                    </section>

                    <section class="oria-stage oria-success-stage" data-stage="success" hidden>
                        <div class="oria-success-mark">✓</div>
                        <span class="oria-kicker">درخواست دریافت شد</span>
                        <h3>ممنون از اعتمادتان.</h3>
                        <p>درخواست شما با موفقیت ثبت شد. کارشناسان آرتالند برای بررسی اولیه و هماهنگی ادامه مسیر با شما تماس خواهند گرفت.</p>
                        <div class="oria-reference">شماره پیگیری <strong data-request-id>—</strong></div>
                        <div class="oria-analysis-state" data-analysis-state role="status" aria-live="polite">در حال ثبت وضعیت تحلیل...</div>
                        <div class="oria-customer-tools" data-customer-tools hidden>
                            <section class="oria-tracking-card">
                                <div class="oria-customer-tools-heading"><h4>پیگیری درخواست شما</h4><span>لینک اختصاصی و محرمانه</span></div>
                                <p>این لینک را ذخیره کنید تا بعداً وضعیت درخواست و گزارش را ببینید. لینک مانند کلید دسترسی به درخواست شماست؛ آن را فقط با افراد مورد اعتماد به اشتراک بگذارید.</p>
                                <div class="oria-tracking-controls">
                                    <input type="text" data-tracking-url readonly aria-label="لینک اختصاصی پیگیری درخواست">
                                    <button type="button" class="oria-button oria-button-primary" data-copy-tracking>کپی لینک پیگیری</button>
                                    <button type="button" class="oria-button oria-button-ghost" data-share-tracking>اشتراک‌گذاری</button>
                                </div>
                                <small data-tracking-feedback role="status" aria-live="polite"></small>
                            </section>

                            <section class="oria-request-progress">
                                <h4>آخرین وضعیت درخواست</h4>
                                <p data-request-status role="status" aria-live="polite">در حال دریافت وضعیت...</p>
                                <button type="button" class="oria-button oria-button-ghost" data-refresh-status>به‌روزرسانی وضعیت</button>
                                <ol class="oria-status-steps" data-request-timeline>
                                    <li data-status-step="submitted">درخواست ثبت شد</li>
                                    <li data-status-step="contacted">تماس کارشناسان</li>
                                    <li data-status-step="visit_scheduled">هماهنگی بازدید</li>
                                    <li data-status-step="proposal_sent">ارائه پیشنهاد</li>
                                </ol>
                            </section>

                            <section class="oria-followup-card">
                                <h4>پیام یا درخواست تماس</h4>
                                <p>سؤال یا توضیح تکمیلی دارید؟ می‌توانید از همین صفحه برای تیم آرتالند پیام بفرستید یا زمان مناسب تماس را مشخص کنید.</p>
                                <label class="oria-field">
                                    <span>پیام شما <small>اختیاری · حداکثر ۱۲۰۰ نویسه</small></span>
                                    <textarea name="customer_message" rows="4" maxlength="1200" placeholder="مثلاً برای هماهنگی بازدید در روزهای آینده تماس بگیرید..."></textarea>
                                </label>
                                <label class="oria-field">
                                    <span>زمان مناسب تماس مجدد <small>اختیاری</small></span>
                                    <select name="callback_window">
                                        <option value="">درخواستی ندارم</option>
                                        <option value="morning">صبح</option>
                                        <option value="afternoon">بعدازظهر</option>
                                        <option value="evening">عصر</option>
                                        <option value="anytime">هر زمان در ساعات کاری</option>
                                    </select>
                                </label>
                                <div class="oria-actions"><button type="button" class="oria-button oria-button-primary" data-followup-submit>ارسال برای تیم آرتالند</button></div>
                                <small data-followup-feedback role="status" aria-live="polite"></small>
                            </section>

                            <section class="oria-supplementary-upload" data-customer-image-section hidden>
                                <h4>افزودن تصاویر تکمیلی</h4>
                                <p>نقشه، جزئیات فضا یا عکس‌های بیشتر را برای تکمیل پرونده بفرستید. حداکثر سه تصویر اولیه و سه تصویر تکمیلی برای هر درخواست پذیرفته می‌شود؛ هر فایل حداکثر ۸ مگابایت.</p>
                                <div class="oria-image-capacity" data-image-capacity role="status" aria-live="polite"></div>
                                <label class="oria-dropzone">
                                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple data-supplementary-input>
                                    <span class="oria-upload-icon">＋</span>
                                    <strong>انتخاب تصاویر تکمیلی</strong>
                                    <small>JPG، PNG یا WEBP · حداکثر سه تصویر در هر بار</small>
                                </label>
                                <small class="oria-selected-files" data-supplementary-files></small>
                                <div class="oria-actions">
                                    <button type="button" class="oria-button oria-button-primary" data-upload-supplementary disabled>ارسال تصاویر تکمیلی</button>
                                </div>
                                <small class="oria-supplementary-feedback" data-supplementary-feedback role="status" aria-live="polite"></small>
                                <p class="oria-image-privacy-note">این تصاویر به‌صورت خصوصی ذخیره می‌شوند و فقط برای بررسی تیم آرتالند هستند؛ به سرویس هوش مصنوعی ارسال نمی‌شوند.</p>
                            </section>
                        </div>
                        <section class="oria-customer-report" data-customer-report hidden>
                            <div class="oria-customer-report-head">
                                <div><span class="oria-kicker">ARTALAND · MIXED VISUAL ASSESSMENT</span><h4>گزارش ارزیابی اولیه دفتر شما</h4></div>
                                <button type="button" class="oria-button oria-button-ghost" data-print-report>چاپ / ذخیره PDF</button>
                            </div>
                            <div data-report-body></div>
                            <p class="oria-report-note">این گزارش صرفاً ارزیابی اولیه بر اساس عکس‌ها و اطلاعات ثبت‌شده است و جایگزین بازدید، بررسی فنی، نقشه اجرایی یا برآورد قیمت نیست. پیشنهاد طراحی اختصاصی و نمونه‌کارهای مرتبط در گفت‌وگو با تیم آرتالند ارائه خواهد شد.</p>
                        </section>
                        <div class="oria-analysis-actions">
                            <button type="button" class="oria-button oria-button-ghost" data-check-report hidden>بررسی وضعیت گزارش</button>
                        </div>
                        <p class="oria-footnote">تصاویر فقط در صورت رضایت مستقل شما برای تحلیل به سرویس هوش مصنوعی منتخب ارسال شده‌اند. در صورت عدم رضایت، تصاویر در سایت نگهداری می‌شوند و کارشناسان فروش درخواست را پیگیری می‌کنند.</p>
                    </section>
                </div>
                <footer class="oria-footer"><span>ARTALAND</span><span>SPACE · PEOPLE · POSSIBILITY</span></footer>
            </div>
        </div>
        <?php
        return $late_styles . ob_get_clean();
    }
}
