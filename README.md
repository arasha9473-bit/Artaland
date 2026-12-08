# Office Renovation AI

Standalone WordPress plugin for office renovation lead capture, customer management, SMS phone verification, private project images, and AI-assisted visual assessments.

## Current milestone

**Stage 1 — Foundation**

Included:
- WordPress plugin bootstrap and activation.
- Versioned custom database tables.
- Admin navigation with separate Customers and Requests pages.
- Settings for general behavior, configurable form fields, MelliPayamak pattern SMS, AI providers, and privacy.
- Dynamic form-field editor (add, edit, enable/disable, delete, and reorder).
- No outbound SMS or AI requests are made in this milestone.

## Product decisions

- Audience: office and workplace renovation projects.
- Maximum uploads per request: 3 images.
- Report mode: Mixed (initial findings, with deeper design and commercial consultation handled by the sales team).
- Phone OTP verification is required before a request is submitted for analysis.
- SMS provider: MelliPayamak approved pattern/template messages.
- Frontend: Persian and RTL.
- Admin: separate Customers and Requests pages.
- No AI-generated after-renovation images in version 1.

## Requirements

- WordPress 6.4+
- PHP 8.2+
- MySQL 5.7+ or MariaDB 10.4+

## Install for development

Copy this repository directory into `wp-content/plugins/office-renovation-ai/`, activate **Office Renovation AI**, then open **Office Renovation AI → Settings**.

The frontend shortcode, OTP sending, and live AI integrations are intentionally deferred to later milestones.

## Admin sections in Stage 1

- Dashboard
- Customers
- Requests
- Settings
  - General
  - Form fields
  - SMS / OTP
  - AI providers
  - Privacy and retention

## Security principles

- API credentials stay server-side.
- OTP values are stored as hashes, never plaintext.
- OTPs must expire and be rate-limited.
- Project images must be private and access-controlled.
- Third-party image processing requires explicit consent.
- Admin actions use WordPress capabilities and nonces.
- Reports distinguish visible observations from assumptions and matters requiring on-site inspection.

## Milestones

1. Foundation, database, admin navigation, settings, and dynamic form-field configuration.
2. Customer workflow, OTP lifecycle, and MelliPayamak pattern adapter.
3. Configurable frontend form, request workflow, and private image upload.
4. Vision provider integration and validated Mixed report.
5. Sales workflow, portfolio matching, security hardening, and release packaging.
