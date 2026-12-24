@extends('admin.layouts.app')

@section('content')
<div class="card">
    <div class="card-content">
        <h4 class="card-title">Channel Minimum Stays</h4>
        @include('admin.errors.errors')
        @if(isset($problem))
            <p class="alert alert-warning">{{ $problem }}</p>
        @else
            <p>Applies to check-ins on the selected dates, inclusive. Direct bookings and existing reservations are unchanged.</p>
            <p>Only mapped, writable rates are covered. A higher minimum still applies. Submission to Channex does not confirm delivery to the OTA.</p>
            @php
                $channels = collect($report['channels']);
                $rooms = collect($report['rooms'])->keyBy('id');
                $available = $channels->filter(fn ($channel) => !$channel['unavailable_reason'] && !in_array($channel['publication_status'], ['queued', 'syncing']));
            @endphp
            @forelse($channels as $channel)
                <p><strong>{{ $channel['channel'] === 'BookingCom' ? 'Booking.com' : $channel['channel'] }}:</strong>
                    {{ $channel['unavailable_reason'] ?: str_replace('_', ' ', $channel['publication_status'] ?: 'Ready') }}
                    {{ $channel['error_reference'] ?: '' }}
                </p>
                @if(!$channel['unavailable_reason'] && !empty($channel['all_rooms_unavailable_reason']))
                    <p>Individual apartments only. {{ $channel['all_rooms_unavailable_reason'] }}</p>
                @endif
            @empty
                <p>No supported channels configured on this property.</p>
            @endforelse
            @if($available->isNotEmpty())
                <form method="post" action="{{ route('admin.channex.minimum-stays.store') }}">
                    @csrf
                    <div class="row">
                        <div class="col-md-3"><label for="channel">Channel</label>
                            <select class="form-control" id="channel" name="channel" required>
                                <option value="">Choose a channel</option>
                                @foreach($available as $channel)
                                    <option value="{{ $channel['channel'] }}">{{ $channel['channel'] === 'BookingCom' ? 'Booking.com' : $channel['channel'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3"><label for="room">Apartment</label>
                            <select class="form-control" id="room" name="room_type_id" required>
                                <option value="">Choose an apartment</option>
                                <option value="all">All mapped apartments</option>
                                @foreach($rooms as $room)
                                    <option value="{{ $room['id'] }}">{{ $room['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2"><label for="starts">First check-in</label><input class="form-control" id="starts" name="starts_on" type="date" min="{{ $report['today'] }}" value="{{ old('starts_on') }}" required></div>
                        <div class="col-md-2"><label for="ends">Last check-in</label><input class="form-control" id="ends" name="ends_on" type="date" min="{{ $report['today'] }}" value="{{ old('ends_on') }}" required></div>
                        <div class="col-md-2"><label for="nights">Minimum nights</label><input class="form-control" id="nights" name="min_stay_arrival" type="number" min="1" max="65535" value="{{ old('min_stay_arrival', 14) }}" required></div>
                    </div>
                    <button class="btn btn-primary">Save and publish</button>
                </form>
            @endif
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr><th>Channel</th><th>Apartment</th><th>Check-in dates</th><th>Minimum nights</th><th>Actions</th></tr></thead>
                    <tbody>
                    @forelse($report['data'] as $rule)
                        <tr>
                            <td>{{ $rule['channel'] }}</td>
                            <td>{{ $rule['room_type_id'] === null ? 'All mapped apartments' : ($rooms[$rule['room_type_id']]['name'] ?? 'Apartment #'.$rule['room_type_id']) }}</td>
                            <td>{{ substr($rule['starts_on'], 0, 10) }} – {{ substr($rule['ends_on'], 0, 10) }}</td>
                            <td>{{ $rule['min_stay_arrival'] }}</td>
                            <td>
                                @if(!$rule['is_active']) Pending removal @endif
                                @if($available->contains('channel', $rule['channel']) && substr($rule['ends_on'], 0, 10) >= $report['today'])
                                    <form method="post" action="{{ route('admin.channex.minimum-stays.publish', $rule['id']) }}">@csrf<button class="btn btn-xs btn-default">Republish</button></form>
                                @endif
                                @if($rule['is_active'])
                                    <form method="post" action="{{ route('admin.channex.minimum-stays.destroy', $rule['id']) }}">@csrf @method('DELETE')<button class="btn btn-xs btn-danger" onclick="return confirm('Remove this minimum stay rule?')">Remove</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No minimum stay rules saved.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
