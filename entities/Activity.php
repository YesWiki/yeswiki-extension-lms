<?php

namespace YesWiki\Lms\Entity;

use Carbon\CarbonInterval;

/** One activity entry: a page of course content inside a module. */
class Activity extends CourseStructure
{
    private ?CarbonInterval $duration = null;
    private bool $durationLoaded = false;

    /** The title a learner sees: the displayed title when one is given, otherwise the entry's own. */
    public function getDisplayedTitle(): string
    {
        return $this->stringField($this->courseFields->displayedTitleProperty()) ?? $this->getTitle();
    }

    public function getDuration(): ?CarbonInterval
    {
        if (!$this->durationLoaded) {
            $minutes = $this->stringField($this->courseFields->durationProperty());
            $this->duration = $minutes !== null && ctype_digit(trim($minutes)) && (int)$minutes > 0
                ? $this->dateManager->createIntervalFromMinutes((int)$minutes)
                : null;
            $this->durationLoaded = true;
        }

        return $this->duration;
    }

    public function isAccessibleBy(?Learner $learner, Course $course, Module $module): bool
    {
        return ($learner && $learner->canAccessActivity($course, $module, $this))
            || (!$learner && $module->getStatus($course) == ModuleStatus::OPEN);
    }
}
