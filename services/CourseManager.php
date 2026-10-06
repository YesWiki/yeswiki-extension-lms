<?php

namespace YesWiki\Lms\Service;

use YesWiki\Content\Service\EntryManager;
use YesWiki\Lms\Entity\Activity;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\CourseStructure;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;

/** Courses, modules and activities, read from their entries. */
class CourseManager
{
    public function __construct(
        private readonly EntryManager $entryManager,
        private readonly CourseFields $courseFields,
        private readonly DateManager $dateManager,
        private readonly LmsConfig $config,
    ) {
    }

    public function getActivity(string $entryTag): ?Activity
    {
        $entry = $this->entryOfForm($entryTag, $this->config->activityFormId());

        return $entry === null ? null : new Activity($this->courseFields, $this->entryManager, $this->dateManager, $entryTag, $entry);
    }

    /** An activity known by its tag only, its entry read when first needed. */
    public function activityByTag(string $entryTag): Activity
    {
        return new Activity($this->courseFields, $this->entryManager, $this->dateManager, $entryTag);
    }

    public function getModule(string $entryTag): ?Module
    {
        $entry = $this->entryOfForm($entryTag, $this->config->moduleFormId());

        return $entry === null ? null : new Module($this->courseFields, $this->entryManager, $this->dateManager, $entryTag, $entry);
    }

    public function getCourse(string $entryTag): ?Course
    {
        $entry = $this->entryOfForm($entryTag, $this->config->courseFormId());

        return $entry === null ? null : $this->courseFromEntry($entry);
    }

    /** @param array<string, mixed> $entry */
    public function courseFromEntry(array $entry): Course
    {
        return new Course($this->courseFields, $this->entryManager, $this->dateManager, (string)($entry['tag'] ?? ''), $entry);
    }

    /** @param array<string, mixed> $entry */
    public function moduleFromEntry(array $entry): Module
    {
        return new Module($this->courseFields, $this->entryManager, $this->dateManager, (string)($entry['tag'] ?? ''), $entry);
    }

    /** @param array<string, mixed> $entry */
    public function activityFromEntry(array $entry): Activity
    {
        return new Activity($this->courseFields, $this->entryManager, $this->dateManager, (string)($entry['tag'] ?? ''), $entry);
    }

    /**
     * Every course, oldest first.
     *
     * @return list<Course>
     */
    public function getAllCourses(): array
    {
        $entries = array_values($this->entryManager->search(['formsIds' => [$this->config->courseFormId()]]));
        usort($entries, fn (array $a, array $b) => strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? '')) ?: strcmp((string)$a['tag'], (string)$b['tag']));

        return array_map(fn (array $entry) => $this->courseFromEntry($entry), $entries);
    }

    /** @param array<string, mixed> $entry */
    public function isActivityEntry(array $entry): bool
    {
        return (string)($entry['form_id'] ?? '') === $this->config->activityFormId();
    }

    /** @param array<string, mixed> $entry */
    public function isModuleEntry(array $entry): bool
    {
        return (string)($entry['form_id'] ?? '') === $this->config->moduleFormId();
    }

    /** @param array<string, mixed> $entry */
    public function isCourseEntry(array $entry): bool
    {
        return (string)($entry['form_id'] ?? '') === $this->config->courseFormId();
    }

    /** The tag of the last activity of $module the learner opened without a gap, null if none. */
    public function getLastAccessibleActivityTagForLearner(Learner $learner, Course $course, Module $module): ?string
    {
        $lastOpened = null;
        foreach ($module->getActivities() as $activity) {
            if (!$activity->isAccessibleBy($learner, $course, $module) || !$learner->hasOpened($course, $module, $activity)) {
                break;
            }
            $lastOpened = $activity;
        }

        return $lastOpened?->getTag();
    }

    /**
     * Where an activity sits: each course holding it, each course and module, each module.
     *
     * @param array<string, mixed> $entry
     *
     * @return list<array<string, string>>
     */
    public function getActivityParents(array $entry): array
    {
        $tag = (string)($entry['tag'] ?? '');
        if ($tag === '') {
            return [];
        }

        $parents = [];
        foreach ($this->getAllCourses() as $course) {
            $courseFound = false;
            foreach ($course->getModules() as $module) {
                if ($module->hasActivity($tag)) {
                    if (!$courseFound) {
                        $parents[] = ['course' => $course->getTag()];
                    }
                    $courseFound = true;
                    $parents[] = ['course' => $course->getTag(), 'module' => $module->getTag()];
                    $parents[] = ['module' => $module->getTag()];
                }
            }
        }

        return $parents;
    }

    /** What comes after $activity: the next activity of the module, the next module after its last one, nothing after the course's last. */
    public function getNextActivityOrModule(Course $course, Module $module, Activity $activity): ?CourseStructure
    {
        if ($activity->getTag() === $module->getLastActivityTag()) {
            return $module->getTag() !== $course->getLastModuleTag() ? $course->getNextModule($module->getTag()) : null;
        }

        return $module->getNextActivity($activity->getTag());
    }

    /** @return array<string, mixed>|null */
    private function entryOfForm(string $tag, string $formId): ?array
    {
        if ($tag === '') {
            return null;
        }
        $entry = $this->entryManager->getOne($tag);

        return $entry !== null && (string)($entry['form_id'] ?? '') === $formId ? $entry : null;
    }
}
