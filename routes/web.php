<?php

use App\Http\Controllers\QrCode\QrCodeController;
use Illuminate\Support\Facades\Route;



use Illuminate\Http\Request;
use App\Http\Controllers\UserController;

Route::get('integration/apartments/snapshot', 'Admin\Channex\ExportController@publicApartmentsSnapshot')
    ->middleware('throttle:10,1')
    ->name('integration.apartments.snapshot');

// Clean inventory feed for ChannexPro. This is separate from the legacy AVM/Channex export.
Route::get('integration/channexpro/inventory', 'Integration\ChannexProInventoryController@index')
    ->middleware('throttle:10,1')
    ->name('integration.channexpro.inventory');

// Booking-aware ARI feed consumed by ChannexPro after structure import.
Route::get('integration/channexpro/ari', 'Integration\ChannexProAriController@index')
    ->middleware('throttle:20,1')
    ->name('integration.channexpro.ari');

// Public, read-only diagnostic used during Channex go-live verification.
// The report is cached server-side so refreshes do not repeatedly call Channex.
Route::get('channex/live-verification', 'Admin\Channex\LiveVerificationController@index')
    ->middleware('throttle:10,1')
    ->name('channex.live_verification');

// Channel webhooks must not run through storefront currency/tracking middleware.
Route::post('webhook/channex', 'WebHook\WebHookController@handleChannex')
    ->middleware('throttle:120,1');

// Paystack calls this endpoint from its servers, so it must not inherit
// storefront session, currency, or availability-state middleware.
Route::post('webhook/payment', 'WebHook\WebHookController@payment')
    ->middleware('throttle:120,1');

Route::get('ota-payments/{reference}', 'OtaPaymentController@show')
    ->middleware(['signed', 'throttle:30,1'])->name('ota-payments.show');
Route::post('ota-payments/{reference}', 'OtaPaymentController@initialize')
    ->middleware(['signed', 'throttle:10,1'])->name('ota-payments.initialize');
Route::get('ota-payments/{reference}/return', 'OtaPaymentController@returned')
    ->middleware('throttle:30,1')->name('ota-payments.return');

// OTA guests do not have a storefront account. A temporary signed link lets
// them add their confirmed stay to Apple/Outlook without exposing bookings.
Route::get('reservations/{reservation}/calendar', 'Reservation\ReservationCalendarController')
    ->middleware('signed')
    ->name('calendar.reservation');

// Customers receive this signed link in their invoice email/PDF. It does not
// require an account and always charges the saved invoice total/currency.
Route::get('invoices/{invoice}/pay', 'InvoicePaymentController@show')
    ->middleware('signed')
    ->name('invoices.paystack.pay');


Route::group(['middleware' => 'admin', 'prefix' => 'admin'], function () {
    Route::get('letterhead-settings', 'Admin\Letters\LetterheadController@edit')->name('admin.letterhead.edit');
    Route::put('letterhead-settings', 'Admin\Letters\LetterheadController@update')->name('admin.letterhead.update');
    Route::get('letterhead-settings/assets/{type}', 'Admin\Letters\LetterheadController@asset')->where('type', 'letterhead|signature|stamp')->name('admin.letterhead.asset');
    Route::resource('letters', 'Admin\Letters\LetterController')->except(['show', 'destroy'])->names('admin.letters');
    Route::get('letters/{letter}/pdf', 'Admin\Letters\LetterController@pdf')->name('admin.letters.pdf');
    Route::get('letters/{letter}/assets/{type}', 'Admin\Letters\LetterController@asset')->where('type', 'letterhead|signature|stamp')->name('admin.letters.asset');

    Route::resource('bills', 'Admin\\Bills\\BillController')->except(['show', 'destroy'])->names('admin.bills');
    Route::get('bills/{bill}/pdf', 'Admin\\Bills\\BillController@pdf')->name('admin.bills.pdf');
    Route::post('bills/{bill}/send', 'Admin\\Bills\\BillController@send')->middleware('throttle:5,1')->name('admin.bills.send');

    Route::get('service-charge', 'Admin\PowerStats\ServiceChargeController@reports')->name('admin.service-charge.index');
    Route::get('service-charge/create', 'Admin\PowerStats\ServiceChargeController@create')->name('admin.service-charge.create');
    Route::post('service-charge/reports', 'Admin\PowerStats\ServiceChargeController@save')->name('admin.service-charge.reports.store');
    Route::get('service-charge/reports/{id}/download', 'Admin\PowerStats\ServiceChargeController@download')->where('id', '[0-9]+')->name('admin.service-charge.reports.download');
    Route::delete('service-charge/reports/{id}', 'Admin\PowerStats\ServiceChargeController@delete')->where('id', '[0-9]+')->name('admin.service-charge.reports.delete');
    Route::post('service-charge/refresh', 'Admin\PowerStats\ServiceChargeController@refresh')->middleware('throttle:2,10')->name('admin.service-charge.refresh');
    Route::post('apartment-report-expenses', 'Admin\PowerStats\ApartmentMiscellaneousController@store')->name('admin.apartment-report-expenses.store');
    // UTILITY-STATS-UPGRADE-20261202 — new URL; old power-stats routes retained.
    Route::get('utility-stats', 'Admin\\PowerStats\\PowerStatsController@reports')->name('admin.utility-stats.index');
    Route::get('utility-stats/statistics', 'Admin\\PowerStats\\PowerStatsController@index')->name('admin.utility-stats.statistics');
    Route::get('utility-stats/details/{metric}', 'Admin\PowerStats\PowerStatsController@details')
        ->where('metric', 'vended|transactions|apartments')->name('admin.utility-stats.details');
    Route::get('utility-stats/units/{unit}/transactions', 'Admin\PowerStats\PowerStatsController@unitHistory')
        ->name('admin.utility-stats.unit-history');
    Route::get('utility-stats/create', 'Admin\\PowerStats\\PowerStatsController@index')->name('admin.utility-stats.create');
    Route::get('utility-stats/reports/preview', 'Admin\PowerStats\PowerStatsController@previewReport')->name('admin.utility-stats.reports.preview');
    Route::post('utility-stats/reports', 'Admin\\PowerStats\\PowerStatsController@saveReport')->name('admin.utility-stats.reports.store');
    Route::post('utility-stats/reports/yearly', 'Admin\PowerStats\PowerStatsController@saveYearlyReport')->name('admin.utility-stats.yearly.store');
    Route::get('utility-stats/reports/yearly/{id}', 'Admin\PowerStats\PowerStatsController@showYearlyReport')
        ->whereNumber('id')->name('admin.utility-stats.yearly.show');
    Route::get('utility-stats/reports/{id}/download', 'Admin\\PowerStats\\PowerStatsController@downloadReport')->where('id','[0-9]+')->name('admin.utility-stats.reports.download');
    Route::get('utility-stats/reports/{id}/edit', 'Admin\PowerStats\PowerStatsController@editReport')->whereNumber('id')->name('admin.utility-stats.reports.edit');
    Route::patch('utility-stats/reports/{id}', 'Admin\PowerStats\PowerStatsController@updateReport')->whereNumber('id')->name('admin.utility-stats.reports.update');
    Route::post('utility-stats/reports/{id}/approve', 'Admin\PowerStats\PowerStatsController@approveReport')->whereNumber('id')->name('admin.utility-stats.reports.approve');
    Route::delete('utility-stats/reports/{id}', 'Admin\\PowerStats\\PowerStatsController@deleteReport')->where('id','[0-9]+')->name('admin.utility-stats.reports.delete');
    Route::post('utility-stats/refresh', 'Admin\PowerStats\PowerStatsController@sync')->middleware('throttle:2,10')->name('admin.utility-stats.refresh');
    Route::post('utility-stats/electricity-bill', 'Admin\PowerStats\PowerStatsController@utilityBill')->name('admin.utility-stats.electricity-bill');
    Route::delete('utility-stats/electricity-bill/{id}', 'Admin\PowerStats\PowerStatsController@deleteUtilityBill')->where('id','[0-9]+')->name('admin.utility-stats.electricity-bill.delete');
    Route::post('utility-stats/estimated-electricity-bill', 'Admin\PowerStats\PowerStatsController@estimatedUtilityBill')->name('admin.utility-stats.estimated-electricity-bill');
    Route::post('utility-stats/diesel', 'Admin\PowerStats\PowerStatsController@diesel')->name('admin.utility-stats.diesel');
    Route::get('utility-stats/diesel/{id}/receipt', 'Admin\PowerStats\PowerStatsController@receipt')->where('id','[0-9]+')->name('admin.utility-stats.receipt');
    Route::post('utility-stats/miscellaneous', 'Admin\PowerStats\PowerStatsController@miscellaneous')->name('admin.utility-stats.miscellaneous');
    Route::post('utility-stats/expenses/{kind}/{id}/receipts', 'Admin\PowerStats\PowerStatsController@attachExpenseReceipts')
        ->where(['kind' => 'electricity-bill|estimated-electricity-bill|diesel|miscellaneous', 'id' => '[0-9]+'])->name('admin.utility-stats.expenses.attach');
    Route::get('utility-stats/expenses/{kind}/{id}/receipt', 'Admin\PowerStats\PowerStatsController@expenseReceipt')
        ->where(['kind' => 'electricity-bill|estimated-electricity-bill|miscellaneous', 'id' => '[0-9]+'])->name('admin.utility-stats.expenses.receipt');
    Route::delete('utility-stats/expenses/{kind}/{id}', 'Admin\PowerStats\PowerStatsController@deleteExpense')
        ->where(['kind' => 'electricity-bill|estimated-electricity-bill|diesel|miscellaneous', 'id' => '[0-9]+'])->name('admin.utility-stats.expenses.delete');
    Route::get('utility-stats/export.csv', 'Admin\PowerStats\PowerStatsController@csv')->name('admin.utility-stats.csv');
    Route::get('utility-stats/export.pdf', 'Admin\PowerStats\PowerStatsController@pdf')->name('admin.utility-stats.pdf');
    // POWER-STATS-MODULE-20261202
    Route::get('power-stats', 'Admin\PowerStats\PowerStatsController@index')->name('admin.power-stats.index');
    Route::post('power-stats/sync', 'Admin\PowerStats\PowerStatsController@sync')->middleware('throttle:2,10')->name('admin.power-stats.sync');
    Route::post('power-stats/import', 'Admin\PowerStats\PowerStatsController@importCsv')->name('admin.power-stats.import');
    Route::post('power-stats/diesel', 'Admin\PowerStats\PowerStatsController@diesel')->name('admin.power-stats.diesel');
    Route::post('power-stats/meter', 'Admin\PowerStats\PowerStatsController@meter')->name('admin.power-stats.meter');
    Route::get('power-stats/export.csv', 'Admin\PowerStats\PowerStatsController@csv')->name('admin.power-stats.csv');
    Route::get('power-stats/export.pdf', 'Admin\PowerStats\PowerStatsController@pdf')->name('admin.power-stats.pdf');

    Route::get('properties/{property:id}/channel-pricing', 'Admin\ChannexPro\ChannelPricingController@index')->name('admin.channel-pricing.index');
    Route::put('properties/{property:id}/channel-pricing', 'Admin\ChannexPro\ChannelPricingController@update')->middleware('throttle:10,1,source-price:')->name('admin.channel-pricing.update');
    Route::get('photo-finder', 'Admin\Image\PhotoFinderController@index')->name('admin.photo-finder.index');
    Route::get('photo-finder/photos', 'Admin\Image\PhotoFinderController@photos')->middleware('throttle:60,1,photo-gallery:')->name('admin.photo-finder.photos');
    Route::post('photo-finder/prepare', 'Admin\Image\PhotoFinderController@prepare')->middleware('throttle:60,1,photo-prepare:')->name('admin.photo-finder.prepare');
    Route::post('photo-finder/search', 'Admin\Image\PhotoFinderController@search')->middleware('throttle:15,1,photo-search:')->name('admin.photo-finder.search');
    Route::patch('photo-finder/photos/{photo}/tag', 'Admin\Image\PhotoFinderController@tag')->middleware('throttle:60,1,photo-tag:')->name('admin.photo-finder.tag');
    Route::get('/', 'Admin\HomeCtrl@index')->name('admin_home');

    Route::get('/maintainance/mode', 'Live\LiveController@index')->name('maintainance');
    Route::get('live', 'Live\LiveController@activate');

    Route::resource('permissions', 'Admin\Permission\PermissionsController', ['names' => 'permissions']);
    Route::resource('sublets', 'Admin\SubLets\SubLetsController', ['names' => 'admin.sublets']);

    Route::get('reservations/apartment-bookings', 'Admin\Reservations\ApartmentBookingsController@index')
        ->name('admin.reservations.apartment-bookings.index');
    Route::get('reservations/apartment-bookings/{apartment:id}', 'Admin\Reservations\ApartmentBookingsController@show')
        ->name('admin.reservations.apartment-bookings.show');
    Route::resource('reservations', 'Admin\Reservations\ReservationsController', ['names' => 'admin.reservations']);
    Route::post('reservations/{reservation}/collect-payment', 'Admin\Reservations\ReservationsController@renewHotelCollect')
        ->middleware('throttle:10,1')->name('admin.reservations.collect-payment');
    Route::get('reservations/{reservation}/hotel-collect', 'Admin\Reservations\ReservationsController@reviewHotelCollect')
        ->name('admin.reservations.confirm-hotel-collect');
    Route::post('reservations/{reservation}/hotel-collect', 'Admin\Reservations\ReservationsController@confirmHotelCollect')
        ->middleware('throttle:10,1')->name('admin.reservations.save-hotel-collect');
    Route::get('reservations/{reservation}/expedia-collect', 'Admin\Reservations\ExpediaCollectController@review')
        ->name('admin.reservations.expedia-collect');
    Route::post('reservations/{reservation}/expedia-collect', 'Admin\Reservations\ExpediaCollectController@checkout')
        ->middleware('throttle:5,1')->name('admin.reservations.expedia-checkout');
    Route::post('reservations/resendLink', 'Admin\Reservations\ReservationsController@resendLink');
    Route::resource('visits', 'Admin\Visits\VisitsController', ['names' => 'admin.visits']);
    Route::resource('abandoned-carts', 'Admin\AbandonedCarts\AbandonedCartsController', ['names' => 'admin.abandoned_carts']);

    Route::resource('check-in', 'Admin\Reservations\ReservationsController', ['names' => 'admin.check-in']);
    Route::get('invoices/preview', 'Admin\Invoices\InvoicesController@preview')->name('admin.invoices.preview');

    Route::resource('invoices', 'Admin\Invoices\InvoicesController', ['names' => 'admin.invoices']);
    Route::post('/apartments/check-availability', 'Admin\Invoices\InvoicesController@checkAvailability')
        ->name('admin.apartments.checkAvailability');
    Route::get('invoices/{id}/download', 'Admin\Invoices\InvoicesController@download')->name('admin.nvoices.download');
    Route::get('invoices/{id}/send', 'Admin\Invoices\InvoicesController@dsend')->name('admin.invoices.send');
    Route::get('/invoices/{id}/download', 'Admin\Invoices\InvoicesController@download');
    Route::get('/invoices/{id}/send-receipt', 'Admin\Invoices\InvoicesController@sendReceipt');
    Route::get('/invoices/{id}/resend', 'Admin\Invoices\InvoicesController@resend');
    Route::get('/admin/invoices/export',  'Admin\Invoices\InvoicesController@export')->name('admin.invoices.export');
    Route::get('/admin/invoices/download-invoice',  'Admin\Invoices\InvoicesController@downloadInvoice')->name('admin.invoices.invoices');
    Route::get('/admin/invoices/email-report-invoices',  'Admin\Invoices\InvoicesController@emailReportInvoices')->name('admin.invoices.emailReportInvoices');


    Route::get('/admin/invoices/email-report', 'Admin\Invoices\InvoicesController@emailReport')->name('admin.invoices.emailReport');

    Route::resource('agents', 'Admin\Agents\AgentsController', ['names' => 'admin.agents']);

    Route::post('upload', 'Admin\Uploads\UploadsController@store');
    Route::get('delete/upload', 'Admin\Uploads\UploadsController@destroy');

    Route::post('upload/image', 'Admin\Image\ImagesController@store');
    Route::post('delete/image', 'Admin\Image\ImagesController@undo');

    Route::resource('banners', 'Admin\Design\BannersController', ['names' => 'banners']);
    Route::get('customers',  'Admin\Users\UsersController@customers')->name('customers');
    Route::resource('reviews',  'Admin\Reviews\ReviewsController', ['names' => 'reviews']);
    Route::resource('posts',  'Admin\Blog\BlogController', ['names' => 'posts']);

    Route::get('post/{post_id}/comments',  'Admin\Comments\CommentsController@comments');
    Route::delete('comments/{comment}',  'Admin\Comments\CommentsController@destroy');

    Route::resource('settings', 'Admin\Settings\SettingsController', ['names' => 'settings']);
    Route::get('account', 'Admin\Account\AccountsController@index')->name('admin_account');
    Route::get('account/filter', 'Admin\Account\AccountsController@index')->name('filter_sales');
    Route::resource('category', 'Admin\Category\CategoryController', ['names' => 'category']);
    Route::post('category/delete/image', 'Admin\Category\CategoryController@undo');

    Route::resource('location', 'Admin\Location\LocationController', ['names' => 'location']);
    Route::resource('media', 'Admin\Media\MediaController', ['names' => 'media']);

    Route::resource('galleries', 'Admin\Gallery\GalleryController', ['names' => 'admin.galleries']);
    Route::get('block', 'Admin\Block\BlockApartmentsController@block');
    Route::resource('blocks', 'Admin\Block\BlockApartmentsController', ['names' => 'admin.blocks']);

    Route::post('attributes/import', 'Admin\Attributes\AttributesController@import')->name('attributes.import');
    Route::resource('attributes', 'Admin\Attributes\AttributesController', ['names' => 'attributes']);
    Route::resource('rates', 'Admin\CurrencyRates\CurrencyRatesController', ['name' => 'rates']);
    Route::resource('vouchers', 'Admin\Vouchers\VouchersController', ['names' => 'vouchers']);
        Route::get('/apartments/sync', 'Admin\Apartments\ApartmentsController@syncApartmentToChannex')
            ->name('admin.apartments.sync');
    Route::resource('peak_periods', 'Admin\PeakPeriod\PeakPeriodController', ['names' => 'peak_periods']);
    Route::get('properties/apartment', 'Admin\Properties\PropertiesController@newRoom');
    Route::get('properties/sync', 'Admin\Properties\PropertiesController@syncPropertyToCannex');
    Route::post('properties/full-sync', 'Admin\Properties\PropertiesController@fullSyncToChannex')
        ->name('admin.properties.full_sync');
    Route::get('channex/minimum-stays', 'Admin\Channex\MinimumStayController@index')->name('admin.channex.minimum-stays.index');
    Route::post('channex/minimum-stays', 'Admin\Channex\MinimumStayController@store')->name('admin.channex.minimum-stays.store');
    Route::delete('channex/minimum-stays/{rule}', 'Admin\Channex\MinimumStayController@destroy')->whereNumber('rule')->name('admin.channex.minimum-stays.destroy');
    Route::post('channex/minimum-stays/{rule}/publish', 'Admin\Channex\MinimumStayController@publish')->whereNumber('rule')->name('admin.channex.minimum-stays.publish');
    Route::get('channex/ari-updates', 'Admin\Channex\CertificationController@ariIndex')
        ->name('admin.channex.ari_updates.index');
    Route::post('channex/ari-updates', 'Admin\Channex\CertificationController@queueAriUiBatch')
        ->name('admin.channex.ari_updates.queue');
    Route::get('channex/export/apartments', 'Admin\Channex\ExportController@downloadApartmentsSnapshot')
        ->name('admin.channex.export.apartments');
        Route::get('channex/certification/logs', 'Admin\Channex\CertificationController@index')
            ->name('admin.channex.certification.logs');
        Route::get('channex/certification/logs/{log}', 'Admin\Channex\CertificationController@show')
            ->name('admin.channex.certification.logs.show');
    Route::post('channex/certification/ari-batch', 'Admin\Channex\CertificationController@queueAriBatch')
        ->name('admin.channex.certification.ari_batch');

    Route::resource('properties', 'Admin\Properties\PropertiesController', ['names' => 'admin.properties']);
    Route::resource('apartments', 'Admin\Apartments\ApartmentsController', ['names' => 'admin.apartments']);
    Route::delete('room/{id}/delete', 'Admin\Rooms\RoomsController@destroy');
    Route::resource('category', 'Admin\Category\CategoryController', ['names' => 'category']);
    Route::post('category/delete/image', 'Admin\Category\CategoryController@undo');

    /* INFORMATION */
    Route::resource('pages', 'Information\InformationController', ['name' => 'pages']);
    /* INFORMATION */



    Route::post('logout',  'Auth\LoginController@logout')->name('admin_users_logout');
    Route::get('register', 'Admin\Users\UsersController@create')->name('create_admin_users');
    Route::post('register', 'Auth\RegisterController@register');
    Route::resource('users',  'Admin\Users\UsersController', ['names' => 'admin.users']);
    Route::resource('customers', 'Admin\Customers\CustomersController', ['name' => 'customers']);
    //Route::resource('templates', 'Admin\Templates\TemplatesController',['name'=>'templates']);

    Route::resource('promos',  'Admin\Promo\PromoController', ['names' => 'promos']);
    Route::get('promo-text/create/{id}',  'Admin\PromoText\PromoTextController@create')->name('create_promo_text');
    Route::get('promo-text/edit/{id}',   'Admin\PromoText\PromoTextController@edit')->name('edit_promo_text');
    Route::post('promo-text/edit/{id}',  'Admin\PromoText\PromoTextController@update');
    Route::post('promo-text/create/{id}',   'Admin\PromoText\PromoTextController@store');
    Route::get('promo-text/delete/{id}',   'Admin\PromoText\PromoTextController@destroy')->name('delete_promo_text');
    //Route::resource('services', 'Admin\Services\ServicesController',['names' =>'services']);
    Route::resource('requirements', 'Admin\Requirements\RequirementsController', ['names' => 'requirements']);
    Route::resource('facilities', 'Admin\Facilities\FacilitiesController', ['names' => 'facilities']);
});


// Browser-side country detection fallback. This route is intentionally
// outside CurrencyByIp so it can repair the session when the origin server
// cannot see the visitor's real public IP behind a reverse proxy.
Route::post('currency/location', 'CurrencyLocation\CurrencyLocationController@store')
    ->middleware('throttle:30,1')
    ->name('currency.location');


Route::group(['middleware' => ['currencyByIp', 'tracking', 'clearAvailabilityState']], function () {
    Route::get('/', 'HomeController@home');

    Route::get('/luxury-service-apartments-in-ikoyi', 'Apartments\ApartmentsController@apartments');
    Route::get('/luxury-service-apartments-in-lagos', 'HomeController@home');

    Route::get('home', 'HomeController@index');
    Route::get('account', 'Account\AccountController@index');
    Route::post('password/reset/link', 'Auth\ForgotPasswordController@sendResetLinkEmail');
    Route::post('reset/password', 'Auth\ForgotPasswordController@reset');
    Route::get('change/password', 'ChangePassword\ChangePasswordController@index');
    Route::post('change/password', 'ChangePassword\ChangePasswordController@index');
    Route::post('guests', 'Guests\GuestsController@store');
    Auth::routes();
    Route::get('register/listings', 'Auth\RegisterMerchantController@create');
    Route::post('register/listings', 'Auth\RegisterMerchantController@store');
    Route::get('accounts/apartments', 'Apartments\ApartmentsController@apartments');
    Route::get('login/{service}', 'Auth\SocialLoginController@redirect');
    Route::get('login/{service}/callback', 'Auth\SocialLoginController@callback');
    Route::post('abandoned-cart', 'AbandonedCart\AbandonedCartsController@store');
    Route::put('abandoned-cart/{id}', 'AbandonedCart\AbandonedCartsController@update');


    Route::post('login', 'Auth\LoginController@login');
    Route::get('pages/{information}', 'Information\InformationController@show');
    Route::get('apartments', 'Apartments\ApartmentsController@apartments');
    Route::get('apartments/in/{location}', 'Apartments\ApartmentsController@location');
    Route::resource('profile/bookings', 'ProfileBookings\\ProfileBookingsController');
    Route::get('profile/apartments', 'ProfileApartments\\ProfileApartmentsController@index');
    Route::get('profile/apartments/{property_id}', 'ProfileApartments\\ProfileApartmentsController@apartments');
    Route::resource('profile', 'Profile\\ProfileController', ['names' => 'profiles']);
    Route::get('apartment/{apartment}', 'Apartments\ApartmentsController@show')->name('apartments.show');
    Route::get('add/apartment', 'Properties\PropertiesController@addApartment');
    Route::post('check/apartment/availablility', 'Apartments\ApartmentsController@checkAvailability');
    Route::get('checkout/{room}', 'Checkout\CheckoutController@index');
    Route::get('book/{property}', 'Booking\BookingController@book');
    Route::post('book/delete/{id}', 'Booking\BookingController@destroy');
    Route::post('book/store', 'Booking\BookingController@store');
    Route::post('book/coupon', 'Booking\BookingController@coupon');
    Route::post('/api/saved', 'Api\Favorites\FavoritesController@store');
    Route::resource('reservations', 'Reservation\ReservationController', ['names' => 'reservations']);
    Route::get('get/location/{id}', 'Properties\PropertiesController@getLocation');
    Route::get('property/search', 'Properties\PropertiesController@search');
    Route::get('auto-complete', 'Properties\PropertiesController@autoComplete');
    Route::get('property/{property}', 'Properties\PropertiesController@show');
    Route::get('properties/{category}', 'Properties\PropertiesController@index');
    Route::get('check-in', 'SignUp\SignUpController@index');
    Route::post('check-in', 'SignUp\SignUpController@store');

    Route::get('listings', 'Listings\ListingsController@index');
    Route::post('webhook/github', 'WebHook\WebHookController@gitHub');
    Route::get('/experience',   'Pages\PageController@index');
    Route::get('/gallery',   'Pages\PageController@index');
    Route::get('/download-images',  'DownLoad\DownLoadController@index');
    Route::get('/download-images/{id}',  'DownLoad\DownLoadController@downloadImages');
    Route::get('/apartment/{id}/download-images', 'DownLoad\DownLoadController@downloadImages');


    Route::get('/about-us',  'Pages\PageController@index');
    // Route::get('/mapping_details',  'Pages\PageController@map');
    // Route::post('/mapping_details',  'Pages\PageController@map');


    Route::get('/contact-us', 'Pages\PageController@index');
    Route::get('/virtual-tour', 'Pages\PageController@index');
    Route::post('file/uploads', 'Uploads\UploadsController@upload');
    Route::get('qr-checkin', 'QrCode\\QrCodeController@generateQRCode');
});





Route::get('/mailable', function () {
    $user_reservation = App\Models\UserReservation::find(11);
    $settings = App\Models\SystemSetting::first();
    return new App\Mail\ReservationReceipt($user_reservation, $settings);
});

Route::get('/video-proxy/{videoPath}', function ($videoPath) {
    $disk = \Storage::disk('spaces');
    $videoPath = str_replace('|', '/', $videoPath); // encode slashes
    if (!$disk->exists($videoPath)) abort(404);

    return response($disk->get($videoPath))
        ->header('Content-Type', 'application/vnd.apple.mpegurl')
        ->header('Access-Control-Allow-Origin', '*');
})->where('videoPath', '.*');
