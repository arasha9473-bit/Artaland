(function () {
    'use strict';

    var cfg = window.ORIA_FRONTEND || {};
    var rest = String(cfg.restUrl || '').replace(/\/?$/, '/');

    function request(path, options) {
        options = options || {};
        options.credentials = 'same-origin';
        options.headers = options.headers || {};
        return fetch(rest + path.replace(/^\//, ''), options).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var error = new Error(data.message || (cfg.texts && cfg.texts.networkError) || 'خطا در ارتباط با سرور');
                    error.status = response.status;
                    throw error;
                }
                return data;
            });
        });
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (typeof text === 'string') { node.textContent = text; }
        return node;
    }

    function showAlert(root, message, kind) {
        var alertBox = root.querySelector('[data-oria-alert]');
        alertBox.textContent = message;
        alertBox.className = 'oria-alert ' + (kind || 'is-error');
        alertBox.hidden = !message;
    }

    function clearAlert(root) {
        var alertBox = root.querySelector('[data-oria-alert]');
        alertBox.hidden = true;
        alertBox.textContent = '';
    }

    function setBusy(button, busy, label) {
        if (!button) { return; }
        if (busy) {
            button.dataset.originalText = button.textContent;
            button.disabled = true;
            button.textContent = label || 'در حال انجام...';
        } else {
            button.disabled = false;
            if (button.dataset.originalText) {
                button.textContent = button.dataset.originalText;
                delete button.dataset.originalText;
            }
        }
    }

    function renderField(field) {
        var wrapper = el('label', 'oria-field');
        var title = el('span');
        title.appendChild(document.createTextNode(field.label || field.key));
        if (field.required) {
            var star = el('i', '', '*');
            title.appendChild(star);
        }
        wrapper.appendChild(title);

        var control;
        if (field.type === 'textarea') {
            control = el('textarea');
            control.rows = 3;
        } else if (field.type === 'select') {
            control = el('select');
            var empty = el('option', '', 'انتخاب کنید');
            empty.value = '';
            control.appendChild(empty);
            (field.options || []).forEach(function (option) {
                var item = el('option', '', option);
                item.value = option;
                control.appendChild(item);
            });
        } else if (field.type === 'checkbox') {
            control = document.createElement('input');
            control.type = 'checkbox';
            var checkWrap = el('span', 'oria-inline-check');
            checkWrap.appendChild(control);
            checkWrap.appendChild(document.createTextNode(' بله'));
            wrapper.appendChild(checkWrap);
            control.name = field.key;
            control.required = !!field.required;
            return wrapper;
        } else {
            control = el('input');
            control.type = ['number', 'email', 'tel'].indexOf(field.type) !== -1 ? field.type : 'text';
            if (field.type === 'number') {
                control.min = '0';
                control.step = 'any';
            }
        }

        control.name = field.key;
        control.required = !!field.required;
        control.autocomplete = 'off';
        wrapper.appendChild(control);
        return wrapper;
    }

    function init(root) {
        if (root.dataset.oriaReady === '1') { return; }
        root.dataset.oriaReady = '1';

        var contactStage = root.querySelector('[data-stage="contact"]');
        var projectStage = root.querySelector('[data-stage="project"]');
        var successStage = root.querySelector('[data-stage="success"]');
        var otpPanel = root.querySelector('[data-otp-panel]');
        var sendButton = root.querySelector('[data-send-otp]');
        var verifyButton = root.querySelector('[data-verify-otp]');
        var resendButton = root.querySelector('[data-resend-otp]');
        var countdownLabel = root.querySelector('[data-resend-countdown]');
        var submitButton = root.querySelector('[data-submit-request]');
        var dynamicFields = root.querySelector('[data-dynamic-fields]');
        var fileInput = root.querySelector('[data-image-input]');
        var preview = root.querySelector('[data-image-preview]');
        var challengeToken = '';
        var verificationToken = '';
        var selectedFiles = [];
        var phoneVerified = false;
        var resendTimer = null;
        var reportPollTimer = null;
        var reportPollAttempts = 0;
        var currentRequestId = 0;
        var currentRequestToken = '';
        var supplementaryFiles = [];
        var remainingImageSlots = 0;

        function phoneValue() {
            return root.querySelector('[name="phone"]').value.trim();
        }

        function setStage(stage) {
            contactStage.hidden = stage !== 'contact';
            projectStage.hidden = stage !== 'project';
            successStage.hidden = stage !== 'success';
            var active = stage === 'contact' ? 1 : (stage === 'project' ? 2 : 3);
            root.querySelectorAll('[data-progress]').forEach(function (item) {
                var number = Number(item.dataset.progress);
                item.classList.toggle('is-active', number <= active);
                item.classList.toggle('is-complete', number < active);
            });
            clearAlert(root);
        }

        function loadFormConfig() {
            dynamicFields.innerHTML = '';
            return request('form-config').then(function (data) {
                if (!data.form_enabled) {
                    dynamicFields.appendChild(el('p', 'oria-inline-notice', 'ثبت درخواست در حال حاضر غیرفعال است.'));
                    submitButton.disabled = true;
                    return;
                }
                (data.fields || []).forEach(function (field) {
                    dynamicFields.appendChild(renderField(field));
                });
            }).catch(function (error) {
                dynamicFields.appendChild(el('p', 'oria-inline-notice', error.message));
            });
        }

        function startResendCountdown(seconds) {
            if (resendTimer) {
                window.clearInterval(resendTimer);
                resendTimer = null;
            }

            var remaining = Math.max(1, Number(seconds) || 60);
            resendButton.disabled = true;
            countdownLabel.textContent = 'ارسال مجدد تا ' + remaining + ' ثانیه دیگر فعال می‌شود.';

            resendTimer = window.setInterval(function () {
                remaining -= 1;
                if (remaining <= 0) {
                    window.clearInterval(resendTimer);
                    resendTimer = null;
                    resendButton.disabled = false;
                    countdownLabel.textContent = 'اکنون می‌توانید کد جدید دریافت کنید.';
                    return;
                }
                countdownLabel.textContent = 'ارسال مجدد تا ' + remaining + ' ثانیه دیگر فعال می‌شود.';
            }, 1000);
        }

        function sendOtp(button, validateContact) {
            clearAlert(root);
            if (validateContact) {
                var name = root.querySelector('[name="full_name"]');
                var phone = root.querySelector('[name="phone"]');
                if (!name.reportValidity() || !phone.reportValidity()) { return; }
            }

            setBusy(button, true, 'در حال ارسال...');
            request('otp/send', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ phone: phoneValue() })
            }).then(function (data) {
                challengeToken = data.challenge_token || '';
                if (!challengeToken) { throw new Error('توکن تأیید از سرور دریافت نشد.'); }
                otpPanel.hidden = false;
                sendButton.hidden = true;
                resendButton.hidden = false;
                var code = root.querySelector('[name="otp_code"]');
                code.focus();
                startResendCountdown(data.resend_after || 60);
                showAlert(root, data.message || 'کد تأیید ارسال شد.', 'is-success');
            }).catch(function (error) {
                if (button === resendButton) {
                    startResendCountdown(30);
                }
                showAlert(root, error.message, 'is-error');
            }).finally(function () {
                setBusy(button, false);
                if (button === resendButton && resendTimer) {
                    resendButton.disabled = true;
                }
            });
        }

        sendButton.addEventListener('click', function () {
            sendOtp(sendButton, true);
        });

        resendButton.addEventListener('click', function () {
            if (!resendButton.disabled) {
                sendOtp(resendButton, false);
            }
        });

        verifyButton.addEventListener('click', function () {
            clearAlert(root);
            var code = root.querySelector('[name="otp_code"]');
            var normalized = code.value.replace(/[۰-۹٠-٩]/g, function (digit) {
                return '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'.indexOf(digit) < 10
                    ? '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)
                    : '0123456789'['۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'.indexOf(digit) - 10];
            });
            if (!/^\d{6}$/.test(normalized)) {
                showAlert(root, 'کد تأیید شش‌رقمی را وارد کنید.', 'is-error');
                return;
            }

            setBusy(verifyButton, true, 'در حال بررسی...');
            request('otp/verify', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    phone: phoneValue(),
                    code: normalized,
                    challenge_token: challengeToken
                })
            }).then(function (data) {
                verificationToken = data.verification_token || '';
                if (!verificationToken) { throw new Error('تأیید شماره کامل نشد.'); }
                phoneVerified = true;
                if (resendTimer) { window.clearInterval(resendTimer); resendTimer = null; }
                resendButton.hidden = true;
                setStage('project');
                showAlert(root, 'شماره موبایل تأیید شد. مشخصات دفتر را تکمیل کنید.', 'is-success');
                var first = dynamicFields.querySelector('input,select,textarea');
                if (first) { first.focus(); }
            }).catch(function (error) {
                showAlert(root, error.message, 'is-error');
            }).finally(function () {
                setBusy(verifyButton, false);
            });
        });

        root.querySelector('[data-back-contact]').addEventListener('click', function () {
            if (!phoneVerified) { setStage('contact'); return; }
            // Returning is allowed for editing contact data, but a changed
            // phone invalidates the server-side verification challenge.
            setStage('contact');
            sendButton.hidden = false;
            resendButton.hidden = true;
            otpPanel.hidden = true;
            if (resendTimer) { window.clearInterval(resendTimer); resendTimer = null; }
            verificationToken = '';
            challengeToken = '';
            phoneVerified = false;
            showAlert(root, 'برای تغییر اطلاعات تماس باید شماره موبایل دوباره تأیید شود.', 'is-error');
        });

        function updatePreviews() {
            preview.innerHTML = '';
            selectedFiles.forEach(function (file, index) {
                var card = el('div', 'oria-preview-item');
                var image = el('img');
                image.src = URL.createObjectURL(file);
                image.alt = 'تصویر انتخاب‌شده ' + (index + 1);
                var remove = el('button', 'oria-remove-image', '×');
                remove.type = 'button';
                remove.setAttribute('aria-label', 'حذف تصویر');
                remove.addEventListener('click', function () {
                    selectedFiles.splice(index, 1);
                    updatePreviews();
                });
                card.appendChild(image);
                card.appendChild(remove);
                preview.appendChild(card);
            });
        }

        fileInput.addEventListener('change', function () {
            clearAlert(root);
            var incoming = Array.prototype.slice.call(fileInput.files || []);
            incoming.forEach(function (file) {
                if (selectedFiles.length >= 3) {
                    showAlert(root, (cfg.texts && cfg.texts.fileLimit) || 'حداکثر سه تصویر مجاز است.', 'is-error');
                    return;
                }
                if (file.size > (cfg.maxFileBytes || 8388608)) {
                    showAlert(root, (cfg.texts && cfg.texts.fileSize) || 'حجم تصویر بیش از حد مجاز است.', 'is-error');
                    return;
                }
                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                    showAlert(root, 'فقط تصاویر JPG، PNG و WEBP مجاز هستند.', 'is-error');
                    return;
                }
                selectedFiles.push(file);
            });
            fileInput.value = '';
            updatePreviews();
        });

        function appendText(parent, tag, className, text) {
            var node = el(tag, className || '', String(text || ''));
            parent.appendChild(node);
            return node;
        }

        function reportSection(parent, title, items, className) {
            if (!Array.isArray(items) || !items.length) { return; }
            var section = el('section', 'oria-report-section ' + (className || ''));
            appendText(section, 'h5', '', title);
            var list = el('ul');
            items.forEach(function (item) {
                if (typeof item === 'string' && item.trim()) {
                    appendText(list, 'li', '', item);
                }
            });
            section.appendChild(list);
            parent.appendChild(section);
        }

        function renderCustomerReport(report) {
            var rootReport = root.querySelector('[data-report-body]');
            rootReport.innerHTML = '';

            var summary = el('section', 'oria-report-summary');
            appendText(summary, 'span', 'oria-report-eyebrow', 'خلاصه ارزیابی');
            appendText(summary, 'p', '', report.summary || '');
            appendText(summary, 'small', '', 'نوع فضای قابل مشاهده: ' + (report.space_type || 'نامشخص'));
            rootReport.appendChild(summary);

            reportSection(rootReport, 'نقاط قوت قابل مشاهده', report.strengths, 'is-strength');
            reportSection(rootReport, 'فرصت‌های بهبود', report.improvement_opportunities, 'is-improvement');

            if (Array.isArray(report.visual_observations) && report.visual_observations.length) {
                var observations = el('section', 'oria-report-section');
                appendText(observations, 'h5', '', 'مشاهدات تصویری');
                report.visual_observations.forEach(function (item) {
                    var card = el('article', 'oria-observation-card');
                    appendText(card, 'strong', '', item.area || 'بخش فضا');
                    appendText(card, 'p', '', item.detail || '');
                    var confidenceLabel = item.confidence === 'high' ? 'زیاد' : (item.confidence === 'medium' ? 'متوسط' : 'محدود');
                    appendText(card, 'small', '', 'میزان اطمینان مشاهده: ' + confidenceLabel);
                    observations.appendChild(card);
                });
                rootReport.appendChild(observations);
            }

            if (Array.isArray(report.recommendations) && report.recommendations.length) {
                var recommendations = el('section', 'oria-report-section');
                appendText(recommendations, 'h5', '', 'پیشنهادهای بهبود و بازسازی');
                var grid = el('div', 'oria-recommendation-grid');
                report.recommendations.forEach(function (item) {
                    var card = el('article', 'oria-recommendation-card');
                    var top = el('div', 'oria-recommendation-top');
                    appendText(top, 'strong', '', item.title || '');
                    var priority = item.priority === 'high' ? 'اولویت بالا' : (item.priority === 'low' ? 'اولویت پایین' : 'اولویت متوسط');
                    appendText(top, 'span', 'oria-priority ' + (item.priority || 'medium'), priority);
                    card.appendChild(top);
                    appendText(card, 'p', '', item.detail || '');
                    grid.appendChild(card);
                });
                recommendations.appendChild(grid);
                rootReport.appendChild(recommendations);
            }

            reportSection(rootReport, 'جهت‌گیری سبک و طراحی', report.style_direction);
            reportSection(rootReport, 'اقدام‌های پیشنهادی بعدی', report.priority_actions);
            reportSection(rootReport, 'پرسش‌های جلسه مشاوره', report.consultation_questions);
            reportSection(rootReport, 'موارد نیازمند بررسی حضوری', report.on_site_checks);
            reportSection(rootReport, 'محدودیت‌های تحلیل تصویری', report.limitations);

            var handoff = el('section', 'oria-report-handoff');
            appendText(handoff, 'strong', '', 'ادامه مسیر با تیم آرتالند');
            appendText(handoff, 'p', '', report.sales_handoff || 'برای تکمیل طراحی و پیشنهاد اجرایی، جلسه مشاوره و بررسی کارشناسی انجام می‌شود.');
            rootReport.appendChild(handoff);

            root.querySelector('[data-customer-report]').hidden = false;
            root.querySelector('[data-analysis-state]').hidden = true;
        }

        function stopReportPolling() {
            if (reportPollTimer) {
                window.clearTimeout(reportPollTimer);
                reportPollTimer = null;
            }
        }

        function checkAnalysisReport(manual) {
            if (!currentRequestId || !currentRequestToken) { return; }
            var state = root.querySelector('[data-analysis-state]');
            var checkButton = root.querySelector('[data-check-report]');
            if (manual) { checkButton.disabled = true; checkButton.textContent = 'در حال بررسی...'; }

            request('requests/' + currentRequestId + '/report', { headers: { 'X-ORIA-Request-Token': currentRequestToken } })
                .then(function (data) {
                    if (data.status === 'completed' && data.report) {
                        stopReportPolling();
                        renderCustomerReport(data.report);
                        checkButton.hidden = true;
                        return;
                    }

                    if (data.status === 'not_consented') {
                        state.textContent = 'تحلیل خودکار فعال نشد؛ کارشناسان آرتالند درخواست شما را بررسی و پیگیری می‌کنند.';
                        checkButton.hidden = true;
                        stopReportPolling();
                        return;
                    }

                    var labels = {
                        queued: 'تصاویر شما در صف تحلیل هوشمند قرار گرفته‌اند...',
                        retrying: 'سرویس تحلیل موقتاً مشغول است؛ تلاش مجدد برنامه‌ریزی شده است...',
                        processing: 'تصاویر دفتر شما در حال بررسی هستند...',
                        failed: 'تحلیل خودکار تکمیل نشد. تیم آرتالند درخواست شما را برای پیگیری دریافت کرده است.',
                        awaiting_manual: 'درخواست ثبت شده است؛ تحلیل پس از بررسی کارشناسان اجرا خواهد شد.',
                        awaiting_configuration: 'درخواست ثبت شد؛ سرویس تحلیل هنوز در سایت پیکربندی نشده است و تیم آرتالند آن را پیگیری می‌کند.'
                    };
                    state.textContent = labels[data.status] || 'درخواست شما ثبت شده و تیم آرتالند آن را پیگیری می‌کند.';

                    if (data.status === 'failed' || data.status === 'awaiting_manual' || data.status === 'awaiting_configuration') {
                        stopReportPolling();
                        checkButton.hidden = true;
                    } else if (reportPollAttempts < 8) {
                        reportPollAttempts += 1;
                        reportPollTimer = window.setTimeout(function () {
                            checkAnalysisReport(false);
                        }, 5000);
                    } else {
                        checkButton.hidden = false;
                        checkButton.disabled = false;
                        checkButton.textContent = 'بررسی وضعیت گزارش';
                        state.textContent += ' برای مشاهده آخرین وضعیت می‌توانید دوباره بررسی کنید.';
                        stopReportPolling();
                    }
                })
                .catch(function () {
                    state.textContent = 'درخواست شما ثبت شده است. دریافت وضعیت گزارش در حال حاضر ممکن نشد.';
                    checkButton.hidden = false;
                    checkButton.disabled = false;
                    checkButton.textContent = 'بررسی وضعیت گزارش';
                    stopReportPolling();
                })
                .finally(function () {
                    if (manual) {
                        checkButton.disabled = false;
                        checkButton.textContent = 'بررسی وضعیت گزارش';
                    }
                });
        }

        function updateCustomerPortal() {
            if (!currentRequestId || !currentRequestToken) { return; }
            var tools = root.querySelector('[data-customer-tools]');
            var urlField = root.querySelector('[data-tracking-url]');
            var baseUrl = window.location.href.split('#')[0];
            var trackingUrl = baseUrl + '#oria-request=' + currentRequestId + '.' + currentRequestToken;
            urlField.value = trackingUrl;
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, document.title, trackingUrl);
            }
            tools.hidden = false;
        }

        function renderRequestStatus(data) {
            var labels = {
                submitted: 'درخواست شما ثبت شده و در انتظار تماس کارشناسان است.',
                contacted: 'کارشناسان با شما تماس گرفته‌اند و درخواست در حال پیگیری است.',
                visit_scheduled: 'هماهنگی بازدید از محل در برنامه قرار گرفته است.',
                proposal_sent: 'پیشنهاد پروژه برای شما آماده یا ارسال شده است.',
                won: 'فرایند این درخواست به مرحله قرارداد رسیده است.',
                lost: 'این درخواست بسته شده است. برای شروع مسیر جدید با تیم آرتالند تماس بگیرید.'
            };
            var status = String(data.status || 'submitted');
            root.querySelector('[data-request-status]').textContent = labels[status] || 'درخواست شما ثبت شده و توسط تیم آرتالند پیگیری می‌شود.';

            var steps = ['submitted', 'contacted', 'visit_scheduled', 'proposal_sent'];
            var current = steps.indexOf(status);
            if (status === 'won') { current = steps.length - 1; }
            if (current < 0) { current = 0; }
            root.querySelectorAll('[data-status-step]').forEach(function (item) {
                var index = steps.indexOf(item.getAttribute('data-status-step'));
                item.classList.toggle('is-complete', status === 'won' || index < current);
                item.classList.toggle('is-current', status !== 'lost' && index === current);
            });

            updateSupplementaryCapacity(data);
        }

        function updateSupplementaryCapacity(data) {
            var section = root.querySelector('[data-customer-image-section]');
            var input = root.querySelector('[data-supplementary-input]');
            var button = root.querySelector('[data-upload-supplementary]');
            var remaining = Number(data.additional_images_remaining);
            if (!Number.isFinite(remaining)) {
                remaining = Math.max(0, 6 - Number(data.image_count || 0));
            }
            remainingImageSlots = Math.max(0, Math.min(6, remaining));
            section.hidden = remainingImageSlots < 1;
            input.disabled = remainingImageSlots < 1;
            root.querySelector('[data-image-capacity]').textContent = 'تعداد تصاویر ثبت‌شده: ' +
                String(Number(data.image_count || (6 - remainingImageSlots))) +
                ' از ۶ · ظرفیت باقی‌مانده: ' + String(remainingImageSlots);
            if (remainingImageSlots < 1) {
                supplementaryFiles = [];
                input.value = '';
                root.querySelector('[data-supplementary-files]').textContent = '';
                button.disabled = true;
            } else {
                button.disabled = supplementaryFiles.length < 1;
            }
        }

        var supplementaryInput = root.querySelector('[data-supplementary-input]');
        supplementaryInput.addEventListener('change', function () {
            var incoming = Array.prototype.slice.call(supplementaryInput.files || []);
            supplementaryFiles = [];
            var limit = Math.min(3, remainingImageSlots);
            incoming.forEach(function (file) {
                if (supplementaryFiles.length >= limit) { return; }
                if (file.size < 1 || file.size > (cfg.maxFileBytes || 8388608)) {
                    root.querySelector('[data-supplementary-feedback]').textContent = 'حجم هر تصویر باید حداکثر ۸ مگابایت باشد.';
                    return;
                }
                if (!/^image\\/(jpeg|png|webp)$/.test(file.type)) {
                    root.querySelector('[data-supplementary-feedback]').textContent = 'فقط تصاویر JPG، PNG و WEBP مجاز هستند.';
                    return;
                }
                supplementaryFiles.push(file);
            });
            supplementaryInput.value = '';
            root.querySelector('[data-supplementary-files]').textContent = supplementaryFiles.length
                ? 'فایل‌های انتخاب‌شده: ' + supplementaryFiles.map(function (file) { return file.name; }).join('، ')
                : '';
            root.querySelector('[data-upload-supplementary]').disabled = supplementaryFiles.length < 1;
            if (incoming.length > limit) {
                root.querySelector('[data-supplementary-feedback]').textContent = 'با توجه به ظرفیت باقی‌مانده، حداکثر ' + limit + ' تصویر می‌توانید انتخاب کنید.';
            }
        });

        root.querySelector('[data-upload-supplementary]').addEventListener('click', function () {
            var feedback = root.querySelector('[data-supplementary-feedback]');
            if (!currentRequestId || !currentRequestToken) {
                feedback.textContent = 'ابتدا از طریق لینک اختصاصی وارد درخواست خود شوید.';
                return;
            }
            if (!supplementaryFiles.length) {
                feedback.textContent = 'حداقل یک تصویر برای ارسال انتخاب کنید.';
                return;
            }
            if (supplementaryFiles.length > Math.min(3, remainingImageSlots)) {
                feedback.textContent = 'تعداد تصاویر انتخاب‌شده از ظرفیت باقی‌مانده بیشتر است.';
                return;
            }

            var payload = new FormData();
            supplementaryFiles.forEach(function (file, index) {
                payload.append('images[' + index + ']', file, file.name);
            });

            var button = root.querySelector('[data-upload-supplementary]');
            setBusy(button, true, 'در حال بارگذاری...');
            request('requests/' + currentRequestId + '/images', {
                method: 'POST',
                headers: { 'X-ORIA-Request-Token': currentRequestToken },
                body: payload
            }).then(function (data) {
                supplementaryFiles = [];
                root.querySelector('[data-supplementary-files]').textContent = '';
                feedback.textContent = data.message || 'تصاویر تکمیلی ثبت شدند.';
                updateSupplementaryCapacity(data);
                refreshRequestStatus();
            }).catch(function (error) {
                feedback.textContent = error.message || 'بارگذاری تصاویر انجام نشد. دوباره تلاش کنید.';
            }).finally(function () {
                setBusy(button, false);
                button.disabled = supplementaryFiles.length < 1 || remainingImageSlots < 1;
            });
        });

        function refreshRequestStatus() {
            if (!currentRequestId || !currentRequestToken) { return; }
            request('requests/' + currentRequestId + '/status', {
                headers: { 'X-ORIA-Request-Token': currentRequestToken }
            }).then(renderRequestStatus).catch(function () {
                root.querySelector('[data-request-status]').textContent = 'دریافت آخرین وضعیت موقتاً ممکن نشد. از لینک اختصاصی خود دوباره وارد شوید و تلاش کنید.';
            });
        }

        function restoreSavedRequest() {
            var match = window.location.hash.match(/^#oria-request=(\d+)\.([a-f0-9]{64})$/i);
            if (!match) { return; }
            currentRequestId = Number(match[1]);
            currentRequestToken = match[2].toLowerCase();
            if (!currentRequestId) { return; }

            root.querySelector('[data-request-id]').textContent = '#' + currentRequestId;
            setStage('success');
            updateCustomerPortal();
            root.querySelector('[data-analysis-state]').textContent = 'در حال دریافت وضعیت درخواست و گزارش ارزیابی...';
            refreshRequestStatus();
            reportPollAttempts = 0;
            checkAnalysisReport(false);
        }

        root.querySelector('[data-refresh-status]').addEventListener('click', function () {
            root.querySelector('[data-request-status]').textContent = 'در حال به‌روزرسانی وضعیت...';
            refreshRequestStatus();
        });

        root.querySelector('[data-copy-tracking]').addEventListener('click', function () {
            var field = root.querySelector('[data-tracking-url]');
            var feedback = root.querySelector('[data-tracking-feedback]');
            field.focus();
            field.select();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(field.value).then(function () {
                    feedback.textContent = 'لینک پیگیری کپی شد. آن را در جای امنی ذخیره کنید.';
                }).catch(function () {
                    feedback.textContent = 'لینک انتخاب شد؛ آن را کپی کنید.';
                });
            } else {
                var copied = false;
                try { copied = document.execCommand('copy'); } catch (error) { copied = false; }
                feedback.textContent = copied ? 'لینک پیگیری کپی شد.' : 'لینک انتخاب شد؛ آن را کپی کنید.';
            }
        });

        root.querySelector('[data-share-tracking]').addEventListener('click', function () {
            var url = root.querySelector('[data-tracking-url]').value;
            if (navigator.share) {
                navigator.share({ title: 'پیگیری درخواست آرتالند', text: 'لینک اختصاصی پیگیری درخواست بازسازی دفتر', url: url })
                    .catch(function () {});
            } else {
                root.querySelector('[data-copy-tracking]').click();
            }
        });

        root.querySelector('[data-followup-submit]').addEventListener('click', function () {
            var message = root.querySelector('[name="customer_message"]').value.trim();
            var callbackWindow = root.querySelector('[name="callback_window"]').value;
            var feedback = root.querySelector('[data-followup-feedback]');
            if (!message && !callbackWindow) {
                feedback.textContent = 'پیام خود را بنویسید یا زمان مناسب تماس را انتخاب کنید.';
                return;
            }
            var button = root.querySelector('[data-followup-submit]');
            setBusy(button, true, 'در حال ارسال...');
            request('requests/' + currentRequestId + '/followups', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-ORIA-Request-Token': currentRequestToken
                },
                body: JSON.stringify({ message: message, callback_window: callbackWindow })
            }).then(function (data) {
                feedback.textContent = data.message || 'پیام شما ثبت شد.';
                root.querySelector('[name="customer_message"]').value = '';
                root.querySelector('[name="callback_window"]').value = '';
            }).catch(function (error) {
                feedback.textContent = error.message || 'ارسال پیام انجام نشد. دوباره تلاش کنید.';
            }).finally(function () {
                setBusy(button, false);
            });
        });

        root.querySelector('[data-check-report]').addEventListener('click', function () {
            reportPollAttempts = 0;
            checkAnalysisReport(true);
        });

        root.querySelector('[data-print-report]').addEventListener('click', function () {
            window.print();
        });

        function collectFormData() {
            var values = {};
            dynamicFields.querySelectorAll('[name]').forEach(function (control) {
                if (control.type === 'checkbox') {
                    values[control.name] = control.checked ? 1 : 0;
                } else {
                    values[control.name] = control.value.trim();
                }
            });
            return values;
        }

        submitButton.addEventListener('click', function () {
            clearAlert(root);
            if (!phoneVerified || !verificationToken) {
                showAlert(root, 'ابتدا شماره موبایل را تأیید کنید.', 'is-error');
                setStage('contact');
                return;
            }

            var requiredInvalid = Array.prototype.find.call(
                dynamicFields.querySelectorAll('input,select,textarea'),
                function (control) { return !control.checkValidity(); }
            );
            if (requiredInvalid) {
                requiredInvalid.reportValidity();
                return;
            }

            if (!selectedFiles.length) {
                showAlert(root, 'حداقل یک تصویر از دفتر کار بارگذاری کنید.', 'is-error');
                return;
            }

            var privacy = root.querySelector('[name="privacy_consent"]');
            if (!privacy.checked) {
                privacy.reportValidity();
                return;
            }

            var formData = new FormData();
            formData.append('full_name', root.querySelector('[name="full_name"]').value.trim());
            formData.append('phone', phoneValue());
            formData.append('verification_token', verificationToken);
            formData.append('company_name', root.querySelector('[name="company_name"]').value.trim());
            formData.append('job_title', root.querySelector('[name="job_title"]').value.trim());
            formData.append('form_data', JSON.stringify(collectFormData()));
            formData.append('preferences', JSON.stringify({
                budget_range: root.querySelector('[name="budget_range"]').value,
                preferred_style: root.querySelector('[name="preferred_style"]').value,
                renovation_level: root.querySelector('[name="renovation_level"]').value,
                preferred_start: root.querySelector('[name="preferred_start"]').value
            }));
            formData.append('privacy_consent', '1');
            formData.append('ai_processing_consent', root.querySelector('[name="ai_processing_consent"]').checked ? '1' : '0');
            selectedFiles.forEach(function (file, index) {
                formData.append('images[' + index + ']', file, file.name);
            });

            setBusy(submitButton, true, 'در حال ثبت درخواست...');
            request('requests', { method: 'POST', body: formData }).then(function (data) {
                currentRequestId = Number(data.request_id || 0);
                currentRequestToken = String(data.request_token || '');
                root.querySelector('[data-request-id]').textContent = '#' + currentRequestId;
                setStage('success');
                updateCustomerPortal();
                refreshRequestStatus();

                var analysisState = root.querySelector('[data-analysis-state]');
                var aiConsentGiven = root.querySelector('[name="ai_processing_consent"]').checked;
                if (!aiConsentGiven || data.analysis_status === 'not_consented') {
                    analysisState.textContent = 'درخواست ثبت شد. چون اجازه ارسال تصاویر برای تحلیل خودکار داده نشده، کارشناسان آرتالند درخواست را از مسیر مشاوره پیگیری می‌کنند.';
                } else {
                    analysisState.textContent = 'درخواست ثبت شد. تصاویر شما برای تحلیل اولیه در صف قرار گرفته‌اند...';
                    checkAnalysisReport(false);
                }
            }).catch(function (error) {
                showAlert(root, error.message, 'is-error');
            }).finally(function () {
                setBusy(submitButton, false);
            });
        });

        loadFormConfig();
        restoreSavedRequest();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.oria-app').forEach(init);
    });
}());
