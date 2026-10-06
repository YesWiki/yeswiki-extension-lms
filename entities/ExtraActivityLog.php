<?php

namespace YesWiki\Lms\Entity;

use Carbon\Carbon;
use Carbon\CarbonInterval;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\DateManager;

/** A workshop, webinar or other activity held outside the wiki, logged for the learners who attended it. */
class ExtraActivityLog implements \JsonSerializable
{
    /** @var list<string> */
    private array $registeredLearnerNames = [];

    public function __construct(
        private readonly DateManager $dateManager,
        private readonly string $tag,
        private readonly string $title,
        private readonly string $relatedLink,
        private readonly Carbon $date,
        private readonly CarbonInterval $elapsedTime,
        private readonly Course $course,
        private readonly ?Module $module = null,
    ) {
    }

    /** Read back from the JSON a triple stores, or null when it is incomplete or names a course that is gone. */
    public static function createFromJSON(string $json, CourseManager $courseManager, DateManager $dateManager): ?ExtraActivityLog
    {
        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['tag']) || empty($data['title']) || empty($data['date']) || empty($data['elapsedTime']) || empty($data['course'])) {
            return null;
        }
        $date = $dateManager->createDatetimeFromString((string)$data['date']);
        $elapsedTime = $dateManager->createIntervalFromString((string)$data['elapsedTime']);
        $course = $courseManager->getCourse((string)$data['course']);
        if ($date === null || $elapsedTime === null || $course === null) {
            return null;
        }

        return new ExtraActivityLog(
            $dateManager,
            (string)$data['tag'],
            (string)$data['title'],
            (string)($data['relatedLink'] ?? ''),
            $date,
            $elapsedTime,
            $course,
            !empty($data['module']) ? $courseManager->getModule((string)$data['module']) : null,
        );
    }

    public function getTag(): string
    {
        return $this->tag;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getRelatedLink(): string
    {
        return $this->relatedLink;
    }

    public function getDate(): Carbon
    {
        return $this->date;
    }

    public function getEndDate(): Carbon
    {
        return $this->date->copy()->add($this->elapsedTime);
    }

    public function getFormattedDate(): string
    {
        return $this->dateManager->formatDatetime($this->date);
    }

    public function getElapsedTime(): CarbonInterval
    {
        return $this->elapsedTime;
    }

    public function getFormattedElapsedTime(): string
    {
        return $this->dateManager->formatTimeWithColons($this->elapsedTime);
    }

    public function getDuration(): int
    {
        return (int)$this->elapsedTime->totalMinutes;
    }

    /** @return list<string> */
    public function getRegisteredLearnerNames(): array
    {
        return $this->registeredLearnerNames;
    }

    public function addLearnerName(string $learnerName): bool
    {
        if (in_array($learnerName, $this->registeredLearnerNames, true)) {
            return false;
        }
        $this->registeredLearnerNames[] = $learnerName;

        return true;
    }

    public function removeLearnerName(string $learnerName): bool
    {
        if (!in_array($learnerName, $this->registeredLearnerNames, true)) {
            return false;
        }
        $this->registeredLearnerNames = array_values(array_filter($this->registeredLearnerNames, fn ($name) => $name !== $learnerName));

        return true;
    }

    public function getCourse(): Course
    {
        return $this->course;
    }

    public function getModule(): ?Module
    {
        return $this->module;
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return [
            'tag' => $this->tag,
            'title' => $this->title,
            'relatedLink' => $this->relatedLink,
            'date' => $this->getFormattedDate(),
            'elapsedTime' => $this->getFormattedElapsedTime(),
            'course' => $this->course->getTag(),
        ] + ($this->module !== null ? ['module' => $this->module->getTag()] : []);
    }
}
