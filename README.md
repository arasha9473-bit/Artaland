# Office Renovation AI

Standalone WordPress plugin for office renovation lead capture, customer management, private project images, pattern-only SMS verification, and AI-assisted visual assessments.

## Current release

**0.2.0 — Foundation, MelliPayamak OTP, and request registration**

### Included
- Standalone WordPress plugin bootstrap and versioned custom tables.
- Admin dashboard with separate Customers, Requests, and SMS Logs pages.
- Configurable project fields: add, edit, enable/disable, delete, and reorder.
- Settings for general behavior, MelliPayamak, AI providers, and privacy.
- MelliPayamak REST adapter for approved pattern messages only.
- OTP send and verify routes with hashed OTPs, challenge tokens, one-time verification tokens, expiry, attempt limits, and basic rate limiting.
- Request creation requires a verified mobile token and privacy consent.
- Customer and request records are created transactionally.
- Optional pattern notification to customer after successful request registration.
- Optional pattern notification to one or more managers after successful request registration.
- Masked SMS delivery logs. OTP codes, rendered messages, and provider credentials are not logged.
- Public form configuration and request status endpoints.
- No ordinary SMS, promotional SMS, bulk SMS, voice, or AI-generated after-renovation images are implemented.

## Requirements

- WordPress 6.4+
- PHP 8.2+
- MySQL 5.7+ or MariaDB 10.4+

## Installation

Copy the repository directory into wp-content/plugins/office-renovation-ai/, activate Office Renovation AI, and configure the plugin settings.

## MelliPayamak pattern configuration

Open Settings → SMS / OTP and configure:
- MelliPayamak username and web-service password/API credential.
- Approved OTP pattern Body ID.
- Approved customer request-confirmation pattern Body ID and variable order.
- Approved manager-notification pattern Body ID, manager phone numbers, and variable order.
- The variable separator accepted by the approved patterns.

The plugin uses:
https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber

The REST request sends username, password, text, to, and bodyId. TLS certificate verification remains enabled. The plugin does not call the ordinary SMS endpoint or promotional/bulk endpoints.

For multi-variable patterns, configure the separator to match the exact convention accepted by your panel's approved template. The default is |. The official SDK documents the REST operation and parameters but does not define a universal separator for every template; verify the convention with the approved pattern in your account before enabling notifications.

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

## Public REST API

All routes use the namespace /wp-json/oria/v1/.

### Read public form configuration

GET /form-config

Returns enabled form fields, field types, required flags, and select options.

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

JSON body:

    {
      "full_name": "نام مشتری",
      "phone": "09123456789",
      "verification_token": "the-one-time-verification-token",
      "company_name": "نام شرکت",
      "job_title": "مدیر اداری",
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

The form_data keys and required values are validated against the current enabled form-field configuration on the server. The mobile verification token is consumed atomically with request/customer creation. The request endpoint sends configured customer and manager pattern notifications after the database transaction commits. SMS delivery failure does not delete a successfully saved request.

### Read request status

GET /requests/{id}/status?request_token=...

The request_token is returned once by the create-request endpoint. Only its HMAC hash is stored in the database.

## Admin pages

- Dashboard: customer and request totals.
- Customers: verified/unverified mobile status and company.
- Requests: customer, mobile, city, area, request state, and analysis state.
- SMS Logs: masked recipient, message purpose, body ID, provider record ID, accepted/failed status, and safe error metadata.
- Settings: general, configurable form fields, SMS/OTP patterns, AI provider settings, and privacy retention.

## SMS log privacy

The log deliberately excludes OTP codes, pattern values, rendered message text, provider usernames/passwords, and full phone numbers.

A state of accepted by provider means MelliPayamak returned a positive record ID; it does not independently prove final delivery to the handset.

## Product decisions

- Office/workplace renovation audience.
- Maximum three images per request.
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
5. Portfolio matching, sales workflow, security hardening, and release packaging.

## Security notes

- API credentials remain server-side. For stronger operational security, define credentials in wp-config.php or protected environment configuration.
- OTP values and verification tokens are stored as HMAC hashes.
- OTP codes expire and have attempt and rate limits.
- Request verification tokens are single-use.
- MelliPayamak TLS verification stays enabled.
- Third-party image processing requires explicit user consent.
- Admin screens are protected by WordPress capabilities and nonces.
