@extends('admin.layouts.app')

@section('content')
<div class="card">
    <div class="card-content">
        <h4 class="card-title">Apartment Bookings</h4>
        <p>Booking status for {{ \Carbon\Carbon::parse($today)->format('j M Y') }} (Lagos). Select an apartment to see its last five bookings.</p>
        <p class="text-muted">A clear night has no reservation or manual block. It does not guarantee the apartment is open for online sale.</p>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr><th scope="col">Apartment</th><th scope="col">Tonight</th><th scope="col">First clear night</th><th scope="col">Next scheduled stay or block</th></tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $apartment = $row['apartment'];
                            $summary = $row['summary'];
                        @endphp
                        <tr>
                            <th scope="row">
                                <a href="{{ route('admin.reservations.apartment-bookings.show', ['apartment' => $apartment->id]) }}">{{ $apartment->name }}</a>
                                @if($apartment->property)<small class="text-muted"> · {{ $apartment->property->name }}</small>@endif
                                @unless($apartment->allow)<span class="label label-default">Offline</span>@endunless
                            </th>
                            <td>@include('admin.reservations.apartment-bookings.status', ['stay' => $summary['current']])</td>
                            <td>{{ $summary['current'] ? \Carbon\Carbon::parse($summary['freeFrom'])->format('j M Y') : 'Tonight' }}</td>
                            <td>{{ $summary['next'] ? $summary['next']->checkin->format('j M Y') . ($summary['next']->is_blocked ? ' (block)' : '') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No apartments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
