# ChannexPro hotel-collect payments

## Expedia Collect (staff only)

This is separate from guest checkout. The Expedia Collect link opens the booking summary for signed-in AVM administrators. Only the administrator who started a payment can resume it. Do not use it for Hotel Collect. Confirm the virtual card is active and unpaid. The AVM booking total is only an upper bound, not a payout source. Do not enter or store card details in AVM.

Pay with Paystack opens the card popup using the saved **Amount to charge Expedia Group** from Partner Central. Staff may lower the charge before checkout or after closing the popup. A lower retry requires Paystack verification of the prior reference. An unstarted reference is reused; a failed or abandoned transaction is archived before a new reference is issued. `PAYSTACK_EXPEDIA_PAYOUTS` entries use integer minor units, for example `PAYSTACK_EXPEDIA_PAYOUTS='{"EXP-123":{"currency":"USD","amount_minor":18932,"check_in":"2026-11-01","check_out":"2026-11-03"}}'`. The reservation number, dates and currency must match.

Run the existing ledger migration below if needed, then apply `database/migrations/2026_12_26_210000_add_expedia_collection_to_ota_payment_requests.php`. Paystack handles the card and currency authorization. The checkout uses the signed-in staff email or the existing AVM invoice email, never the guest email. The popup uses the same public key as AVM invoices. Payments remain pending until verified server-side; check the Paystack dashboard and reconcile before retrying. No additional ChannexPro keys are required.

Only one request per reservation is allowed. A changed revision, cancellation, expiry or late payment requires reconciliation. Paystack return and signed webhook both verify against Paystack before recording the payment under `pricing_snapshot.expedia_collect`. These actions never mark the guest checked in. Do not reissue or retry a pending transaction without checking Paystack and Partner Central first.

## Operation

Hotel Collect is enabled by default in Admin → Properties → Edit → Channel distribution details. An explicit disabled setting is preserved. Saving a legacy form without this field preserves its prior value.

Any OTA with `payment_collect=property` qualifies. An explicit `ota` never qualifies. If the method is missing, staff must verify the unpaid amount and collection method in the channel portal using Hotel Collect · Verify. The confirmation is recorded against that booking revision. The booking must have a usable guest email, a positive amount and a supported Paystack currency. There is no FX conversion. Set PAYSTACK_HOTEL_COLLECT_CURRENCIES to the currencies enabled on the AVM merchant account (default NGN,USD). Confirm USD is supported before use.

AVM imports the OTA reservation normally and creates a separate, unique payment request for the existing stay. Staff use Collect payment in the OTA list or reservation details. No payment email is sent. The guest presses Pay with Paystack and enters their own card details on Paystack. Initialization uses the persisted reference, amount and currency, never values submitted by the guest. Repeated initialization reuses the saved authorization URL. Only an expired, unused link can be renewed by staff. If Paystack checkout was already initialized, reconcile before accepting any other payment.

A signed charge.success webhook verifies the persisted reference, exact minor-unit amount and currency before recording payment. Payment is stored in the request ledger and reservation pricing snapshot; it neither creates a second stay nor checks the guest in. Both legacy X-Paystack-Signature and the timestamped Paystack-Signature are supported. The latter requires PAYSTACK_WEBHOOK_SIGNING_SECRET and rejects events older/newer than five minutes. A present but invalid modern signature never falls back to a legacy signature.

Requests expire 24 hours after creation. The scheduled `ota-payments:expire` command marks unpaid requests expired. Expiry never cancels an OTA reservation or publishes inventory. A success received after expiry, cancellation or invalidation becomes `reconciliation_required`; Finance must reconcile it. Amount, currency, email or collection changes void a pending request instead of silently modifying an already-shared checkout. Paid requests remain historical payment records; later booking changes require reconciliation. Voided/expired requests are not automatically reissued.

The payment page is not an automatic payment receipt email. Staff still manage guest communications and any OTA cancellation through existing approved workflows.

## Deployment preparation (not executed)

Deploy AVM first with the ledger migration, controller/service, routes, views, setting and command:

```sh
php artisan migrate --path=database/migrations/2026_11_27_000000_create_ota_payment_requests_table.php --force
php artisan optimize:clear
```

The existing distribution_profile property migration must already be applied. Existing Paystack secret configuration is reused. If the account uses timestamped signatures, configure PAYSTACK_WEBHOOK_SIGNING_SECRET. Keep the existing /webhook/payment endpoint configured. The scheduler must run every minute for expiry processing; checkout also enforces the deadline independently.

ChannexPro already forwards the collection method. No Paystack secrets are needed there. Check AVM's migration and configuration before accepting payments. Old bookings without a collection method cannot be assumed to be Hotel Collect.

## Isolated verification

ChannexPro uses its SQLite in-memory test configuration. AVM's receiver tests explicitly create and assert their own SQLite in-memory connection, fake mail and bus, and mock Paystack HTTP. Do not run these tests against a production database. The synthetic booking has a test guest address, no usable card data and test room mappings.

To replay the exact mapped ChannexPro payload through AVM, choose a scratch path outside either production deployment, then run from the respective checkouts:

```sh
# ChannexPro
HOTEL_COLLECT_FIXTURE=/absolute/scratch/hotel-collect-booking.json php vendor/bin/phpunit --filter test_synthetic_hotel_collect_booking
# AVM
HOTEL_COLLECT_FIXTURE=/absolute/scratch/hotel-collect-booking.json php vendor/bin/phpunit --filter 'ChannexProReservationReceiverTest|PropertyDistributionProfileTest'
```

Without HOTEL_COLLECT_FIXTURE, both suites remain independently runnable; AVM uses its equivalent synthetic payload. Bridge delivery/ARI/ACK are HTTP fakes, and AVM receives the captured payload through its actual authenticated receiver route. Guest checkout and success/expiry webhook requests use actual application routes with fake Paystack responses. Browser interaction and real OTA/Paystack services are not part of this test.

The AVM receiver tests exercise the signed checkout, Paystack verification on return and webhook, amount mismatches, duplicate notifications, Hotel Collect defaults and opt-outs, renewal and collection changes. No real payment is made.

Reference contracts: https://docs.channex.io/api-v.1-documentation/bookings-collection and https://paystack.com/docs/payments/webhooks/ and https://paystack.com/docs/api/transaction/.
