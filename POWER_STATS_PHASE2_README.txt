AVM POWER STATS — VENDING HISTORY CONNECTOR (PHASE 2)
===================================================
Merge this patch into your myshortlet.com project. This patch changes 3 files:
  app/Services/PowerStats/PowerImporter.php
  config/power_stats.php
  resources/views/admin/power-stats/index.blade.php

The connector uses the confirmed vendinghx.php jqGrid JSON fields and pages
through the historical records, up to 500 per request. Every source row is
stored in power_transactions.raw_fields. Token IDs are used for deduplication.

IMPORTANT: The remote website could not be reached from this environment.
The login form field discovery and authenticated download are implemented,
but MUST be tested on the AVM server before enabling unattended sync.

1) Add to your server .env (never commit passwords):
POWER_STATS_USERNAME=<portal email>
POWER_STATS_PASSWORD=<portal password>
POWER_STATS_LOGIN_URL=http://178.62.65.190/avenuemontaigne/index.php
POWER_STATS_HISTORY_URL=http://178.62.65.190/avenuemontaigne/backoffice/clientservices/vendinghx.php
POWER_STATS_ALLOW_INSECURE_HTTP=false
POWER_STATS_SYNC_ENABLED=false

The vendor currently exposes HTTP, not HTTPS. Do not enable unencrypted
credentials until you have obtained approval for the risk. Prefer HTTPS.
Only if you explicitly accept that risk, set ALLOW_INSECURE_HTTP=true.

2) php artisan config:clear
3) php artisan power-stats:sync
4) Open /admin/power-stats, inspect totals and the sync run status.
5) After verifying full historical download, set POWER_STATS_SYNC_ENABLED=true
   and php artisan config:clear. Ensure Laravel scheduler cron is installed:
   * * * * * cd /home/forge/avenuemontaigne.ng && php artisan schedule:run >> /dev/null 2>&1

The existing scheduler checks daily at 03:20 and starts a new download
when the last successful run is at least 14 days old.

If authentication fails: the login form is discovered automatically.
If its field names differ, set POWER_STATS_USERNAME_FIELD and
POWER_STATS_PASSWORD_FIELD in .env, then config:clear.

No credentials, tokens or session cookies are included in this patch.
Do not send portal passwords, cookie headers, or live vending tokens in chat.
