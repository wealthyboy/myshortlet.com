<?php

namespace App\Http\Controllers\Admin\Reservations;

use App\Http\Controllers\Controller;
use App\Http\Controllers\OtaPaymentController;
use App\Models\UserReservation;
use App\Services\ChannexPro\ExpediaCollectPayments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ExpediaCollectController extends Controller
{
    private function booking(Request $request, int $id, ExpediaCollectPayments $payments): UserReservation
    {
        abort_unless(data_get($request->user(), 'users_permission.permission.name') === 'Super User', 403);
        $stay = UserReservation::findOrFail($id);
        abort_unless($payments->eligible($stay), 403);
        return $stay;
    }

    public function review(Request $request, int $reservation, ExpediaCollectPayments $payments)
    {
        $stay = UserReservation::with(['guest_user', 'reservations.apartment'])->findOrFail($reservation);
        abort_unless(strcasecmp(trim((string) $stay->ota_name), 'Expedia') === 0, 404);
        $canCharge = data_get($request->user(), 'users_permission.permission.name') === 'Super User';
        $eligible = $payments->eligible($stay);
        $ready = Schema::hasColumn('ota_payment_requests', 'collection_type');
        $payment = $ready && $canCharge ? $stay->otaPayment : null;
        $enabled = $ready && $payments->enabled($stay) && filter_var($request->user()->email, FILTER_VALIDATE_EMAIL);
        $amountMinor = $payment && $payment->isExpediaCollect() ? $payment->amount_minor : $payments->verifiedPayout($stay);
        return response()->view('admin.reservations.expedia-collect', compact('stay', 'payment', 'enabled', 'ready', 'canCharge', 'eligible', 'amountMinor'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function checkout(Request $request, int $reservation, ExpediaCollectPayments $payments, OtaPaymentController $checkout)
    {
        $stay = $this->booking($request, $reservation, $payments);
        abort_unless(Schema::hasColumn('ota_payment_requests', 'collection_type'), 503);
        $data = $request->validate([
            'expedia_reference' => 'required|string|max:255', 'revision' => 'required|uuid',
            'currency' => 'required|string|size:3', 'amount_minor' => 'required|integer|min:1',
            'payout' => 'prohibited',
            'confirmed' => data_get($stay->pricing_snapshot, 'channexpro.payment_collect') === 'ota' ? 'sometimes|accepted' : 'accepted',
        ]);
        $staff = $request->user();
        abort_unless(filter_var($staff->email, FILTER_VALIDATE_EMAIL), 422);
        $payment = $payments->prepare($stay, $data, $staff->id, $staff->email);
        return $checkout->initializeExpedia($payment->reference, $staff->id, $request->expectsJson());
    }
}
