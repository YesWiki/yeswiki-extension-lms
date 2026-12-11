<?php


namespace YesWiki\Lms\Service;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Exception;
use YesWiki\Wiki;

class DateManager
{
    public const TIME_FORMAT_WITH_COLONS = '%H:%I:%S';
    public const TIME_FORMAT_WITH_COLONS_FOR_IMPORT = 'H:i:s';
    public const DATETIME_FORMAT = 'Y-m-d H:i:s';
    public const LONG_DATE_ISOFORMAT = 'LL';
    public const LONG_DATETIME_ISOFORMAT = 'LLLL';
    protected $config;

    /**
     * DateManager constructor
     * @param Wiki $wiki the injected Wiki instance
     */
    public function __construct(Wiki $wiki)
    {
        $this->config = $wiki->config;
    }

    public function createIntervalFromMinutes(int $minutes): CarbonInterval
    {
        return CarbonInterval::minutes($minutes)->cascade();
    }

    public function createIntervalFromString(string $durationString): ?CarbonInterval
    {
        try {
            return CarbonInterval::createFromFormat(
                self::TIME_FORMAT_WITH_COLONS_FOR_IMPORT,
                $durationString
            )->cascade();
        } catch (Exception $e) {
            return null;
        }
    }

    public function createDatetimeFromString(string $dateStr): ?Carbon
    {
        $date = Carbon::createFromFormat(self::DATETIME_FORMAT, $dateStr);
        if (!$date) {
            return null;
        }
        $date->locale($GLOBALS['prefered_language']);
        return $date;
    }

    /** The duration as hours, minutes and seconds, with days counted in hours (25:05:00). */
    public function formatTimeWithColons(CarbonInterval $duration): string
    {
        return CarbonInterval::hours((int)floor($duration->totalHours))
            ->minutes($duration->minutes)
            ->seconds($duration->seconds)
            ->format(self::TIME_FORMAT_WITH_COLONS);
    }

    public function formatDatetime(Carbon $date): string
    {
        return $date->locale($GLOBALS['prefered_language'])->format(self::DATETIME_FORMAT);
    }

    public function formatLongDate(Carbon $date): string
    {
        return $date->locale($GLOBALS['prefered_language'])->isoFormat(self::LONG_DATE_ISOFORMAT);
    }

    public function formatLongDatetime(Carbon $date): string
    {
        return $date->locale($GLOBALS['prefered_language'])->isoFormat(self::LONG_DATETIME_ISOFORMAT);
    }

    public function diffToNowInReadableFormat(Carbon $date): string
    {
        return $this->diffDatesInReadableFormat($date, Carbon::now());
    }

    public function diffDatesInReadableFormat(Carbon $fromDate, Carbon $toDate): string
    {
        return $toDate->locale($GLOBALS['prefered_language'])->DiffForHumans(
            $fromDate,
            CarbonInterface::DIFF_ABSOLUTE
        );
    }
}
