<?php

namespace YesWiki\Lms\Service;

use Carbon\Carbon;
use Carbon\CarbonInterval;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Entity\Progresses;

/** A learner's figures per course, module and activity: started, finished, time spent, first access. */
class LearnerDashboardManager
{
    public function __construct(
        private readonly DateManager $dateManager,
        private readonly ExtraActivityManager $extraActivityManager,
        private readonly LmsConfig $config,
    ) {
    }

    /**
     * @param list<Course> $courses
     *
     * @return array<string, array<string, mixed>>
     */
    public function processCoursesStat(array $courses, Learner $learner): array
    {
        $coursesStat = [];
        foreach ($courses as $course) {
            if ($this->config->extraActivityEnabled()) {
                $course->setExtraActivityLogs($this->extraActivityManager->getExtraActivityLogs($course, null, $learner));
            }
            $modulesStat = $this->processModulesStat($course, $learner);

            $nbModules = count($modulesStat);
            $nbModulesFinished = count(array_filter($modulesStat, fn (array $stat) => $stat['finished']));

            $duration = CarbonInterval::minutes(0);
            foreach ($modulesStat as $moduleStat) {
                if ($moduleStat['elapsedTime'] instanceof CarbonInterval) {
                    $duration = $duration->add($moduleStat['elapsedTime']);
                }
            }
            foreach ($course->getExtraActivityLogs() as $extraActivityLog) {
                $duration = $duration->add($extraActivityLog->getElapsedTime());
            }

            $coursesStat[$course->getTag()] = [
                'started' => array_filter($modulesStat, fn (array $stat) => $stat['started']) !== [],
                'finished' => $nbModulesFinished === $nbModules,
                'progressRatio' => $nbModules > 0 ? (int)round($nbModulesFinished / $nbModules * 100) : 0,
                'elapsedTime' => $duration->totalMinutes == 0 ? null : $duration->cascade(),
                'firstAccessDate' => $this->findFirstAccessDate($modulesStat),
                'modulesStat' => $modulesStat,
            ];
        }

        return $coursesStat;
    }

    /** @return array<string, array<string, mixed>> */
    private function processModulesStat(Course $course, Learner $learner): array
    {
        $modulesStat = [];
        $progresses = $learner->getProgresses();

        foreach ($course->getModules() as $module) {
            if ($this->config->extraActivityEnabled()) {
                $module->setExtraActivityLogs($this->extraActivityManager->getExtraActivityLogs($course, $module, $learner));
            }
            $activitiesStat = $this->processActivitiesStat($course, $module, $learner, $progresses);
            $progress = $progresses->getProgressForActivityOrModuleForLearner($learner, $course, $module, null);

            $nbActivities = count($activitiesStat);
            $nbActivitiesFinished = count(array_filter($activitiesStat, fn (array $stat) => $stat['finished']));
            $finished = $nbActivities > 0 && $nbActivitiesFinished === $nbActivities;

            $firstAccessDate = !empty($progress['log_time']) ? $this->dateManager->createDatetimeFromString((string)$progress['log_time']) : null;
            $firstActivityAccessDate = $this->findFirstAccessDate($activitiesStat);
            if ($firstActivityAccessDate && (!$firstAccessDate || $firstActivityAccessDate->lessThan($firstAccessDate))) {
                $firstAccessDate = $firstActivityAccessDate;
            }

            if (!empty($progress['elapsed_time'])) {
                $moduleDuration = $this->dateManager->createIntervalFromString((string)$progress['elapsed_time']);
            } else {
                $duration = CarbonInterval::minutes(0);
                foreach ($activitiesStat as $activityStat) {
                    if ($activityStat['elapsedTime'] instanceof CarbonInterval && $activityStat['finished']) {
                        $duration = $duration->add($activityStat['elapsedTime']);
                    }
                }
                foreach ($module->getExtraActivityLogs() as $extraActivityLog) {
                    $duration = $duration->add($extraActivityLog->getElapsedTime());
                }
                $moduleDuration = $duration->totalMinutes == 0 ? null : $duration->cascade();
            }

            $modulesStat[$module->getTag()] = [
                'started' => $progress !== null || array_filter($activitiesStat, fn (array $stat) => $stat['started']) !== [],
                'finished' => $finished,
                'progressRatio' => $nbActivities > 0 ? (int)round($nbActivitiesFinished / $nbActivities * 100) : 0,
                'elapsedTime' => $moduleDuration,
                'firstAccessDate' => $firstAccessDate,
                'activitiesStat' => $activitiesStat,
            ];
        }

        return $modulesStat;
    }

    /** @return array<string, array<string, mixed>> */
    private function processActivitiesStat(Course $course, Module $module, Learner $learner, Progresses $progresses): array
    {
        $activitiesStat = [];
        foreach ($module->getActivities() as $activity) {
            $progress = $progresses->getProgressForActivityOrModuleForLearner($learner, $course, $module, $activity);
            $started = $progress !== null;

            if ($this->config->useOnlyCustomElapsedTime() || !empty($progress['elapsed_time'])) {
                $activityDuration = !empty($progress['elapsed_time']) ? $this->dateManager->createIntervalFromString((string)$progress['elapsed_time']) : null;
            } else {
                $activityDuration = $activity->getDuration();
            }

            $activitiesStat[$activity->getTag()] = [
                'started' => $started,
                'finished' => $started && in_array($learner->getUsername(), $progresses->getUsernamesForFinishedActivity($course, $module, $activity), true),
                'elapsedTime' => $activityDuration,
                'firstAccessDate' => !empty($progress['log_time']) ? $this->dateManager->createDatetimeFromString((string)$progress['log_time']) : null,
            ];
        }

        return $activitiesStat;
    }

    /** @param array<string, array<string, mixed>> $stats */
    private function findFirstAccessDate(array $stats): ?Carbon
    {
        $first = null;
        foreach ($stats as $stat) {
            $date = $stat['firstAccessDate'] ?? null;
            if ($date instanceof Carbon && ($first === null || $date->lessThan($first))) {
                $first = $date;
            }
        }

        return $first;
    }
}
