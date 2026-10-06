<?php

namespace YesWiki\Lms\Entity;

/** Progress records: each has `username`, `course`, `module`, `log_time`, and `activity` unless it is the module's own, maybe `elapsed_time`. */
class Progresses extends TimeLogs
{
    /** @var list<array<string, mixed>> */
    protected array $values;

    /** @param array<array-key, array<string, mixed>> $values */
    public function __construct(array $values)
    {
        parent::__construct(array_values($values));
    }

    /** @return list<string> */
    public function getAllUsernames(): array
    {
        return array_values(array_unique(array_map('strval', array_column($this->values, 'username'))));
    }

    /** @return array<string, mixed>|null */
    public function getProgressForActivityOrModuleForLearner(Learner $learner, Course $course, Module $module, ?Activity $activity): ?array
    {
        foreach ($this->values as $value) {
            if (($value['username'] ?? null) === $learner->getUsername()
                && ($value['course'] ?? null) === $course->getTag()
                && ($value['module'] ?? null) === $module->getTag()
                && (
                    (!$activity && !isset($value['activity']))
                    || ($activity && ($value['activity'] ?? null) === $activity->getTag())
                )
            ) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Who finished $activity: the next activity of the module has a progress, or, for the module's last one, the activity itself has.
     *
     * @return list<string>
     */
    public function getUsernamesForFinishedActivity(Course $course, Module $module, Activity $activity): array
    {
        if (!$course->hasModule($module->getTag()) || !$module->hasActivity($activity->getTag())) {
            return [];
        }
        $witnessTag = $activity->getTag() !== $module->getLastActivityTag()
            ? $module->getNextActivity($activity->getTag())?->getTag()
            : $activity->getTag();

        $progresses = new Progresses(array_filter(
            $this->values,
            fn (array $value) => ($value['course'] ?? null) === $course->getTag()
                && ($value['module'] ?? null) === $module->getTag()
                && isset($value['activity']) && $value['activity'] === $witnessTag
        ));

        return $progresses->getAllUsernames();
    }
}
