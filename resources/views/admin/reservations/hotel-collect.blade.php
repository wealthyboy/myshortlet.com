@php
    $payments = app(\App\Services\ChannexPro\HotelCollectPayments::class);
    $requestPayment = $payments->forAdmin($booking);
    $expedia = strcasecmp(trim((string) $booking->ota_name), 'Expedia') === 0;
@endphp
@if($expedia)
    <a class="btn btn-primary btn-sm" href="{{ route('admin.reservations.expedia-collect', $booking->id) }}">Expedia Collect</a>
@elseif($payments->needsConfirmation($booking))
    <a class="btn btn-success btn-sm" href="{{ route('admin.reservations.confirm-hotel-collect', $booking->id) }}">Hotel Collect · Verify</a>
@endif
@if($requestPayment)
    @if($requestPayment->status === 'paid')
        <span class="text-success">Paystack paid · {{ $requestPayment->currency }} {{ number_format($requestPayment->amount_minor / 100, 2) }}</span>
    @elseif($requestPayment->status === 'pending' && $requestPayment->expires_at->isFuture())
        <a class="btn btn-success btn-sm" href="{{ $payments->link($requestPayment) }}" target="_blank" rel="noopener noreferrer">Collect payment</a>
    @elseif(in_array($requestPayment->status, ['pending', 'expired'], true) && !$requestPayment->authorization_url)
        <button type="submit" form="hotel-collect-renew" formaction="{{ route('admin.reservations.collect-payment', $booking->id) }}" formtarget="_blank" class="btn btn-success btn-sm">Collect payment</button>
    @else
        <span class="text-warning">Check payment with Finance before collecting</span>
    @endif
@endif
