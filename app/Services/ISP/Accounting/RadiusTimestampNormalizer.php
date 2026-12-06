<?php

namespace App\Services\ISP\Accounting;

use Illuminate\Support\Carbon;
use Throwable;

class RadiusTimestampNormalizer
{
    public function parse(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        $timezone = config('app.timezone', 'Asia/Jakarta');

        try {
            $timestamp = is_numeric($value)
                ? Carbon::createFromTimestamp((int) $value, $timezone)
                : Carbon::parse($value, $timezone);

            return $timestamp->setTimezone($timezone);
        } catch (Throwable) {
            return null;
        }
    }
}
