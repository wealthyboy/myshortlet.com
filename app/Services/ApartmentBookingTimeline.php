<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Support\Collection;

class ApartmentBookingTimeline
{
    public function summarize(Collection $stays, string $today): array
    {
        $stays = $stays->filter(static function (Reservation $stay) use ($today) {
            return $stay->checkin && $stay->checkout
                && $stay->checkin->toDateString() < $stay->checkout->toDateString()
                && $stay->checkout->toDateString() > $today;
        })->sortBy(static fn (Reservation $stay) => $stay->checkin->toDateString());

        $tonight = $stays->filter(static fn (Reservation $stay) => $stay->checkin->toDateString() <= $today);
        $current = $tonight->first(static fn (Reservation $stay) => ! $stay->is_blocked) ?? $tonight->first();
        $freeFrom = $today;
        $last = null;
        $next = null;

        foreach ($stays as $stay) {
            if ($stay->checkin->toDateString() > $freeFrom) {
                $next = $stay;
                break;
            }

            if ($stay->checkout->toDateString() > $freeFrom) {
                $freeFrom = $stay->checkout->toDateString();
                $last = $stay;
            }
        }

        return compact('current', 'freeFrom', 'last', 'next');
    }
}
