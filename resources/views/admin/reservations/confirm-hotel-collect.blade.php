@extends('admin.layouts.app')
@section('content')
<div class="card">
    <div class="card-content">
        <h3>Verify Hotel Collect · {{ $booking->invoice }}</h3>
        <p>{{ $booking->ota_name }} · {{ $booking->currency_code }} {{ number_format($booking->total, 2) }}</p>
        <p>The channel did not specify who collects payment. Check the reservation in the channel portal before continuing.</p>
        <form method="post" action="{{ route('admin.reservations.save-hotel-collect', $booking->id) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $booking->channex_last_revision_id }}">
            <label for="reference">Reservation reference</label>
            <input id="reference" name="reference" class="form-control" required>
            <label><input type="checkbox" required name="confirmed" value="1">
                I verified that the property collects payment and the full amount shown is still unpaid.</label>
            <div><button class="btn btn-primary" type="submit">Open guest payment page</button></div>
        </form>
        <a href="{{ route('admin.reservations.show', $booking->id) }}">Back to reservation</a>
    </div>
</div>
@endsection
