<?php

namespace YesWiki\Lms\Entity;

use Carbon\Carbon;
use Carbon\CarbonInterval;

/** One module entry: an ordered list of activities, opened or closed for a course's learners. */
class Module extends CourseStructure
{
    /** @var list<Activity>|null */
    private ?array $activities = null;
    private ?CarbonInterval $duration = null;
    private bool $durationLoaded = false;
    private ?int $status = null;

    /** @return list<Activity> */
    public function getActivities(): array
    {
        if ($this->activities === null) {
            $this->activities = array_map(
                fn (string $tag) => new Activity($this->courseFields, $this->entryManager, $this->dateManager, $tag),
                $this->linkedTags($this->courseFields->activitiesProperty())
            );
        }

        return $this->activities;
    }

    public function hasActivity(string $activityTag): bool
    {
        return $this->getActivity($activityTag) !== null;
    }

    public function getActivity(string $activityTag): ?Activity
    {
        foreach ($this->getActivities() as $activity) {
            if ($activity->getTag() === $activityTag) {
                return $activity;
            }
        }

        return null;
    }

    public function getPreviousActivity(string $activityTag): ?Activity
    {
        $index = $this->indexOf($activityTag);

        return $index === null ? null : ($this->getActivities()[$index - 1] ?? null);
    }

    public function getNextActivity(string $activityTag): ?Activity
    {
        $index = $this->indexOf($activityTag);

        return $index === null ? null : ($this->getActivities()[$index + 1] ?? null);
    }

    public function getFirstActivityTag(): ?string
    {
        return ($this->getActivities()[0] ?? null)?->getTag();
    }

    public function getLastActivityTag(): ?string
    {
        return $this->getLastActivity()?->getTag();
    }

    public function getLastActivity(): ?Activity
    {
        $activities = $this->getActivities();

        return $activities === [] ? null : $activities[count($activities) - 1];
    }

    public function getDuration(): ?CarbonInterval
    {
        if (!$this->durationLoaded) {
            $count = CarbonInterval::minutes(0);
            foreach ($this->getActivities() as $activity) {
                if ($activity->getDuration()) {
                    $count = $count->add($activity->getDuration());
                }
            }
            $this->duration = $count->totalMinutes != 0 ? $count->cascade() : null;
            $this->durationLoaded = true;
        }

        return $this->duration;
    }

    /** Where the module stands in $course; admins navigate through closed modules anyway, which Learner decides. */
    public function getStatus(Course $course): int
    {
        if ($this->status === null) {
            if ($this->getActivities() === []) {
                $this->status = ModuleStatus::UNKNOWN;
            } elseif (!$this->isEnabled()) {
                $this->status = ModuleStatus::CLOSED;
            } else {
                $opening = $this->getOpeningDate();
                $this->status = $opening !== null && Carbon::now()->lte($opening) ? ModuleStatus::TO_BE_OPEN : ModuleStatus::OPEN;
            }
        }

        return $this->status;
    }

    public function getOpeningDate(): ?Carbon
    {
        $value = $this->stringField($this->courseFields->openingDateProperty());
        if ($value === null) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function isAccessibleBy(?Learner $learner, Course $course): bool
    {
        return ($learner && $learner->canAccessModule($course, $this))
            || (!$learner && $this->getStatus($course) == ModuleStatus::OPEN);
    }

    public function getDescription(): ?string
    {
        return $this->stringField($this->courseFields->descriptionProperty($this->getFormId()));
    }

    public function isEnabled(): bool
    {
        return $this->stringField($this->courseFields->moduleEnabledProperty()) !== 'non';
    }

    private function indexOf(string $activityTag): ?int
    {
        foreach ($this->getActivities() as $index => $activity) {
            if ($activity->getTag() === $activityTag) {
                return $index;
            }
        }

        return null;
    }
}
