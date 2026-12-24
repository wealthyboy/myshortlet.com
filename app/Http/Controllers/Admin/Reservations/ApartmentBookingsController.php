<?php

namespace App\Http\Controllers\Admin\Reservations;

use App\Http\Controllers\Controller;
use App\Models\Apartment;
use App\Models\Reservation;
use App\Services\ApartmentBookingTimeline;

class ApartmentBookingsController extends Controller
{
    public function index(ApartmentBookingTimeline $timeline)
    {
        $today = now('Africa/Lagos')->toDateString();
        $apartments = Apartment::query()->with('property:id,name')->orderBy('name')->get(['id', 'name', 'property_id', 'allow']);
        $stays = $this->upcomingStays($apartments->modelKeys(), $today)->groupBy('apartment_id');

        $rows = $apartments->map(fn (Apartment $apartment) => [
            'apartment' => $apartment,
            'summary' => $timeline->summarize($stays->get($apartment->id, collect()), $today),
        ]);

        return view('admin.reservations.apartment-bookings.index', compact('rows', 'today'));
    }

    public function show(Apartment $apartment, ApartmentBookingTimeline $timeline)
    {
        $today = now('Africa/Lagos')->toDateString();
        $stays = $this->upcomingStays([$apartment->id], $today);
        $summary = $timeline->summarize($stays, $today);
        $upcoming = $stays->filter(static fn (Reservation $stay) => ! $stay->is_blocked
            && $stay->checkin && $stay->checkout
            && $stay->checkin->toDateString() > $today
            && $stay->checkout->toDateString() > $stay->checkin->toDateString())->values();
        $recent = $apartment->reservations()->occupiesInventory()
            ->where(function ($query) {
                $query->whereNull('is_blocked')->orWhere('is_blocked', false);
            })
            ->whereDate('checkin', '<=', $today)
            ->with(['user_reservation.guest_user', 'user_reservation.registered_user'])
            ->orderByDesc('checkin')->orderByDesc('id')->limit(5)->get();

        return view('admin.reservations.apartment-bookings.show', compact('apartment', 'summary', 'upcoming', 'recent', 'today'));
    }

    private function upcomingStays(array $apartmentIds, string $today)
    {
        return Reservation::query()->occupiesInventory()->whereIn('apartment_id', $apartmentIds)
            ->whereDate('checkout', '>', $today)
            ->with('user_reservation:id,invoice,ota_name,coming_from')
            ->orderBy('checkin')->orderBy('id')
            ->get(['id', 'apartment_id', 'user_reservation_id', 'checkin', 'checkout', 'is_blocked']);
    }
}
