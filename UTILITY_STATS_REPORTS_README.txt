UTILITY STATS — SAVED REPORTS INDEX
===================================
Changes:
- /admin/utility-stats is now the reports index (filters, totals, download, delete).
- /admin/utility-stats/create is the existing dashboard, forms, date filters, and generator.
- Generate & Save PDF stores a PDF snapshot on the Laravel local disk and redirects to index.
- Download and Delete act on saved PDFs only; deletion never removes source transactions.
- Existing legacy /admin/power-stats route is retained.
- Report-specific expense separation remains in the existing PDF view.

Deploy in this order:
1. Merge the ZIP relative to the Laravel project root.
2. php artisan migrate --force
3. php artisan optimize:clear
4. Open /admin/utility-stats and test Generate & Save PDF.
5. Confirm storage/app is writable by the PHP worker.
6. Test PDF download and deletion.

NOTE: This patch assumes the previously delivered Utility Stats patches are installed,
including the Owner's Summary PDF template. It does not overwrite that PDF template.
If your live controller/routes have changed independently, review merge conflicts.
The patch was PHP linted and ZIP integrity tested, but not exercised against live AVM.
