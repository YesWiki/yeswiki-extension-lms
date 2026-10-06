<?php

namespace YesWiki\Lms\Service;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use YesWiki\Kernel\Service\LanguageService;

/** Dates and durations as the LMS stores and shows them, in the language this request is served in. */
class DateManager
{
    public const TIME_FORMAT_WITH_COLONS = '%H:%I:%S';
    public const TIME_FORMAT_WITH_COLONS_FOR_IMPORT = 'H:i:s';
    public const DATETIME_FORMAT = 'Y-m-d H:i:s';
    public const LONG_DATE_ISOFORMAT = 'LL';
    public const LONG_DATETIME_ISOFORMAT = 'LLLL';

    public function __construct(private readonly LanguageService $languageService)
    {
    }

    public function createIntervalFromMinutes(int $minutes): CarbonInterval
    {
        return CarbonInterval::minutes($minutes)->cascade();
    }

    public function createIntervalFromString(string $durationString): ?CarbonInterval
    {
        try {
            return CarbonInterval::createFromFormat(self::TIME_FORMAT_WITH_COLONS_FOR_IMPORT, $durationString)->cascade();
        } catch (\Throwable) {
            return null;
        }
    }

    public function createDatetimeFromString(string $dateStr): ?Carbon
    {
        try {
            $date = Carbon::createFromFormat(self::DATETIME_FORMAT, $dateStr);
        } catch (\Throwable) {
            return null;
        }
        if (!$date instanceof Carbon) {
            return null;
        }

        return $this->localized($date);
    }

    /** "25:05:00" for a day and five minutes: the hours are never folded into days. */
    public function formatTimeWithColons(CarbonInterval $duration): string
    {
        return CarbonInterval::hours((int)floor($duration->totalHours))
            ->minutes($duration->minutes)
            ->seconds($duration->seconds)
            ->format(self::TIME_FORMAT_WITH_COLONS);
    }

    public function formatDatetime(Carbon $date): string
    {
        return $this->localized($date)->format(self::DATETIME_FORMAT);
    }

    public function formatLongDate(Carbon $date): string
    {
        return $this->localized($date)->isoFormat(self::LONG_DATE_ISOFORMAT);
    }

    public function formatLongDatetime(Carbon $date): string
    {
        return $this->localized($date)->isoFormat(self::LONG_DATETIME_ISOFORMAT);
    }

    public function diffToNowInReadableFormat(Carbon $date): string
    {
        return $this->diffDatesInReadableFormat($date, Carbon::now());
    }

    public function diffDatesInReadableFormat(Carbon $fromDate, Carbon $toDate): string
    {
        return $this->localized($toDate)->diffForHumans($fromDate, CarbonInterface::DIFF_ABSOLUTE);
    }

    private function localized(Carbon $date): Carbon
    {
        $copy = $date->copy();
        $copy->locale($this->languageService->preferredLanguage());

        return $copy;
    }
}
