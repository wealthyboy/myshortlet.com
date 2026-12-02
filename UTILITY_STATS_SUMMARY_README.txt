UTILITY STATS — OWNER SUMMARY PATCH

Apply after Utility Stats upgrade, Naira patch, and empty-tables patch.
Changed files: controller, routes, dashboard Blade, PDF Blade; new migration.

Run on AVM server:
  cd /home/forge/avenuemontaigne.ng
  php artisan migrate --force
  php artisan optimize:clear

The top Owner's Summary is computed for the selected date range.
Electricity vended = sum of imported vending transaction AMOUNTS.
Electricity bill = manually entered EKEDC/Power bill entries (new form).
Diesel supplied = diesel purchase total for selected dates.
Repair/maintenance, generator servicing, other miscellaneous =
  categorized miscellaneous entries for selected dates.
Total power expenditure = electricity bill + diesel + ALL miscellaneous.
Balance = electricity vended - total power expenditure.

If no diesel, electricity bill, or miscellaneous is recorded, its amount is 0.
The summary and bill form appear only in Owner's Report.
Apartment reports continue to exclude diesel, bills, and miscellaneous.

NOTE: Existing miscellaneous entries are categorized 'other' by default;
edit/reclassify in the database if they belong in repair or generator
maintenance. The patch does not invent historical bill or expense values.

The March figures supplied by the user were examples; they are NOT seeded
into the database. Enter dated bills and expenses to reproduce them.

Do not apply an earlier Utility Stats patch AFTER this one, or it will
revert these changes.
