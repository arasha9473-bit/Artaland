# Office Renovation AI

Standalone WordPress plugin for office renovation lead capture, customer management, private project images, pattern-only SMS verification, and AI-assisted visual assessments.

## Current release

**0.9.9 — Direct WebP photo delivery, resilient customer report retrieval, rotating analysis wait screen, and unified consultation settings**

### Included
- Standalone WordPress plugin bootstrap and versioned custom tables.
- Admin dashboard with separate Customers, Requests, and SMS Logs pages.
- Configurable form fields by section (contact, property, needs, preferences, extra notes) and property scope (office, administrative building, residential apartment): add, edit, enable/disable, delete, and reorder.
- Visual choice fields with local image cards; built-in property/space/style selections use bundled local photographic assets. Embedded WebP image data is delivered directly to image elements to avoid nested SVG/WebP rendering failures and external image dependencies. Option rows support label|value|image_url, and custom visual options accept only files packaged within assets/images; external image URLs are discarded.
- Form schema v7 migrates saved visual options to verified local photo assets; image-select and image-multi-select fields both receive direct local WebP image sources. Form administrators can only reference existing local files inside assets/images; remote image URLs are removed.
- A five-step customer wizard for office/workplace, administrative buildings, and residential apartments, with property-specific architecture questions and inline supplementary notes.
- Settings for general behavior, MelliPayamak, AI providers, and privacy.
- MelliPayamak REST adapter for approved pattern messages only.
- OTP send and verify routes with hashed OTPs, challenge tokens, one-time verification tokens, expiry, attempt limits, and basic rate limiting.
- Persian RTL multi-step frontend via shortcode `[office_renovation_assistant]`.
- Three-color theme (gold, black, royal green) with admin color controls.
- Request creation requires a verified mobile token, privacy consent, and 1–3 valid initial project images.
- Customers attach up to three initial project images inside the final wizard step; the current customer-facing flow does not show a separate supplemental-upload panel after submission.
- Private image storage with admin-only viewing and EXIF stripping when GD is available.
- Request detail screen with private image previews, human-readable project option labels, request status, analysis report, and activity history.
- Search and pagination for customer and request admin tables.
- Consent-gated vision analysis through GapGPT's OpenAI-compatible Chat Completions API (default model gpt-4o-mini), with optional legacy Groq/Gemini providers.
- Background analysis queue, bounded retry for temporary provider/network errors, run history, and manual rerun from the request detail page.
- Validated Persian Mixed report with visual observations, strengths, opportunities, recommendations, style direction, next steps, and site-visit questions.
- Secure customer report endpoint protected by a unique, unguessable per-request token; the customer receives a visible copyable tracking link after submission, can reopen the report page later, and can print/save the Mixed assessment as PDF.
- Public report responses are marked private/no-store; the endpoint finds the latest successful analysis report so later failed attempts cannot hide an already completed report.
- The customer-facing success screen includes the private tracking link and analysis result, and omits separate status, callback/follow-up, and supplemental image panels.
- Internal-only lead-priority score (never returned to customers) based on declared project size, budget range, renovation scope, preferred timing, and form completeness.
- Customer and request records are created transactionally.
- Optional pattern notification to customer after successful request registration.
- Optional pattern notification to one or more managers after successful request registration.
- Masked SMS delivery logs. OTP codes, rendered messages, and provider credentials are not logged.
- Public form configuration and request status endpoints.
- No ordinary SMS, promotional SMS, bulk SMS, voice, or AI-generated after-renovation images are implemented.


### 0.9.9 changes
- Replaced nested SVG-to-WebP image rendering with direct WebP data sources for both the three property cards and all configured visual choice fields.
- Added a form schema v7 migration that repairs saved image option paths and replaces the previously missing corridor image reference.
- Added image-load fallbacks so a failed asset does not leave an empty or broken image frame.
- Hardened customer report delivery by checking multiple completed analysis attempts and unwrapping common legacy/nested report payloads before normalization.
- Replaced the older contact-settings frontend injection with the single configurable consultant box in the plugin's own Settings tab; existing legacy contact values are migrated.
- Refined the customer wait screen with rotating analysis messages, a modern spinner, a 15-second minimum presentation for new submissions, and report rendering only after a valid result is received.

## Requirements

- WordPress 6.4+
- PHP 8.2+
- MySQL 5.7+ or MariaDB 10.4+


### 0.9.7 changes
- Corrected the PHP output for the three main project-type photo cards and fixed image parsing for multi-select fields.
- Consolidated submission consent into one required agreement to Artaland's terms and privacy policy; server-side request records keep analysis enabled after this agreement.
- Reworked customer-facing progress messages and status polling, including explicit handling for unknown, queued, failed, and completed-but-not-yet-retrievable report states.
- Expanded the AI assessment schema with design diagnosis, per-zone assessments, material palette, implementation phases, and richer recommendation details.
- Added checks so the request is not marked completed unless the completed report has been persisted successfully.

### 0.9.8 changes
- Replaced the shared photo-atlas crop approach with independent, bundled, per-section SVG photo assets that embed local WebP photography; property cards and single/multiple visual choices now resolve their own files.
- Added a premium rotating analysis-wait screen with a minimum 15-second presentation for new requests; it continues waiting when the server is still processing and switches to the report as soon as it becomes available.
- Relaxed report delivery validation so an otherwise valid summary is not discarded solely because optional recommendation arrays are empty, preventing some completed requests from appearing blank to customers.
- Added a configurable post-report consultation box. Administrators can configure its heading, message, and any number of telephone, WhatsApp, email, or consultation-page options from the plugin Settings > Consultant tab.

## Installation

Copy the repository directory into wp-content/plugins/office-renovation-ai/, activate Office Renovation AI, and configure the plugin settings.

Add the shortcode `[office_renovation_assistant]` to the page where customers should submit renovation requests. The shortcode loads the form assets only on pages where it is used.

## نمونه متن پترن‌های پیامک

در تب «پیامک و تأیید موبایل» نمونه‌های زیر نمایش داده می‌شوند. آن‌ها را به‌عنوان الگوی اولیه در پنل ملی پیامک ثبت و پس از تأیید، Body ID همان پترن را در افزونه وارد کنید. متن‌ها باید با قواعد جاری پنل و خط خدماتی شما تطبیق داده شوند:

- **OTP:** `کد تأیید آرتالند: {{code}}` — یک متغیر کد.
- **پیام مشتری:** مشتری گرامی {0}، درخواست بازسازی شما با شماره {1} در آرتالند ثبت شد. کارشناسان ما برای ادامه مراحل با شما در ارتباط خواهند بود. — متغیر {0} نام مشتری و {1} شماره درخواست است.
- **اعلان مدیر:** درخواست جدید از آرتالند؛ نام: {0}؛ موبایل: {1}؛ شماره درخواست: {2}. برای مشاهده جزئیات وارد پیشخوان شوید. — متغیرهای {0} نام مشتری، {1} موبایل و {2} شماره درخواست هستند.

## MelliPayamak pattern configuration

Open Settings → SMS / OTP and configure:
- MelliPayamak username and web-service password/API credential.
- Approved OTP pattern Body ID.
- Approved customer request-confirmation pattern Body ID and variable order.
- Approved manager-notification pattern Body ID, manager phone numbers, and variable order.
- The variable separator accepted by the approved patterns.

در متن پترن پنل ملی پیامک از متغیرهای ترتیبی {0}، {1} و {2} استفاده کنید. در فیلد «ترتیب متغیرها» در افزونه، نگاشت داخلی {{name}};{{request_id}} و {{name}};{{phone}};{{request_id}} باقی می‌ماند؛ این فیلد فقط ترتیب مقادیری را مشخص می‌کند که افزونه به Body ID می‌فرستد.

The plugin uses:
https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber

The REST request sends username, password, text, to, and bodyId. TLS certificate verification remains enabled. The plugin does not call the ordinary SMS endpoint or promotional/bulk endpoints.

For multi-variable patterns, configure the separator to match the exact convention accepted by your panel's approved template. The default is `;` (semicolon), matching the documented MelliPayamak pattern argument format. Change it only if MelliPayamak support confirms a different delimiter for your account/pattern. The official SDK documents the REST operation and parameters but does not define a universal separator for every template; verify the convention with the approved pattern in your account before enabling notifications.

### Test a pattern from WordPress Admin

After saving SMS settings, use the **آزمایش ارسال پترن** form on the same settings page. Enter a test mobile number, the approved Body ID, and the pattern values in exact order, separated using the configured delimiter. The action is admin-only, rate-limited, uses the same pattern-only API, and is recorded in SMS Logs as `manual_test`.

### Supported notification placeholders

- {{name}}
- {{phone}}
- {{request_id}}
- {{city}}
- {{area_sqm}}
- {{status}}

The OTP pattern receives one value: the six-digit code.

Credentials may be defined in wp-config.php to avoid storing them in the WordPress options table:

    define('ORIA_MELIPAYAMAK_USERNAME', 'your-username');
    define('ORIA_MELIPAYAMAK_PASSWORD', 'your-webservice-password');

Constants override credentials entered in the settings screen.

## Customer tracking link

After submission the customer receives a private link on the success screen. It contains the request number and a 256-bit random access token in the URL fragment; the token is not sent to the web server on ordinary page loads. The frontend uses it to fetch the report from the authenticated-by-token REST endpoint. The customer should save the link privately and avoid forwarding it to untrusted people. Administrators can also issue a replacement link from the request detail page for older requests; issuing a new link invalidates the previous token.

## GapGPT AI setup

The default AI provider is GapGPT. Set the GapGPT API key in Settings → AI, keep the model on gpt-4o-mini (or choose a model enabled for image input in your GapGPT account), and save. The plugin sends requests to https://api.gapgpt.app/v1/chat/completions with Authorization: Bearer, using OpenAI-compatible text and base64 image parts. The API key is server-side only; it is never localized to the browser. You may alternatively define ORIA_GAPGPT_API_KEY in wp-config.php.

Saving settings does not prove API access or account credit. A 401/403 can still indicate an invalid or restricted key, insufficient API wallet balance, model access restrictions, or an account limitation. Check the key and API wallet in GapGPT, and confirm the selected model supports image input. Never share your full API key in error reports.

## Public REST API

All routes use the namespace /wp-json/oria/v1/.

### Read public form configuration

GET /form-config

Returns enabled form fields, field types, sections, property-type scope, required flags, and select/image options.

### Send OTP

POST /otp/send

JSON body:

    {
      "phone": "09123456789"
    }

Returns a challenge_token and expiration/cooldown information. The code itself is only sent by the approved OTP pattern and is never returned by the API.

### Verify OTP

POST /otp/verify

JSON body:

    {
      "phone": "09123456789",
      "code": "123456",
      "challenge_token": "the-challenge-token-returned-by-send"
    }

Returns a one-time verification_token. The token expires for request-creation purposes after 30 minutes and can only be consumed once.

### Create a project request

POST /requests

Send the request as `multipart/form-data` so that the images are included. The fields `form_data` and `preferences` must contain JSON strings; attach one to three files using field names `images[0]`, `images[1]`, and `images[2]`.

Example JSON fields:

    {
      "full_name": "نام مشتری",
      "phone": "09123456789",
      "verification_token": "the-one-time-verification-token",
      "company_name": "نام شرکت",
      "job_title": "مدیر اداری",
      "project_type": "office",
      "form_data": {
        "city": "تهران",
        "area_sqm": 180,
        "building_age": "۱۰ تا ۲۰ سال",
        "project_goal": "بهبود فضای کارکنان"
      },
      "preferences": {
        "budget_range": "medium",
        "preferred_style": "modern",
        "renovation_level": "partial",
        "preferred_start": "within_3_months"
      },
      "privacy_consent": true,
      "ai_processing_consent": false
    }

Include project_type as office, administrative_building, or residential_apartment. The server validates enabled fields for the selected project type and every uploaded image. Allowed images are JPG, PNG, and WEBP, maximum 8 MB each. Images are stored under the WordPress uploads directory in `.oria-private`, with access controlled through the WordPress admin endpoint. Apache/IIS deny files are written automatically. For Nginx, explicitly deny direct requests to `/wp-content/uploads/.oria-private/` in the site configuration; the plugin's authenticated admin image endpoint remains available. The mobile verification token is consumed atomically with request/customer creation. The request endpoint sends configured customer and manager pattern notifications after the database transaction commits. SMS delivery failure does not delete a successfully saved request.

### Read request status

GET /requests/{id}/status?request_token=...

The request_token is returned once by the create-request endpoint. Only its HMAC hash is stored in the database.

### Add supplemental project images

POST /requests/{id}/images

Send `multipart/form-data` with one to three files named `images[0]`, `images[1]`, and `images[2]`, and include the private request token in the `X-ORIA-Request-Token` header. A request can contain at most six images total: up to three during initial submission and up to three supplemental images. Each image must be JPG, PNG, or WEBP and no larger than 8 MB. The endpoint locks the request during the capacity check, accepts at most three upload batches per hour, and records the upload in the request activity history. Supplemental images are private and are never sent to an AI provider; they are provided for human review by the Artaland team.

### Read the Mixed report

GET /requests/{id}/report

Send the one-time request token in the header `X-ORIA-Request-Token`. The endpoint returns the analysis state and, when complete, the normalized customer-facing report. The token is also accepted as a `request_token` query parameter for compatibility, but the header is preferred.

## AI vision analysis

The selected provider is configured under Settings → AI:
- Groq: default model `qwen/qwen3.8-27b`; its current Vision documentation supports up to three images in one request.
- Gemini: default model `gemini-3.5-flash-lite`. The older `gemini-2.5-flash` setting is migrated to this model on upgrade.
- Auto-analysis can be disabled; a manager can still manually start a report from the request detail screen, but only when the customer's AI-processing consent is recorded.
- Temporary transport, 429, and 5xx errors may be retried up to the configured limit. Other errors require a manual rerun.
- Every attempt is recorded with provider, model, prompt version, status, runtime, and safe error code. On provider HTTP errors, a sanitized provider error code/message is shown in the request activity history; API keys, raw images, prompts, and OTPs are never included.

Only project data needed for assessment is sent; name and phone are not added to the AI prompt or public report. Configured email/telephone fields and custom field keys that appear to contain identity data are omitted. User-entered free text may still contain personal details, so the consent text explicitly warns the customer. Lead-priority scoring is kept inside the admin/sales workflow and is not returned by the public request API.

The AI report is a first-pass visual assessment. It must not claim structural safety, hidden services condition, exact dimensions, construction compliance, demolition permissions, or fixed pricing from photographs. A professional site visit is required for technical validation and quotation.

**Provider privacy:** Google documents that content on its free Gemini tier may be used to improve products, while paid-tier content is not used for that purpose. Consider this before enabling Gemini for confidential office photographs. Review each provider's current terms and plan before production use.

For reliable background processing in production, configure a real server cron to trigger WordPress cron regularly. WordPress's visitor-triggered cron can be delayed on low-traffic sites.

## Admin pages

The WordPress admin and customer-facing form use a refreshed Artaland visual system with responsive layouts, clearer hierarchy, calmer cards, and consistent form/table styling.

- Dashboard: customer and request totals.
- Customers: verified/unverified mobile status and company.
- Requests: searchable and paginated list; request detail, private image previews, simple request status, analysis report, and activity timeline.
- SMS Logs: masked recipient, message purpose, body ID, provider record ID, accepted/failed status, and safe error metadata.
- Settings: general, configurable form fields, SMS/OTP patterns, AI provider settings, and privacy retention.

## SMS log privacy

- Customer tracking URLs contain a private bearer token in the URL fragment. Anyone with that link can view the request status/report and submit follow-up messages; customers should keep it private.

The log deliberately excludes OTP codes, pattern values, rendered message text, provider usernames/passwords, and full phone numbers.

A state of accepted by provider means MelliPayamak returned a positive record ID; it does not independently prove final delivery to the handset.

## Frontend appearance

The shortcode renders a responsive Persian RTL application with a deep black/charcoal hero, gold primary actions and highlights, royal green success accents, multi-step progress, OTP validation, dynamic fields, image previews, and consent controls. The three brand colors can be changed under Settings → General.

## Product decisions

- Office/workplace renovation audience.
- Maximum three initial images plus three supplemental images per request (six total). Supplemental images are for human review only and are excluded from AI image processing.
- Mixed report, with detailed design and commercial proposal handled by the sales/design team.
- Phone verification before request submission and analysis.
- Pattern-only SMS for OTP and operational notifications.
- Persian and RTL frontend/admin.
- No AI-generated after-renovation images in version 1.

## Development milestones

1. Foundation and configurable admin settings.
2. MelliPayamak OTP and pattern notification lifecycle.
3. Dynamic frontend, private image upload, and request detail screens.
4. Vision provider integration and validated Mixed report.
5. Customer tracking portal, request progress timeline, and secure customer follow-up.
6. Customer supplemental image uploads with private storage and explicit exclusion from AI processing.
7. Portfolio matching, sales workflow, security hardening, and release packaging.

## Security notes

- API credentials remain server-side. For stronger operational security, define credentials in wp-config.php or protected environment configuration.
- OTP values and verification tokens are stored as HMAC hashes.
- OTP codes expire and have attempt and rate limits.
- Request verification tokens are single-use.
- MelliPayamak TLS verification stays enabled.
- Third-party image processing requires explicit user consent.
- Admin screens are protected by WordPress capabilities and nonces.


## راهنمای راه‌اندازی برای مدیر سایت (فارسی)

1. افزونه را از بخش افزونه‌های وردپرس فعال کنید.
2. یک برگه با عنوان «درخواست بازسازی دفتر» بسازید و کد کوتاه زیر را داخل بلوک Shortcode قرار دهید:
   
       [office_renovation_assistant]

3. برگه را منتشر کنید و لینک آن را در منوی سایت یا دکمه درخواست مشاوره قرار دهید.
4. به «Office Renovation AI ← تنظیمات ← پیامک و تأیید موبایل» بروید. نام کاربری و رمز وب‌سرویس ملی پیامک را وارد کنید؛ پترن خدماتی OTP را در پنل بسازید، پس از تأیید Body ID را در افزونه وارد کنید، تنظیمات را ذخیره و ارسال آزمایشی را به شماره خودتان اجرا کنید. پس از موفقیت، درگاه را فعال کنید.
5. در تب «هوش مصنوعی» Groq یا Gemini را انتخاب کنید. برای Groq در https://console.groq.com/ حساب بسازید و از بخش API Keys کلید بسازید. برای Gemini به https://aistudio.google.com/app/apikey بروید و API key بسازید. کلید را در فیلد سرویس متناظر وارد و ذخیره کنید.
6. در «فیلدهای فرم» پرسش‌های پروژه را تنظیم کنید و در تب «عمومی» فرم را فعال کنید.
7. فرم را مانند مشتری آزمایش کنید: OTP، ثبت درخواست، لینک پیگیری و (در صورت رضایت مستقل مشتری) گزارش AI را کنترل کنید.
8. درخواست‌های واقعی از منوی «Office Renovation AI ← درخواست‌ها» مدیریت می‌شوند؛ خطاهای ارسال در «گزارش پیامک‌ها» قابل بررسی‌اند.

### نکات مهم راه‌اندازی

- الگوی OTP باید یک متغیر برای کد یک‌بارمصرف داشته باشد. Body ID عددی همان پترن را وارد کنید.
- در پترن‌های اطلاع‌رسانی، ترتیب متغیرهای نوشته‌شده در تنظیمات باید دقیقاً با ترتیب placeholderهای پترن در پنل ملی پیامک مطابقت داشته باشد.
- کلید API را محرمانه نگه دارید. ذخیره کلید در تنظیمات یا عبور syntax check به معنی اعتبارسنجی زنده API نیست.
- تحلیل تصویر فقط با رضایت مستقل مشتری اجرا می‌شود. در پلن رایگان Gemini شرایط استفاده از داده را پیش از ارسال تصاویر حساس بررسی کنید.
- برای اجرای صف تحلیل، WP-Cron باید فعال باشد؛ سایت کم‌ترافیک بهتر است از Cron واقعی سرور استفاده کند.
