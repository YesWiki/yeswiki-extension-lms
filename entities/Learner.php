<?php

namespace YesWiki\Lms\Entity;

use YesWiki\Lms\Service\LearnerManager;

/** A wiki account seen as someone following courses. */
class Learner
{
    /** @var array<string, mixed>|null */
    private ?array $userEntry = null;
    private bool $userEntryLoaded = false;
    private ?Progresses $progresses = null;
    private ?bool $admin = null;

    public function __construct(
        private readonly string $username,
        private readonly LearnerManager $learnerManager,
    ) {
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    /**
     * The learner's entry in the learner form, when that form exists and they filled it.
     *
     * @return array<string, mixed>|null
     */
    public function getUserEntry(): ?array
    {
        if (!$this->userEntryLoaded) {
            $this->userEntry = $this->learnerManager->findUserEntry($this->username);
            $this->userEntryLoaded = true;
        }

        return $this->userEntry;
    }

    public function getFullName(): string
    {
        $title = $this->getUserEntry()['title'] ?? $this->getUserEntry()['bf_titre'] ?? null;

        return is_scalar($title) && trim((string)$title) !== '' ? (string)$title : $this->username;
    }

    public function getEmail(): ?string
    {
        return $this->learnerManager->emailOf($this);
    }

    public function getUserEntryTag(): ?string
    {
        $tag = $this->getUserEntry()['tag'] ?? null;

        return is_string($tag) && $tag !== '' ? $tag : null;
    }

    public function isAdmin(): bool
    {
        return $this->admin ??= $this->learnerManager->isAdmin($this->username);
    }

    public function getProgresses(): Progresses
    {
        return $this->progresses ??= $this->learnerManager->getAllProgressesForLearner($this);
    }

    public function canAccessModule(Course $course, Module $module): bool
    {
        $previousModule = $course->getPreviousModule($module->getTag());

        return $this->isAdmin()
            || (
                $module->getStatus($course) == ModuleStatus::OPEN
                && (
                    !$course->isModuleScripted()
                    || !$previousModule
                    || $this->hasFinishedModule($course, $previousModule)
                )
            );
    }

    /** Whether the learner may open $activity; ConditionsChecker passes false for the conditions so the two never recurse. */
    public function canAccessActivity(Course $course, Module $module, Activity $activity, bool $checkConditions = true): bool
    {
        $conditions = $this->learnerManager->conditionsChecker();
        $checkConditions = $conditions->isConditionsEnabled() && $checkConditions;
        $previousActivity = $module->getPreviousActivity($activity->getTag());

        return $this->isAdmin()
            || (
                $module->getStatus($course) == ModuleStatus::OPEN
                && (!$course->isModuleScripted() || $this->canAccessModule($course, $module))
                && (
                    !$course->isActivityScripted()
                    || !$previousActivity
                    || (
                        $this->hasOpened($course, $module, $previousActivity)
                        && (!$checkConditions || $conditions->passActivityNavigationConditions($course, $module, $previousActivity, $activity))
                    )
                )
            );
    }

    public function hasOpened(Course $course, Module $module, ?Activity $activity = null): bool
    {
        return $this->getProgresses()->getProgressForActivityOrModuleForLearner($this, $course, $module, $activity) !== null;
    }

    public function hasFinishedActivity(Course $course, Module $module, Activity $activity): bool
    {
        return in_array($this->username, $this->getProgresses()->getUsernamesForFinishedActivity($course, $module, $activity), true);
    }

    /** Whether every activity of $module is finished; ConditionsChecker passes false for the conditions so the two never recurse. */
    public function hasFinishedModule(Course $course, Module $module, bool $checkConditions = true): bool
    {
        $conditions = $this->learnerManager->conditionsChecker();
        $checkConditions = $conditions->isConditionsEnabled() && $checkConditions;
        if (!$this->hasOpened($course, $module)) {
            return false;
        }
        $lastActivityTag = $module->getLastActivityTag();
        foreach ($module->getActivities() as $activity) {
            if ($activity->getTag() !== $lastActivityTag) {
                if (!$this->hasFinishedActivity($course, $module, $activity)) {
                    return false;
                }
            } elseif ($checkConditions) {
                return $conditions->passActivityNavigationConditions($course, $module, $activity);
            }
        }

        return true;
    }
}
