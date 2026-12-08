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
                root.querySelector('[data-request-id]').textContent = '#' + data.request_id;
                setStage('success');
            }).catch(function (error) {
                showAlert(root, error.message, 'is-error');
            }).finally(function () {
                setBusy(submitButton, false);
            });
        });

        loadFormConfig();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.oria-app').forEach(init);
    });
}());
