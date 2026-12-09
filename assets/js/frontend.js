(function () {
    'use strict';

    var cfg = window.ORIA_FRONTEND || {};
    var rest = String(cfg.restUrl || '').replace(/\/?$/, '/');
    var projectTypes = ['office', 'administrative_building', 'residential_apartment'];
    var projectTypeLabels = {
        office: 'دفتر کار و فضای شرکتی',
        administrative_building: 'ساختمان اداری',
        residential_apartment: 'آپارتمان مسکونی'
    };
    var substeps = ['property', 'needs', 'preferences', 'upload'];
    var substepLabels = {
        property: 'مشخصات ملک و نوع پروژه',
        needs: 'نیازها و محدوده بازسازی',
        preferences: 'سبک، بودجه و توضیحات',
        upload: 'تصاویر و ثبت درخواست'
    };

    function request(path, options) {
        options = options || {};
        options.credentials = 'same-origin';
        options.cache = 'no-store';
        options.headers = options.headers || {};
        options.headers['Cache-Control'] = 'no-cache, no-store, must-revalidate';
        options.headers['Pragma'] = 'no-cache';
        return fetch(rest + path.replace(/^\//, ''), options).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var error = new Error(data.message || (cfg.texts && cfg.texts.networkError) || 'خطا در ارتباط با سرور');
                    error.status = response.status;
                    error.code = data.code || '';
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

    function parseOption(option, type) {
        var parts = String(option).split('|');
        if (type === 'image_select' || type === 'image_multi_select') {
            return {
                label: (parts[0] || '').trim(),
                value: (parts[1] || parts[0] || '').trim(),
                image: (parts[2] || '').trim()
            };
        }
        if (parts.length > 1) {
            return { label: parts[0].trim(), value: parts[1].trim(), image: '' };
        }
        return { label: String(option), value: String(option), image: '' };
    }

    function renderField(field) {
        var type = field.type || 'text';
        if (type === 'image_select' || type === 'image_multi_select') {
            var visual = el('div', 'oria-visual-field');
            visual.dataset.required = field.required ? '1' : '0';
            var multiVisual = type === 'image_multi_select';
            var visualTitle = el('span', 'oria-visual-field-title');
            visualTitle.textContent = field.label || field.key;
            if (field.required) { visualTitle.appendChild(el('i', '', '*')); }
            visual.appendChild(visualTitle);
            var options = el('div', 'oria-visual-options');
            (field.options || []).forEach(function (rawOption, index) {
                var option = parseOption(rawOption, type);
                if (!option.value) { return; }
                var label = el('label', 'oria-visual-option');
                var radio = document.createElement('input');
                radio.type = multiVisual ? 'checkbox' : 'radio';
                radio.className = multiVisual ? 'oria-image-choice-check' : '';
                radio.name = field.key;
                radio.value = option.value;
                radio.required = !multiVisual && !!field.required;
                radio.setAttribute('aria-label', option.label);
                label.appendChild(radio);
                if (option.image) {
                    var image = el('img');
                    image.src = option.image;
                    image.alt = option.label;
                    image.loading = 'lazy';
                    image.decoding = 'async';
                    image.addEventListener('error', function () {
                        image.hidden = true;
                        var fallback = el('span', 'oria-visual-option-placeholder', 'تصویر در دسترس نیست');
                        label.insertBefore(fallback, title);
                    }, { once: true });
                    label.appendChild(image);
                } else {
                    label.appendChild(el('span', 'oria-visual-option-placeholder', 'تصویر موجود نیست'));
                }
                var title = el('strong', '', option.label);
                label.appendChild(title);
                label.appendChild(el('small', '', 'انتخاب این گزینه'));
                options.appendChild(label);
            });
            visual.appendChild(options);
            return visual;
        }

        var wrapper = el('label', 'oria-field');
        var title = el('span');
        title.appendChild(document.createTextNode(field.label || field.key));
        if (field.required) { title.appendChild(el('i', '', '*')); }
        wrapper.appendChild(title);

        var control;
        if (type === 'textarea') {
            control = el('textarea');
            control.rows = 3;
        } else if (type === 'select') {
            control = el('select');
            var empty = el('option', '', 'انتخاب کنید');
            empty.value = '';
            control.appendChild(empty);
            (field.options || []).forEach(function (rawOption) {
                var option = parseOption(rawOption, type);
                var item = el('option', '', option.label);
                item.value = option.value;
                control.appendChild(item);
            });
        } else if (type === 'checkbox') {
            control = document.createElement('input');
            control.type = 'checkbox';
            control.className = 'oria-checkbox-control';
            control.name = field.key;
            control.required = !!field.required;
            var checkWrap = el('span', 'oria-inline-check');
            checkWrap.appendChild(control);
            checkWrap.appendChild(document.createTextNode(' بله'));
            wrapper.appendChild(checkWrap);
            return wrapper;
        } else {
            control = el('input');
            control.type = ['number', 'email', 'tel'].indexOf(type) !== -1 ? type : 'text';
            if (type === 'number') {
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

    function renderReportSection(parent, title, items, className) {
        if (!Array.isArray(items) || !items.length) { return; }
        var section = el('section', 'oria-report-section ' + (className || ''));
        section.appendChild(el('h5', '', title));
        var list = el('ul');
        items.forEach(function (item) {
            if (typeof item === 'string' && item.trim()) { list.appendChild(el('li', '', item)); }
        });
        if (list.children.length) { section.appendChild(list); parent.appendChild(section); }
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
        var fileInput = root.querySelector('[data-image-input]');
        var preview = root.querySelector('[data-image-preview]');
        var challengeToken = '';
        var verificationToken = '';
        var selectedFiles = [];
        var phoneVerified = false;
        var resendTimer = null;
        var reportPollTimer = null;
        var reportPollAttempts = 0;
        var analysisMinimumWaitUntil = 0;
        var pendingAnalysisReport = null;
        var analysisMessageTimer = null;
        var analysisMessageIndex = 0;
        var reportPollInFlight = false;
        var assessmentStartedAt = 0;
        var currentRequestId = 0;
        var currentRequestToken = '';
        var formFields = [];
        var selectedProjectType = '';
        var currentSubstep = 'property';

        root.querySelectorAll('.oria-property-image img').forEach(function (image) {
            image.addEventListener('error', function () {
                var holder = image.parentNode;
                if (!holder || holder.querySelector('.oria-photo-fallback')) { return; }
                image.hidden = true;
                holder.classList.add('has-photo-fallback');
                holder.appendChild(el('span', 'oria-photo-fallback', 'تصویر نمونه در دسترس نیست'));
            }, { once: true });
        });

        function phoneValue() {
            return root.querySelector('[name="phone"]').value.trim();
        }

        function allValues() {
            var values = {};
            ['contact', 'property', 'needs', 'preferences', 'extra'].forEach(function (section) {
                var container = root.querySelector('[data-fields="' + section + '"]');
                if (!container) { return; }
                container.querySelectorAll('[name]').forEach(function (control) {
                    if (control.type === 'radio') {
                        if (control.checked) { values[control.name] = control.value; }
                    } else if (control.type === 'checkbox' && control.classList.contains('oria-image-choice-check')) {
                        if (!Array.isArray(values[control.name])) { values[control.name] = []; }
                        if (control.checked) { values[control.name].push(control.value); }
                    } else if (control.type === 'checkbox') {
                        values[control.name] = control.checked ? 1 : 0;
                    } else {
                        values[control.name] = control.value.trim();
                    }
                });
            });
            return values;
        }

        function fieldsFor(section) {
            return formFields.filter(function (field) {
                var fieldSection = field.section || 'property';
                var scope = Array.isArray(field.project_types) && field.project_types.length ? field.project_types : ['all'];
                var projectMatches = scope.indexOf('all') !== -1 || !selectedProjectType || scope.indexOf(selectedProjectType) !== -1;
                return fieldSection === section && projectMatches;
            });
        }

        function renderFields() {
            ['contact', 'property', 'needs', 'preferences', 'extra'].forEach(function (section) {
                var container = root.querySelector('[data-fields="' + section + '"]');
                if (!container) { return; }
                container.innerHTML = '';
                var relevant = fieldsFor(section);
                relevant.forEach(function (field) { container.appendChild(renderField(field)); });
                if (section === 'property' && !selectedProjectType) {
                    container.appendChild(el('p', 'oria-field-hint oria-grid-span', 'ابتدا نوع پروژه را از کارت‌های بالا انتخاب کنید.'));
                }
            });
        }

        function setProgress(stage, substep) {
            var progress = stage === 'contact' ? 1 : (stage === 'success' ? 5 : substeps.indexOf(substep) + 2);
            root.querySelectorAll('[data-progress]').forEach(function (item) {
                var number = Number(item.dataset.progress);
                item.classList.toggle('is-active', number === progress);
                item.classList.toggle('is-complete', number < progress);
            });
            root.querySelector('[data-step-counter]').textContent = 'مرحله ' + progress + ' از ۵';
            root.querySelector('[data-step-caption]').textContent = stage === 'contact'
                ? 'اطلاعات تماس و تأیید موبایل'
                : (stage === 'success' ? 'ثبت و ارزیابی پروژه' : substepLabels[substep]);
        }

        function setStage(stage) {
            contactStage.hidden = stage !== 'contact';
            projectStage.hidden = stage !== 'project';
            successStage.hidden = stage !== 'success';
            if (stage === 'contact') { setProgress('contact'); }
            if (stage === 'success') { setProgress('success'); }
            clearAlert(root);
        }

        function setSubstep(name) {
            currentSubstep = name;
            root.querySelectorAll('[data-substep]').forEach(function (item) {
                item.hidden = item.getAttribute('data-substep') !== name;
            });
            setProgress('project', name);
            clearAlert(root);
            var first = root.querySelector('[data-substep="' + name + '"] input:not([type="file"]), [data-substep="' + name + '"] select, [data-substep="' + name + '"] textarea');
            if (first) { window.setTimeout(function () { first.focus({ preventScroll: true }); }, 30); }
        }

        function loadFormConfig() {
            return request('form-config').then(function (data) {
                if (!data.form_enabled) {
                    showAlert(root, 'ثبت درخواست در حال حاضر غیرفعال است.', 'is-error');
                    sendButton.disabled = true;
                    return;
                }
                formFields = Array.isArray(data.fields) ? data.fields : [];
                renderFields();
            }).catch(function (error) {
                showAlert(root, error.message, 'is-error');
            });
        }

        function startResendCountdown(seconds) {
            if (resendTimer) { window.clearInterval(resendTimer); resendTimer = null; }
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

        function validateContainer(container) {
            if (!container) { return true; }
            var invalid = Array.prototype.find.call(container.querySelectorAll('input,select,textarea'), function (control) {
                if (control.disabled || control.type === 'file' || control.type === 'hidden') { return false; }
                return !control.checkValidity();
            });
            if (invalid) {
                invalid.reportValidity();
                return false;
            }
            var requiredImages = Array.prototype.find.call(container.querySelectorAll('.oria-visual-field[data-required="1"]'), function (field) {
                var checks = field.querySelectorAll('.oria-image-choice-check');
                return checks.length && !Array.prototype.some.call(checks, function (check) { return check.checked; });
            });
            if (requiredImages) {
                showAlert(root, 'برای «' + requiredImages.querySelector('.oria-visual-field-title').textContent + '» حداقل یک گزینه انتخاب کنید.', 'is-error');
                requiredImages.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
            return true;
        }

        function validateContact() {
            var name = root.querySelector('[name="full_name"]');
            var phone = root.querySelector('[name="phone"]');
            if (!name.reportValidity() || !phone.reportValidity()) { return false; }
            return validateContainer(root.querySelector('[data-fields="contact"]'));
        }

        function sendOtp(button, validate) {
            clearAlert(root);
            if (validate && !validateContact()) { return; }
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
                root.querySelector('[name="otp_code"]').focus();
                startResendCountdown(data.resend_after || 60);
                showAlert(root, data.message || 'کد تأیید ارسال شد.', 'is-success');
            }).catch(function (error) {
                if (button === resendButton) { startResendCountdown(30); }
                showAlert(root, error.message, 'is-error');
            }).finally(function () {
                setBusy(button, false);
                if (button === resendButton && resendTimer) { resendButton.disabled = true; }
            });
        }

        sendButton.addEventListener('click', function () { sendOtp(sendButton, true); });
        resendButton.addEventListener('click', function () {
            if (!resendButton.disabled) { sendOtp(resendButton, false); }
        });

        verifyButton.addEventListener('click', function () {
            clearAlert(root);
            var code = root.querySelector('[name="otp_code"]');
            var normalized = code.value.replace(/[۰-۹٠-٩]/g, function (digit) {
                var persian = '۰۱۲۳۴۵۶۷۸۹';
                var arabic = '٠١٢٣٤٥٦٧٨٩';
                var index = persian.indexOf(digit);
                if (index !== -1) { return String(index); }
                index = arabic.indexOf(digit);
                return index !== -1 ? String(index) : digit;
            });
            if (!/^\d{6}$/.test(normalized)) {
                showAlert(root, 'کد تأیید شش‌رقمی را وارد کنید.', 'is-error');
                return;
            }
            setBusy(verifyButton, true, 'در حال بررسی...');
            request('otp/verify', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ phone: phoneValue(), code: normalized, challenge_token: challengeToken })
            }).then(function (data) {
                verificationToken = data.verification_token || '';
                if (!verificationToken) { throw new Error('تأیید شماره کامل نشد.'); }
                phoneVerified = true;
                if (resendTimer) { window.clearInterval(resendTimer); resendTimer = null; }
                resendButton.hidden = true;
                setStage('project');
                setSubstep('property');
                showAlert(root, 'شماره موبایل تأیید شد. نوع ملک را انتخاب کنید.', 'is-success');
            }).catch(function (error) {
                showAlert(root, error.message, 'is-error');
            }).finally(function () { setBusy(verifyButton, false); });
        });

        root.querySelectorAll('[name="project_type"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                selectedProjectType = radio.value;
                renderFields();
                var cards = root.querySelectorAll('.oria-property-card');
                cards.forEach(function (card) {
                    var input = card.querySelector('input[name="project_type"]');
                    card.classList.toggle('is-selected', !!input && input.checked);
                });
                clearAlert(root);
            });
        });

        function setSubstepAndValidate(next, current) {
            if (current === 'property') {
                if (!selectedProjectType) {
                    showAlert(root, 'لطفاً نوع ملک را انتخاب کنید.', 'is-error');
                    return;
                }
            }
            if (current === 'property' && !validateContainer(root.querySelector('[data-fields="property"]'))) { return; }
            if (current === 'needs' && !validateContainer(root.querySelector('[data-fields="needs"]'))) { return; }
            if (current === 'preferences') {
                if (!validateContainer(root.querySelector('[data-fields="preferences"]')) ||
                    !validateContainer(root.querySelector('[data-fields="extra"]'))) { return; }
            }
            setSubstep(next);
        }

        root.querySelectorAll('[data-next-substep]').forEach(function (button) {
            button.addEventListener('click', function () {
                var next = button.getAttribute('data-next-substep');
                setSubstepAndValidate(next, currentSubstep);
            });
        });
        root.querySelectorAll('[data-prev-substep]').forEach(function (button) {
            button.addEventListener('click', function () {
                setSubstep(button.getAttribute('data-prev-substep'));
            });
        });

        root.querySelectorAll('[data-back-contact]').forEach(function (button) {
            button.addEventListener('click', function () {
                setStage('contact');
                sendButton.hidden = false;
                resendButton.hidden = true;
                otpPanel.hidden = true;
                if (resendTimer) { window.clearInterval(resendTimer); resendTimer = null; }
                verificationToken = '';
                challengeToken = '';
                phoneVerified = false;
                showAlert(root, 'برای ادامه دوباره شماره موبایل را تأیید کنید.', 'is-error');
            });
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
                if (file.size > 0) { selectedFiles.push(file); }
            });
            fileInput.value = '';
            updatePreviews();
        });

        function renderCustomerReport(report) {
            stopAnalysisMessageRotation();
            var reportRoot = root.querySelector('[data-report-body]');
            reportRoot.innerHTML = '';

            var summary = el('section', 'oria-report-summary');
            summary.appendChild(el('span', 'oria-report-eyebrow', 'خلاصه ارزیابی'));
            summary.appendChild(el('p', '', report.summary || ''));
            summary.appendChild(el('small', '', 'نوع فضای پروژه: ' + (projectTypeLabels[selectedProjectType] || report.space_type || 'نامشخص')));
            reportRoot.appendChild(summary);

            renderReportSection(reportRoot, 'نقاط قوت قابل مشاهده', report.strengths, 'is-strength');
            renderReportSection(reportRoot, 'فرصت‌های بهبود', report.improvement_opportunities, 'is-improvement');

            var diagnosis = report.design_diagnosis || {};
            var diagnosisLabels = [
                ['layout', 'چیدمان و تناسب کاربری'],
                ['circulation', 'گردش و دسترسی'],
                ['lighting', 'نورپردازی'],
                ['materials', 'متریال، رنگ و بافت'],
                ['furniture_storage', 'مبلمان و ذخیره‌سازی'],
                ['accessibility', 'راحتی و دسترس‌پذیری']
            ];
            var diagnosisCards = diagnosisLabels.filter(function (item) { return diagnosis[item[0]]; });
            if (diagnosisCards.length) {
                var diagnosisSection = el('section', 'oria-report-section oria-report-diagnosis');
                diagnosisSection.appendChild(el('h5', '', 'تشخیص تخصصی طراحی'));
                var diagnosisGrid = el('div', 'oria-report-diagnosis-grid');
                diagnosisCards.forEach(function (item) {
                    var card = el('article', 'oria-report-detail-card');
                    card.appendChild(el('strong', '', item[1]));
                    card.appendChild(el('p', '', diagnosis[item[0]]));
                    diagnosisGrid.appendChild(card);
                });
                diagnosisSection.appendChild(diagnosisGrid);
                reportRoot.appendChild(diagnosisSection);
            }

            if (Array.isArray(report.zone_assessments) && report.zone_assessments.length) {
                var zonesSection = el('section', 'oria-report-section oria-report-zones');
                zonesSection.appendChild(el('h5', '', 'ارزیابی بخش‌به‌بخش فضا'));
                report.zone_assessments.forEach(function (item) {
                    var card = el('article', 'oria-zone-card');
                    card.appendChild(el('strong', '', item.area || 'بخش فضا'));
                    if (item.observed_state) { card.appendChild(el('p', 'oria-zone-observed', item.observed_state)); }
                    if (item.impact) { card.appendChild(el('p', '', 'اثر بر کاربری: ' + item.impact)); }
                    if (item.recommendation) { card.appendChild(el('p', 'oria-zone-recommendation', 'پیشنهاد: ' + item.recommendation)); }
                    zonesSection.appendChild(card);
                });
                reportRoot.appendChild(zonesSection);
            }

            if (Array.isArray(report.material_palette) && report.material_palette.length) {
                var paletteSection = el('section', 'oria-report-section oria-report-palette');
                paletteSection.appendChild(el('h5', '', 'پیشنهاد متریال و پالت رنگ'));
                var paletteGrid = el('div', 'oria-report-palette-grid');
                report.material_palette.forEach(function (item) {
                    var card = el('article', 'oria-report-detail-card');
                    card.appendChild(el('strong', '', item.element || 'عنصر طراحی'));
                    if (item.color_family) { card.appendChild(el('span', 'oria-palette-color', item.color_family)); }
                    if (item.material) { card.appendChild(el('p', '', item.material)); }
                    if (item.reason) { card.appendChild(el('small', '', item.reason)); }
                    paletteGrid.appendChild(card);
                });
                paletteSection.appendChild(paletteGrid);
                reportRoot.appendChild(paletteSection);
            }

            if (Array.isArray(report.execution_phases) && report.execution_phases.length) {
                var phasesSection = el('section', 'oria-report-section oria-report-phases');
                phasesSection.appendChild(el('h5', '', 'مسیر پیشنهادی اجرا'));
                var phasesList = el('div', 'oria-report-phases-list');
                report.execution_phases.forEach(function (item, index) {
                    var phase = el('article', 'oria-report-phase');
                    phase.appendChild(el('span', 'oria-phase-number', String(index + 1)));
                    var content = el('div', 'oria-phase-content');
                    content.appendChild(el('strong', '', item.phase || 'مرحله اجرایی'));
                    if (item.goal) { content.appendChild(el('p', '', item.goal)); }
                    if (Array.isArray(item.actions) && item.actions.length) {
                        var actionList = el('ul');
                        item.actions.forEach(function (action) { actionList.appendChild(el('li', '', action)); });
                        content.appendChild(actionList);
                    }
                    if (item.dependency) { content.appendChild(el('small', '', 'پیش‌نیاز: ' + item.dependency)); }
                    phase.appendChild(content);
                    phasesList.appendChild(phase);
                });
                phasesSection.appendChild(phasesList);
                reportRoot.appendChild(phasesSection);
            }

            if (Array.isArray(report.visual_observations) && report.visual_observations.length) {
                var observations = el('section', 'oria-report-section');
                observations.appendChild(el('h5', '', 'مشاهدات تصویری'));
                report.visual_observations.forEach(function (item) {
                    var card = el('article', 'oria-observation-card');
                    card.appendChild(el('strong', '', item.area || 'بخش فضا'));
                    card.appendChild(el('p', '', item.detail || ''));
                    var confidence = item.confidence === 'high' ? 'زیاد' : (item.confidence === 'medium' ? 'متوسط' : 'محدود');
                    card.appendChild(el('small', '', 'میزان اطمینان: ' + confidence));
                    observations.appendChild(card);
                });
                reportRoot.appendChild(observations);
            }

            if (Array.isArray(report.recommendations) && report.recommendations.length) {
                var section = el('section', 'oria-report-section');
                section.appendChild(el('h5', '', 'پیشنهادهای بهبود و بازسازی'));
                var grid = el('div', 'oria-recommendation-grid');
                report.recommendations.forEach(function (item) {
                    var card = el('article', 'oria-recommendation-card');
                    var top = el('div', 'oria-recommendation-top');
                    top.appendChild(el('strong', '', item.title || 'پیشنهاد'));
                    var priority = item.priority === 'high' ? 'اولویت بالا' : (item.priority === 'low' ? 'اولویت پایین' : 'اولویت متوسط');
                    top.appendChild(el('span', 'oria-priority ' + (item.priority || 'medium'), priority));
                    card.appendChild(top);
                    card.appendChild(el('p', '', item.detail || ''));
                    if (item.benefit) { card.appendChild(el('p', 'oria-recommendation-meta', 'اثر مورد انتظار: ' + item.benefit)); }
                    if (item.implementation) { card.appendChild(el('p', 'oria-recommendation-meta', 'روش اجرا: ' + item.implementation)); }
                    var effortLabels = { low: 'نیاز به تلاش کم', medium: 'تلاش متوسط', high: 'تلاش زیاد' };
                    var disruptionLabels = { low: 'اختلال کم حین اجرا', medium: 'اختلال متوسط', high: 'اختلال زیاد' };
                    if (item.effort || item.disruption) {
                        card.appendChild(el('small', 'oria-recommendation-meta', (effortLabels[item.effort] || '') + (item.effort && item.disruption ? ' · ' : '') + (disruptionLabels[item.disruption] || '')));
                    }
                    grid.appendChild(card);
                });
                section.appendChild(grid);
                reportRoot.appendChild(section);
            }

            renderReportSection(reportRoot, 'جهت‌گیری سبک و طراحی', report.style_direction);
            renderReportSection(reportRoot, 'اقدام‌های پیشنهادی بعدی', report.priority_actions);
            renderReportSection(reportRoot, 'پرسش‌های تکمیلی برای مشاوره', report.consultation_questions);
            renderReportSection(reportRoot, 'موارد نیازمند بررسی حضوری', report.on_site_checks);
            renderReportSection(reportRoot, 'محدودیت‌های تحلیل تصویری', report.limitations);

            var handoff = el('section', 'oria-report-handoff');
            handoff.appendChild(el('strong', '', 'ادامه مسیر طراحی'));
            handoff.appendChild(el('p', '', report.sales_handoff || 'برای تکمیل طراحی و برآورد، جلسه مشاوره و بازدید کارشناسی پیشنهاد می‌شود.'));
            reportRoot.appendChild(handoff);
            root.querySelector('[data-customer-report]').hidden = false;
            var waitPanel = root.querySelector('[data-analysis-wait]');
            if (waitPanel) { waitPanel.hidden = true; waitPanel.classList.remove('is-error'); }
            var contactPanel = root.querySelector('[data-customer-contact]');
            if (contactPanel) { contactPanel.hidden = false; }
            var retryButton = root.querySelector('[data-check-report]');
            if (retryButton) { retryButton.hidden = true; }
        }

        function stopAnalysisMessageRotation() {
            if (analysisMessageTimer) {
                window.clearInterval(analysisMessageTimer);
                analysisMessageTimer = null;
            }
        }

        function startAnalysisMessageRotation() {
            if (analysisMessageTimer) { return; }
            var messages = [
                'در حال دسته‌بندی مشخصات و اولویت‌های پروژه شما...',
                'تصاویر ارسالی از نظر چیدمان و کیفیت بصری بررسی می‌شوند...',
                'نورپردازی، رنگ‌ها و هماهنگی اجزای فضا در حال ارزیابی است...',
                'پیشنهادهای متناسب با نوع ملک و سطح بازسازی در حال تدوین است...'
            ];
            analysisMessageTimer = window.setInterval(function () {
                var state = root.querySelector('[data-analysis-state]');
                var waitPanel = root.querySelector('[data-analysis-wait]');
                if (!state || !waitPanel || waitPanel.hidden || waitPanel.classList.contains('is-error')) {
                    stopAnalysisMessageRotation();
                    return;
                }
                state.textContent = messages[analysisMessageIndex % messages.length];
                analysisMessageIndex += 1;
            }, 3600);
        }

        function setAnalysisWaitMessage(message, isError) {
            var waitPanel = root.querySelector('[data-analysis-wait]');
            var state = root.querySelector('[data-analysis-state]');
            if (waitPanel) {
                waitPanel.hidden = false;
                waitPanel.classList.toggle('is-error', !!isError);
            }
            if (state) { state.textContent = message; }
            if (isError) {
                stopAnalysisMessageRotation();
            } else {
                startAnalysisMessageRotation();
            }
        }

        function stopReportPolling() {
            if (reportPollTimer) { window.clearTimeout(reportPollTimer); reportPollTimer = null; }
        }

        function scheduleReportCheck(delay) {
            stopReportPolling();
            reportPollTimer = window.setTimeout(function () {
                checkAnalysisReport(false);
            }, delay);
        }

        function showReportRetry(message) {
            stopReportPolling();
            setAnalysisWaitMessage(message, true);
            var button = root.querySelector('[data-check-report]');
            button.hidden = false;
            button.disabled = false;
            button.textContent = 'دریافت دوباره گزارش';
        }

        function checkAnalysisReport(manual) {
            if (!currentRequestId || !currentRequestToken || reportPollInFlight) { return; }
            var checkButton = root.querySelector('[data-check-report]');
            if (manual) {
                reportPollAttempts = 0;
                assessmentStartedAt = 0;
                checkButton.disabled = true;
                checkButton.textContent = 'در حال دریافت گزارش...';
            }

            reportPollInFlight = true;
            root.querySelector('[data-customer-report]').hidden = true;
            var contactPanel = root.querySelector('[data-customer-contact]');
            if (contactPanel) { contactPanel.hidden = true; }
            setAnalysisWaitMessage('در حال بررسی داده‌ها و تصاویر پروژه شما...', false);

            request('requests/' + currentRequestId + '/report', {
                headers: { 'X-ORIA-Request-Token': currentRequestToken }
            }).then(function (data) {
                if (data && data.report && typeof data.report === 'object') {
                    stopReportPolling();
                    checkButton.hidden = true;
                    var elapsed = assessmentStartedAt ? (Date.now() - assessmentStartedAt) : 15000;
                    var remaining = Math.max(0, 15000 - elapsed);

                    if (remaining > 0) {
                        setAnalysisWaitMessage('تحلیل پروژه کامل شده است؛ گزارش اختصاصی شما در حال آماده‌سازی برای نمایش است...', false);
                        stopAnalysisMessageRotation();
                        window.setTimeout(function () {
                            assessmentStartedAt = 0;
                            renderCustomerReport(data.report);
                        }, remaining);
                    } else {
                        assessmentStartedAt = 0;
                        renderCustomerReport(data.report);
                    }
                    return;
                }

                var status = String((data && (data.analysis_status || data.status)) || 'queued').toLowerCase();
                if (status === 'not_started' || status === 'submitted' || status === 'pending' || status === 'unknown') {
                    status = 'queued';
                }

                if (status === 'failed' || status === 'awaiting_manual' || status === 'awaiting_configuration' || status === 'not_consented') {
                    var errors = {
                        failed: 'در ساخت گزارش خودکار وقفه‌ای رخ داده است. درخواست و تصاویر شما محفوظ‌اند؛ با دریافت دوباره گزارش تلاش کنید یا با مشاور آرتالند در ارتباط باشید.',
                        awaiting_manual: 'اطلاعات پروژه ثبت شده و برای بررسی کارشناسی آرتالند آماده است.',
                        awaiting_configuration: 'درخواست شما ثبت شده است؛ سرویس تحلیل هوشمند هنوز در تنظیمات سایت آماده نیست.',
                        not_consented: 'برای این درخواست گزارش هوشمند ثبت نشده است. کارشناسان آرتالند می‌توانند درخواست شما را بررسی کنند.'
                    };
                    showReportRetry(errors[status] || errors.failed);
                    return;
                }

                if (status === 'completed' || status === 'report_unavailable') {
                    reportPollAttempts += 1;
                    if (reportPollAttempts <= 20) {
                        setAnalysisWaitMessage('ارزیابی تکمیل شده است؛ در حال آماده‌سازی نسخه قابل نمایش گزارش شما...', false);
                        scheduleReportCheck(1500);
                    } else {
                        showReportRetry('ارزیابی در سرور تکمیل شده، اما دریافت محتوای گزارش با مشکل روبه‌رو است. اطلاعات پروژه محفوظ است؛ دوباره برای دریافت گزارش تلاش کنید.');
                    }
                    return;
                }

                var messages = {
                    queued: 'در حال آماده‌سازی اطلاعات و تصاویر پروژه برای ارزیابی تخصصی...',
                    processing: 'در حال تجزیه و تحلیل تصاویر، چیدمان، نورپردازی و متریال فضای شما...',
                    retrying: 'در حال اتصال مجدد به موتور تحلیل هستیم؛ اطلاعات پروژه شما محفوظ است.'
                };
                setAnalysisWaitMessage(messages[status] || messages.queued, false);

                reportPollAttempts += 1;
                if (reportPollAttempts <= 80) {
                    scheduleReportCheck(1500);
                } else {
                    showReportRetry('تحلیل پروژه بیشتر از زمان معمول طول کشیده است. درخواست شما محفوظ است؛ برای بررسی دوباره گزارش دکمه زیر را بزنید.');
                }
            }).catch(function () {
                reportPollAttempts += 1;
                if (reportPollAttempts <= 80) {
                    setAnalysisWaitMessage('ارتباط با سرویس گزارش موقتاً ناپایدار است؛ در حال تلاش دوباره برای دریافت نتیجه...', false);
                    scheduleReportCheck(2000);
                } else {
                    showReportRetry('در دریافت گزارش وقفه‌ای رخ داده است. اطلاعات پروژه شما ثبت شده و از بین نرفته است؛ دوباره تلاش کنید.');
                }
            }).finally(function () {
                reportPollInFlight = false;
                if (manual) { checkButton.disabled = false; }
            });
        }

        function updateTrackingLink() {
            if (!currentRequestId || !currentRequestToken) { return; }
            var base = window.location.href.split('#')[0];
            var trackingUrl = base + '#oria-request=' + currentRequestId + '.' + currentRequestToken;
            var panel = root.querySelector('[data-tracking-panel]');
            var field = root.querySelector('[data-tracking-url]');
            var openLink = root.querySelector('[data-open-report]');
            if (field) { field.value = trackingUrl; }
            if (openLink) { openLink.href = trackingUrl; }
            if (panel) { panel.hidden = false; }
            if (window.history && window.history.replaceState && window.location.hash !== '#oria-request=' + currentRequestId + '.' + currentRequestToken) {
                window.history.replaceState(null, document.title, trackingUrl);
            }
        }

        function rememberRequestInUrl() {
            updateTrackingLink();
        }

        function restoreSavedRequest() {
            var match = window.location.hash.match(/^#oria-request=(\d+)\.([a-f0-9]{64})$/i);
            if (!match) { return; }
            currentRequestId = Number(match[1]);
            currentRequestToken = match[2].toLowerCase();
            if (!currentRequestId) { return; }
            root.querySelector('[data-request-id]').textContent = '#' + currentRequestId;
            setStage('success');
            updateTrackingLink();
            assessmentStartedAt = 0;
            reportPollAttempts = 0;
            setAnalysisWaitMessage('در حال بازیابی گزارش ثبت‌شده پروژه شما...', false);
            checkAnalysisReport(false);
        }

        root.querySelector('[data-check-report]').addEventListener('click', function () {
            reportPollAttempts = 0;
            checkAnalysisReport(true);
        });

        root.querySelector('[data-copy-tracking]').addEventListener('click', function () {
            var field = root.querySelector('[data-tracking-url]');
            var feedback = root.querySelector('[data-tracking-feedback]');
            if (!field || !field.value) { return; }
            field.focus();
            field.select();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(field.value).then(function () {
                    feedback.textContent = 'لینک اختصاصی کپی شد. آن را در جای امنی ذخیره کنید.';
                }).catch(function () {
                    feedback.textContent = 'لینک انتخاب شد؛ آن را کپی کنید.';
                });
            } else {
                var copied = false;
                try { copied = document.execCommand('copy'); } catch (error) { copied = false; }
                feedback.textContent = copied ? 'لینک اختصاصی کپی شد.' : 'لینک انتخاب شد؛ آن را کپی کنید.';
            }
        });
        root.querySelector('[data-print-report]').addEventListener('click', function () { window.print(); });

        function submitRequest() {
            clearAlert(root);
            if (!phoneVerified || !verificationToken) {
                showAlert(root, 'ابتدا شماره موبایل را تأیید کنید.', 'is-error');
                setStage('contact');
                return;
            }
            if (!selectedProjectType) {
                setSubstep('property');
                showAlert(root, 'نوع ملک را انتخاب کنید.', 'is-error');
                return;
            }
            if (!validateContainer(root.querySelector('[data-fields="property"]')) ||
                !validateContainer(root.querySelector('[data-fields="needs"]')) ||
                !validateContainer(root.querySelector('[data-fields="preferences"]')) ||
                !validateContainer(root.querySelector('[data-fields="extra"]'))) { return; }
            if (!selectedFiles.length) {
                showAlert(root, 'برای ارزیابی اولیه حداقل یک تصویر از پروژه بارگذاری کنید.', 'is-error');
                return;
            }
            var privacy = root.querySelector('[name="privacy_consent"]');
            if (!privacy.checked) {
                privacy.reportValidity();
                return;
            }

            var values = allValues();
            var formData = new FormData();
            formData.append('full_name', root.querySelector('[name="full_name"]').value.trim());
            formData.append('phone', phoneValue());
            formData.append('verification_token', verificationToken);
            formData.append('company_name', values.company_name || '');
            formData.append('job_title', values.job_title || '');
            formData.append('project_type', selectedProjectType);
            formData.append('form_data', JSON.stringify(values));
            formData.append('preferences', JSON.stringify({
                budget_range: values.budget_range || '',
                preferred_style: values.preferred_style || '',
                renovation_level: values.renovation_level || '',
                preferred_start: values.preferred_start || '',
                project_goal: values.project_goal || ''
            }));
            formData.append('privacy_consent', '1');
            
            selectedFiles.forEach(function (file, index) {
                formData.append('images[' + index + ']', file, file.name);
            });

            setBusy(submitButton, true, 'در حال ثبت درخواست...');
            request('requests', { method: 'POST', body: formData }).then(function (data) {
                currentRequestId = Number(data.request_id || 0);
                currentRequestToken = String(data.request_token || '');
                if (!currentRequestId || !/^[a-f0-9]{64}$/i.test(currentRequestToken)) {
                    throw new Error('درخواست ثبت شد اما لینک امن پیگیری از سرور دریافت نشد. با پشتیبانی تماس بگیرید.');
                }
                root.querySelector('[data-request-id]').textContent = '#' + currentRequestId;
                setStage('success');
                rememberRequestInUrl();
                var state = root.querySelector('[data-analysis-state]');
                assessmentStartedAt = Date.now();
                reportPollAttempts = 0;
                setAnalysisWaitMessage('در حال تجزیه و تحلیل داده‌های پروژه شما؛ گزارش اختصاصی تا آماده‌شدن کامل همین‌جا نمایش داده می‌شود.', false);
                checkAnalysisReport(false);
            }).catch(function (error) {
                showAlert(root, error.message, 'is-error');
            }).finally(function () { setBusy(submitButton, false); });
        }

        submitButton.addEventListener('click', submitRequest);

        loadFormConfig().then(function () { restoreSavedRequest(); });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.oria-app').forEach(init);
    });
}());
