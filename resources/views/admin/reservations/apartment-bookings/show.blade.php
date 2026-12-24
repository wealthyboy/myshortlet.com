@extends('admin.layouts.app')

@section('content')
<p><a href="{{ route('admin.reservations.apartment-bookings.index') }}">&larr; All apartment bookings</a></p>
<div class="card">
    <div class="card-content">
        <h4 class="card-title">{{ $apartment->name }} — Booking history</h4>
        <p>Tonight: @include('admin.reservations.apartment-bookings.status', ['stay' => $summary['current']])</p>
        <p><strong>First clear night:</strong> {{ $summary['current'] ? \Carbon\Carbon::parse($summary['freeFrom'])->format('j M Y') : 'Tonight' }}</p>
        @if($summary['last'])
            @php
                $last = $summary['last'];
            @endphp
            <p><strong>{{ $last->is_blocked ? 'Block' : 'Booking' }} before the apartment clears:</strong>
                <a href="{{ route('admin.reservations.show', ['reservation' => $last->user_reservation_id]) }}">{{ $last->user_reservation->invoice ?: 'Reservation #'.$last->user_reservation_id }}</a>
                · {{ $last->checkin->format('j M Y') }} to {{ $last->checkout->format('j M Y') }}
            </p>
        @endif
        @if($summary['next'])
            <p><strong>Next after the gap:</strong> {{ $summary['next']->checkin->format('j M Y') }}{{ $summary['next']->is_blocked ? ' (block)' : '' }}</p>
        @endif
        <p class="text-muted">A clear night means no reservation or manual block, not an online availability guarantee.</p>

        <h5>Upcoming bookings</h5>
        <p class="text-muted">Future check-ins, earliest first. Cancelled stays and manual blocks aren’t included.</p>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead><tr><th scope="col">Booking</th><th scope="col">Source</th><th scope="col">Check-in</th><th scope="col">Check-out</th></tr></thead>
                <tbody>
                    @forelse($upcoming as $stay)
                        <tr>
                            <th scope="row"><a href="{{ route('admin.reservations.show', ['reservation' => $stay->user_reservation_id]) }}">{{ $stay->user_reservation->invoice ?: 'Reservation #'.$stay->user_reservation_id }}</a></th>
                            <td>{{ $stay->user_reservation->ota_name ?: ($stay->user_reservation->coming_from ?: '—') }}</td>
                            <td>{{ $stay->checkin->format('j M Y') }}</td>
                            <td>{{ $stay->checkout->format('j M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No upcoming bookings for this apartment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h5>Last five bookings</h5>
        <p class="text-muted">Past and current stays, newest check-in first. Cancelled stays and manual blocks aren’t included.</p>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead><tr><th scope="col">Booking</th><th scope="col">Guest</th><th scope="col">Source</th><th scope="col">Check-in</th><th scope="col">Check-out</th></tr></thead>
                <tbody>
                    @forelse($recent as $stay)
                        @php
                            $booking = $stay->user_reservation;
                            $guest = $booking->guest_user ?? $booking->registered_user;
                        @endphp
                        <tr>
                            <th scope="row"><a href="{{ route('admin.reservations.show', ['reservation' => $booking->id]) }}">{{ $booking->invoice ?: 'Reservation #'.$booking->id }}</a></th>
                            <td>{{ $guest ? trim($guest->name.' '.$guest->last_name) : '—' }}</td>
                            <td>{{ $booking->ota_name ?: ($booking->coming_from ?: '—') }}</td>
                            <td>{{ $stay->checkin->format('j M Y') }}</td>
                            <td>{{ optional($stay->checkout)->format('j M Y') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No past or current bookings for this apartment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
