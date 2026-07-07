=== SafeUpdate AI ===
Contributors: kunalpareek
Tags: plugin updates, security, backup, rollback, conflict detection, AI
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Intelligent plugin update management, conflict detection, and one-click rollback for WordPress. Works fully offline â€” AI is optional.

== Description ==

SafeUpdate AI transforms how WordPress professionals manage plugin updates. Instead of hoping updates won't break your site, get data-driven risk analysis, automatic restore points, and intelligent conflict detection before anything changes.

**Works fully offline â€” no external services required.** AI features are optional enhancements.

= Core Features =

**ðŸ”’ Safe Update Management**
Every update is analyzed for risk before execution. A risk score (0â€“100) is calculated from version change magnitude, plugin criticality, past failure history, and active conflicts. Updates above your configured threshold are blocked.

**â± Restore Points & Rollback**
Automatic restore points are captured before every update. If something goes wrong, roll back to any previous state with a single click. Preview what a rollback will do with the dry-run feature before committing.

**ðŸ” Conflict Detection**
Automatically scans for:
- Hook conflicts between plugins
- JavaScript asset version conflicts
- Duplicate library loading (Bootstrap, Select2, Font Awesome)
- Memory usage risks
- WooCommerce & Elementor compatibility issues
- Abandoned plugins (2+ years without updates)
- PHP version incompatibilities

**ðŸ¤– Optional AI Explanations**
Connect an AI provider (OpenAI, Claude, Gemini, OpenRouter) to get enhanced plain-English explanations of conflicts, update failure root causes, and site health summaries. All analysis works without AI â€” AI is a quality-of-life enhancement only.

**ðŸ“Š Site Health Monitoring**
Three health scores provide instant visibility:
- **Stability Score** â€” update success rate and conflict-free operation
- **Update Risk Score** â€” risk level of pending updates
- **Plugin Trust Score** â€” maintenance status and activity of installed plugins

**ðŸ“‹ Activity Logs**
Full filterable activity log covering all plugin events, update attempts, rollback operations, and conflict scan results.

= AI Provider Support =

| Provider | Models |
|---|---|
| OpenAI | GPT-4o, GPT-4o mini, o1-mini, o3-mini |
| Anthropic Claude | Claude Opus, Sonnet, Haiku |
| Google Gemini | Gemini 2.5 Pro/Flash, 2.0 Flash |
| OpenRouter | 100+ models |

API keys are encrypted at rest using AES-256-CBC and **never** exposed via the REST API.

= Requirements =

* WordPress 6.0 or higher
* PHP 8.0 or higher
* MySQL 5.7+ or MariaDB 10.3+
* OpenSSL extension (recommended, for API key encryption)

= Compatible With =

* WooCommerce
* Elementor
* WordPress Multisite
* PHP 8.0, 8.1, 8.2, 8.3

== Installation ==

1. Upload the `safeupdate` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Navigate to **SafeUpdate AI** in the WordPress admin sidebar.
4. (Optional) Add an AI provider API key in **Settings â†’ AI Settings** for enhanced explanations.

== Frequently Asked Questions ==

= Does this plugin require an internet connection? =

No. All core features â€” risk analysis, conflict detection, restore points, and rollback â€” work completely offline without any external API calls. An internet connection is only needed if you configure an optional AI provider.

= Does it modify my plugin files? =

SafeUpdate AI does not modify plugin files. When you execute an update, it uses WordPress's built-in Plugin_Upgrader (the same system WordPress core uses). Restore points capture the state of plugin versions and options, not file-level backups.

= What data is stored? =

All data is stored locally in your WordPress database. Six custom tables are created:
`SAFEUPDATE_restore_points`, `SAFEUPDATE_update_events`, `SAFEUPDATE_conflicts`, `SAFEUPDATE_health_snapshots`, `SAFEUPDATE_logs`, `SAFEUPDATE_usage`.

No data is ever sent to external servers unless you configure an AI provider.

= Are API keys secure? =

Yes. API keys are encrypted using AES-256-CBC before storage, using your WordPress AUTH_KEY and SECURE_AUTH_KEY as encryption context. Keys are never returned in API responses â€” only a masked placeholder (â€¢â€¢â€¢) is shown in the UI.

= Will this slow down my site? =

SafeUpdate AI only runs in the WordPress admin. It registers a daily background cron job for conflict scanning and health checks. No code runs on front-end page loads.

= Can I delete all plugin data? =

Yes. Enable "Delete data on uninstall" in Settings, then deactivate and delete the plugin. All 6 database tables, options, and transients will be removed.

= Does it work on multisite? =

Yes, SafeUpdate AI works on WordPress multisite installations.

== Screenshots ==

1. Dashboard â€” site health scores, pending updates, and recent conflicts at a glance.
2. Updates â€” risk-scored update cards with detailed risk factor breakdowns.
3. Rollback â€” timeline of restore points with preview and one-click restore.
4. Conflict Detection â€” detected conflicts with dual native + AI explanations.
5. Site Health â€” score history chart, issues, recommendations, and environment info.
6. AI Settings â€” configure AI providers with encrypted API key storage.

== Changelog ==

= 1.0.0 =
* Initial release.
* Safe update management with risk scoring.
* Restore points and rollback engine.
* Conflict detection (hooks, assets, libraries, WooCommerce, Elementor).
* Dual explanation engine (native + optional AI).
* Site health monitoring with score history.
* AI provider integration (OpenAI, Claude, Gemini, OpenRouter).
* Activity log viewer with filtering.
* Encrypted API key storage.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade path required.
