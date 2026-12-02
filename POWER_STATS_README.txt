AVM Power Stats — Phase 1 (2026-12-02)
=====================================
Patch for Laravel 8 AVM (myshortlet.com). Merge the ZIP contents into the project root.

Install:
  php artisan migrate
  php artisan config:clear
  php artisan route:clear
  php artisan view:clear
  php artisan schedule:run   # ensure production cron runs every minute

Admin: /admin/power-stats (existing admin middleware).

Implemented:
- Admin nav link and dashboard, date/month filter, monthly totals, 24-meter mapping UI.
- Full transaction fields + raw JSON field preservation; PDF and CSV export.
- CSV historical import (all available rows), deduplication, diesel purchase entry.
- Sync run logging, scheduled command and manual Download Now action.

IMPORTANT: The external portal's authenticated iframe URL, login field names, session
handling and pagination have NOT been verified. The portal downloader intentionally
FAILS CLOSED with a clear message instead of pretending that data was downloaded.
Do NOT enable the scheduled downloader until the real vendor protocol is inspected.

Environment variables (do not commit secrets):
 POWER_STATS_USERNAME=...
 POWER_STATS_PASSWORD=...
 POWER_STATS_LOGIN_URL=http://178.62.65.190/avenuemontaigne/index.php
 POWER_STATS_HISTORY_URL=http://178.62.65.190/avenuemontaigne/backoffice/clientservices/vendinghx.php
 POWER_STATS_ALLOW_INSECURE_HTTP=false
 POWER_STATS_SYNC_ENABLED=false

The vendor login uses plain HTTP, exposing credentials to network observers. Prefer
HTTPS or a vendor-approved secure integration. Enabling insecure HTTP is explicit.

CSV import expects header columns such as Account, Meter No, Amount, Cost, Token Date,
Tariff, KWh, Payment Ref, Token, Token R, and optionally External Label/Apartment.
Raw source columns are retained in raw_fields. The first import can be full history.

Next phase: inspect authenticated iframe/network requests; implement real paginated
importer, retry/backfill, confirm deduplication and complete automatic download.

This ZIP does NOT contain or embed portal credentials.
