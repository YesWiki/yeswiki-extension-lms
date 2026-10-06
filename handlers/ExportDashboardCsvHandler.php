<?php

namespace YesWiki\Lms\Handler;

use YesWiki\Core\YesWikiHandler;
use YesWiki\Kernel\Performable\RegisteredHandler;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\DateManager;
use YesWiki\Lms\Service\LearnerDashboardManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\LmsConfig;

/** `/Page/exportdashboardcsv?learner=…&course=…`: a learner dashboard as a CSV file. */
class ExportDashboardCsvHandler extends YesWikiHandler implements RegisteredHandler
{
    public static function performableName(): string
    {
        return 'exportdashboardcsv';
    }

    public function run(): string
    {
        $learnerManager = $this->getService(LearnerManager::class);
        $current = $learnerManager->getLearner();
        if ($current === null) {
            return $this->renderFullPage('@core/alert-message-with-back.twig', [
                'type' => 'danger',
                'message' => _t('LMS_LOGGED_USERS_ONLY_HANDLER') . ' (exportdashboardcsv)',
            ]);
        }
        $asked = trim((string)$this->getRequest()->query->get('learner', ''));
        $learner = $current->isAdmin() && $asked !== '' ? ($learnerManager->getLearner($asked) ?? $current) : $current;

        $courseManager = $this->getService(CourseManager::class);
        $courseTag = trim((string)$this->getRequest()->query->get('course', ''));
        $course = $courseTag !== '' ? $courseManager->getCourse($courseTag) : null;

        return $this->csv($course !== null ? [$course] : $courseManager->getAllCourses(), $learner);
    }

    /** @param list<Course> $courses */
    private function csv(array $courses, Learner $learner): string
    {
        $dateManager = $this->getService(DateManager::class);
        $config = $this->getService(LmsConfig::class);
        $coursesStat = $this->getService(LearnerDashboardManager::class)->processCoursesStat($courses, $learner);
        $time = fn ($interval) => $interval ? $dateManager->formatTimeWithColons($interval) : null;
        $date = fn ($carbon) => $carbon ? $dateManager->formatLongDatetime($carbon) : null;
        $ratio = fn (array $stat) => empty($stat['progressRatio']) ? ($stat['started'] ? _t('LMS_DASHBOARD_IN_COURSE') : '----') : $stat['progressRatio'] . ' %';

        $rows = [[_t('LMS_DASHBOARD_TYPE'), _t('LMS_DASHBOARD_NAME'), _t('LMS_DASHBOARD_PROGRESS'), _t('LMS_DASHBOARD_ELAPSEDTIME'), _t('LMS_DASHBOARD_FIRSTACCESS')]];
        foreach ($courses as $courseIndex => $course) {
            $courseStat = $coursesStat[$course->getTag()];
            $rows[] = [_t('LMS_COURSE') . ' ' . ($courseIndex + 1), $course->getTitle(), $ratio($courseStat), $time($courseStat['elapsedTime']), $date($courseStat['firstAccessDate'])];
            foreach ($course->getModules() as $moduleIndex => $module) {
                $moduleStat = $courseStat['modulesStat'][$module->getTag()];
                $moduleTime = $config->useOnlyCustomElapsedTime() && !$moduleStat['finished'] ? null : $time($moduleStat['elapsedTime']);
                $number = ($courseIndex + 1) . '.' . ($moduleIndex + 1);
                $rows[] = [_t('LMS_MODULE') . ' ' . $number, $module->getTitle(), $ratio($moduleStat), $moduleTime, $date($moduleStat['firstAccessDate'])];
                foreach ($module->getActivities() as $activityIndex => $activity) {
                    $activityStat = $moduleStat['activitiesStat'][$activity->getTag()];
                    $progress = $activityStat['started'] ? ($activityStat['finished'] ? _t('LMS_DASHBOARD_FINISHED_F') : _t('LMS_DASHBOARD_IN_COURSE')) : '----';
                    $activityTime = $config->displayActivityElapsedTime() && $activityStat['finished'] ? $time($activityStat['elapsedTime']) : null;
                    $rows[] = [_t('LMS_ACTIVITY') . ' ' . $number . '.' . ($activityIndex + 1), $activity->getTitle(), $progress, $activityTime, $date($activityStat['firstAccessDate'])];
                }
            }
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '\\');
        }
        rewind($stream);
        $csv = (string)stream_get_contents($stream);
        fclose($stream);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $learner->getUsername()) . '_' . _t('LMS_DASHBOARD_USER_FILE_SUFFIX') . '.csv');

        return $csv;
    }
}
