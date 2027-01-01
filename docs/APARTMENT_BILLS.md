# Apartment bills

Admin → Bills (`/admin/bills`) creates itemised Estimated Billing or Service Charge documents for one apartment and a billing period. Bills have their own table; they do not change reservations, apartment prices, or existing service-charge reports.

Save creates a draft and returns to the filtered Bills list. Download PDF works before sending. Send email explicitly sends a PDF attachment using the application's configured mail transport. An entered bill email overrides the apartment's `owner_email`; without either, sending is blocked. Currency is selected per bill (NGN or USD); no exchange conversion is performed. Amounts are stored as integer minor units and totals are calculated on the server.

After successful sending, the bill cannot be edited. Create a new bill for corrections; resending is available. Send status, last successful recipient and timestamp are shown. Transport errors allow retry, and concurrent send/edit requests are guarded by a cache lock. As with normal SMTP, acceptance by the configured transport does not prove inbox delivery. A failure after a mail provider accepted a message can require checking the provider before retrying.

PDFs use an optimised copy of the existing coffee-brown AVM wordmark, the charge-type title, apartment, period, reference, items and total. The original logo is unchanged.

## Release

After pulling the approved changes on the server, back up the database and run:

```sh
php artisan migrate --force
php artisan view:clear
```

The new migration only adds `apartment_bills`. No live database migration or mail sending was performed during implementation. Use a shared supported cache store for locking if the application runs on multiple servers.

## Verification

```sh
php artisan test --filter=ApartmentBillTest
```

Tests use an isolated SQLite database in memory, generate real PDFs and mock mail delivery. Test coverage includes validation, decimal totals, recipient fallback/override, sent-bill protection, PDF escaping, filters, rendered views, mail failure and admin access.

Service Charge bills now require a start/end date on each item. The bill summary period is automatically the earliest item start through the latest item end. PDFs show each item's own period; older saved bills without item periods fall back to their original bill period. Estimated Billing keeps the single bill-level period. Item periods live in the existing JSON column, so this update needs no database migration.
