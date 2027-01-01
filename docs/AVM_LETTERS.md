# AVM letters

Admin → Letterhead Settings holds the company name/address/contact details, signatory name/title and privately uploaded letterhead, signature and stamp. PNG, JPEG and WebP images up to 5 MB / 4096 × 4096 are accepted. Export a PDF or Word letterhead as an A4 portrait image before uploading. Transparent PNG is recommended for signatures and stamps. Header/footer/side margins are configurable in millimetres.

Admin → Letters lists saved letters, searches subject/recipient, opens existing letters and creates new letters. The locally bundled Quill 2.0.3 editor supports basic formatting, alignment, indentation, lists and links. Plain text remains available if editor JavaScript cannot load. The A4 preview updates while typing and paginates long text. Browser and PDF fonts can wrap text slightly differently; check the downloaded PDF before sending.

Save before downloading. The PDF uses saved content and independently selectable signature/stamp. Letters are shared by the existing AVM admin permission model. These sections do not email letters or modify bills, reservations or prices.

Each saved letter snapshots branding settings and references immutable private asset files. Settings changes/removals affect future letters. Existing letters keep their original assets unless an admin explicitly selects “Use the latest letterhead settings” and saves the letter. Old asset files are retained for existing letters, including after replacement/removal from settings; do not delete the private asset directory. If an expected asset is missing, PDF generation fails rather than silently omitting it.

## Deployment

After reviewing and pulling the changes, back up the database and run:

```sh
php artisan migrate --force
php artisan config:clear
php artisan view:clear
```

Ensure the web user can write `storage/app/private/avm-letters`. The dedicated `avm_letters` filesystem disk is private; it deliberately does not use this application's existing `local`/`public` disks (which point to the public web root). Assets are served through admin-protected, non-cacheable routes. No storage symlink is required. Include the private files in backups.

The migration only creates `letterhead_settings` and `official_letters`. No live migration or deployment was performed during development.

## Verification

```sh
php artisan test --filter='AvmLettersTest|ApartmentBillTest|DefaultListingPeakPriceTest'
node --check public/backend/js/avm-letters.js
```

Feature tests use isolated in-memory SQLite and a fake private disk. Coverage includes all upload types, unsafe uploads and path traversal, HTML sanitization, branding snapshots, live-view rendering, admin access, optional signature/stamp and real multiple-page PDFs.

Quill is bundled locally in `public/vendor/quill`, including its BSD license; no CDN or CKEditor key is needed. Reference: https://quilljs.com/docs/quickstart

Optional browser regression (requires Playwright installed in your development environment and a browser):

```sh
AVM_LETTER_PREVIEW_DIR=/tmp/avm-letters-fixtures php artisan test --filter=AvmLettersTest
AVM_LETTER_PREVIEW_DIR=/tmp/avm-letters-fixtures node tests/Browser/avm-letters.cjs
```

Set `CHROME_EXECUTABLE` to use an installed Chrome instead of Playwright's bundled Chromium. The browser test uses generated fixtures and private fake storage; it never connects to the live site.
