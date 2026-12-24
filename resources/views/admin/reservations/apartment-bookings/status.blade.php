@if($stay)
    <span class="label {{ $stay->is_blocked ? 'label-warning' : 'label-danger' }}">{{ $stay->is_blocked ? 'Blocked' : 'Booked' }}</span>
@else
    <span class="label label-success">No booking or block</span>
@endif
