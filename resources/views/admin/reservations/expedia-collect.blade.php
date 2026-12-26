@extends('admin.layouts.app')
@section('content')
<div class="card">
    <div class="card-content">
        <h3 class="card-title">Expedia Collect · {{ $stay->invoice }}</h3>
        <p>Use the Expedia virtual card only. Do not charge the guest or send them this link.</p>
        <p>In <a href="https://www.expediapartnercentral.com/" target="_blank" rel="noopener noreferrer">Expedia Partner Central</a>,
            open this reservation and check <strong>Amount to charge Expedia Group</strong>.
            Confirm the card is active and has not already been charged.</p>
        <p>AVM reservation total: {{ $stay->currency_code }} {{ number_format($stay->total, 2) }}.
            This is a reference only, not a verified payout.</p>
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        @if(!$canCharge)
            <p class="text-warning">A Super User must open Paystack for this reservation.</p>
        @elseif(!$ready)
            <p class="text-warning">The Expedia payment ledger upgrade is required.</p>
        @elseif($payment && $payment->isExpediaCollect() && $payment->status === 'paid')
            <p class="text-success">Paystack verified {{ $payment->currency }} {{ number_format($payment->amount_minor / 100, 2) }}.</p>
        @elseif($payment && (!$payment->isExpediaCollect() || $payment->status !== 'pending'
            || !$payment->expires_at->isFuture() || (int) $payment->issued_by !== (int) auth()->id()))
            <p class="text-warning">A payment record already exists. Check with Finance before charging again.</p>
        @elseif(!$eligible)
            <p class="text-warning">This booking is not eligible for an Expedia card charge. Check its collection method and current reservation details.</p>
        @elseif(!$enabled)
            <p class="text-warning">Checkout is disabled. Confirm Paystack authorizes merchant-entered Expedia virtual cards
                in {{ $stay->currency_code }} for this account before enabling it.</p>
        @else
            @if(session('payment_status') === 'unconfirmed')
                <p class="text-warning">Payment not confirmed. Check Paystack before retrying.</p>
            @endif
            <form method="post" action="{{ route('admin.reservations.expedia-checkout', $stay->id) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $stay->channex_last_revision_id }}">
                <input type="hidden" name="currency" value="{{ $stay->currency_code }}">
                <input type="hidden" name="expedia_reference" value="{{ $stay->invoice }}">
                <div class="form-group">
                    <label for="expedia-payout">Amount to charge Expedia Group ({{ $stay->currency_code }})</label>
                    <input id="expedia-payout" class="form-control" name="payout" type="number" min="0.01" step="0.01"
                        value="{{ $payment ? number_format($payment->amount_minor / 100, 2, '.', '') : '' }}" required>
                </div>
                <div><button type="submit" name="confirmed" value="1" class="btn btn-primary">
                    {{ $payment ? 'Resume Paystack checkout' : 'Continue to Paystack · Expedia virtual card' }}
                </button></div>
            </form>
        @endif
        <a href="{{ route('admin.reservations.show', $stay->id) }}">Back to reservation</a>
    </div>
</div>
@endsection
