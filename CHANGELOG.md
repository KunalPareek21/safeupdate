# Changelog

All notable changes to SafeUpdate are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

---

## [1.0.0] — 2026-05-18

### Added

- Safe update orchestration with deterministic risk scoring (0–100) based on version delta, plugin criticality, conflict presence, and failure history
- Pre-update restore points capturing plugin version state and active options before any change is applied
- One-click rollback to any restore point with dry-run preview before committing
- Automatic restore point creation before updates (configurable)
- Automatic rollback on post-update validation failure (configurable)
- Conflict detection across eight categories: hook conflicts, JS asset version conflicts, duplicate library loading, memory risk, WooCommerce compatibility, Elementor compatibility, abandoned plugins, PHP version incompatibility
- Site health scoring: Stability Score, Update Risk Score, Plugin Trust Score — all updated on each scheduled scan
- Health score history persisted for trend visualization (up to 90 days)
- Two-layer recovery architecture: lightweight bootstrap loader (Layer 1) operating before the main application stack (Layer 2)
- Crash loop detection via WordPress transients — automatically enters Safe Mode after three consecutive admin load failures
- Safe Mode: isolates the most recently updated plugin by direct `active_plugins` modification, bypassing deactivation hooks
- Emergency recovery endpoint at `wp-admin/?safeupdate_recovery=1` with nonce verification, capability enforcement, and rate limiting (10 actions per hour)
- Optional AI provider integration for plain-English explanations: OpenAI (GPT-4o, GPT-4o mini, o1-mini, o3-mini), Anthropic Claude (Opus, Sonnet, Haiku), Google Gemini (2.5 Pro/Flash, 2.0 Flash), OpenRouter (100+ models)
- API key validation on save — keys are tested against the provider API before being stored; invalid keys are rejected with an inline error
- AES-256-CBC encrypted API key storage using WordPress `AUTH_KEY` and `SECURE_AUTH_KEY` as encryption context; keys are never returned in API responses
- Email notifications for update failures, crash loop detection, critical conflicts, and health score degradation
- Daily background conflict scan, twice-daily health check, and weekly log/restore-point cleanup via WordPress cron
- Full REST API: 22 endpoints under `/wp-json/safeupdate/v1/` with `manage_options` or `install_plugins` capability enforcement and `wp_rest` nonce verification on every route
- PHP-native admin interface — 9 pages rendered as PHP templates with no React, no Vite, no npm dependency at runtime
- Report generation: summary report, update history report, conflict report, CSV/JSON activity export
- Six custom database tables created on activation via `dbDelta()`; all tables and options removed on uninstall when configured
- WordPress Multisite support
- PHP 8.0, 8.1, 8.2, 8.3 compatibility

[Unreleased]: https://github.com/kunalpareek/safeupdate/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/kunalpareek/safeupdate/releases/tag/v1.0.0
