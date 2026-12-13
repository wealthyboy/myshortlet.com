<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

final class AdminDate
{
    private const DATE = 'jS F Y';
    private const TIMESTAMP = 'jS F Y, g:i:s A';

    public static function date($value): string
    {
        $date = self::parse($value);

        return $date ? $date->format(self::DATE) : '—';
    }

    public static function timestamp($value): string
    {
        $date = self::parse($value);

        return $date ? $date->format(self::TIMESTAMP) : '—';
    }

    public static function range($start, $end): string
    {
        $from = self::parse($start);
        $to = self::parse($end);

        if (!$from || !$to) {
            return self::date($from ?? $to);
        }

        if ($from->toDateString() === $to->toDateString()) {
            return $from->format(self::DATE);
        }

        $startFormat = $from->isSameMonth($to) ? 'jS' : self::DATE;

        return $from->format($startFormat).' - '.$to->format(self::DATE);
    }

    private static function parse($value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (!is_string($value) || trim($value) === '' || substr($value, 0, 10) === '0000-00-00') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (InvalidArgumentException $error) {
            return null;
        }
    }
}
