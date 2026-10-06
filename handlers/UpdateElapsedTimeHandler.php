<?php

namespace YesWiki\Lms\Handler;

use YesWiki\Core\YesWikiHandler;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Kernel\Performable\RegisteredHandler;
use YesWiki\Kernel\Service\PageContext;
use YesWiki\Kernel\Service\Redirector;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Entity\Activity;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\DateManager;
use YesWiki\Lms\Service\LearnerDashboardManager;
use YesWiki\Lms\Service\LearnerManager;

/** `/Page/updateelapsedtime?course=…&module=…[&activity=…]`: the time a learner says they spent, asked then saved. */
class UpdateElapsedTimeHandler extends YesWikiHandler implements RegisteredHandler
{
    public static function performableName(): string
    {
        return 'updateelapsedtime';
    }

    public function run(): string
    {
        $learnerManager = $this->getService(LearnerManager::class);
        $current = $learnerManager->getLearner();
        if ($current === null) {
            return $this->error(_t('LMS_LOGGED_USERS_ONLY_HANDLER') . ' (updateelapsedtime)');
        }
        $query = $this->getRequest()->query;
        $learner = $current;
        $asked = trim((string)$query->get('learner', ''));
        if ($asked !== '' && $current->isAdmin()) {
            if ($this->getService(UserManager::class)->getOneByName($asked) === null) {
                return $this->error("In params, the user '$asked' does not exist");
            }
            $learner = $learnerManager->getLearner($asked) ?? $current;
        }

        $courseManager = $this->getService(CourseManager::class);
        $courseTag = trim((string)$query->get('course', ''));
        $course = $courseTag !== '' ? $courseManager->getCourse($courseTag) : null;
        if ($course === null) {
            return $this->error($courseTag === '' ? "The parameter 'course' is required" : "In params, the course '$courseTag' is not a course");
        }
        $moduleTag = trim((string)$query->get('module', ''));
        $module = $moduleTag !== '' ? $course->getModule($moduleTag) : null;
        if ($module === null) {
            return $this->error($moduleTag === '' ? "The parameter 'module' is required" : "In params, the module '$moduleTag' is not a module of course '$courseTag'");
        }
        $activityTag = trim((string)$query->get('activity', ''));
        $activity = null;
        if ($activityTag !== '') {
            $activity = $module->getActivity($activityTag);
            if ($activity === null) {
                return $this->error("In params, the activity '$activityTag' is not an activity of module '$moduleTag'");
            }
        }

        if ($this->getRequest()->request->has('elapsedtime')) {
            return $this->update($learner, $course, $module, $activity);
        }

        return $this->renderFullPage('@lms/learner-update-elapsed-time.twig', [
            'learner' => $learner,
            'course' => $course,
            'module' => $module,
            'activity' => $activity,
            'previousparams' => $this->previousParams(),
            'tag' => $this->getService(PageContext::class)->getTag(),
            'coursesStat' => $this->getService(LearnerDashboardManager::class)->processCoursesStat([$course], $learner),
        ]);
    }

    private function update(Learner $learner, Course $course, Module $module, ?Activity $activity): string
    {
        $minutes = trim((string)$this->getRequest()->request->get('elapsedtime', ''));
        if (!ctype_digit($minutes)) {
            return $this->error("The parameter 'elapsedtime' must be a positive integer");
        }
        $learnerManager = $this->getService(LearnerManager::class);
        $saved = (int)$minutes === 0
            ? $learnerManager->resetElapsedTimeForLearner($learner, $course, $module, $activity)
            : $learnerManager->saveElapsedTimeForLearner($learner, $course, $module, $activity, $this->getService(DateManager::class)->createIntervalFromMinutes((int)$minutes));
        if (!$saved) {
            return $this->error("The update of elapsed time for course '{$course->getTag()}', module '{$module->getTag()}'"
                . ($activity ? ", activity '{$activity->getTag()}'" : '') . " and elapsed time '$minutes' minutes has not worked !");
        }
        $this->getService(Redirector::class)->redirect($this->getService(UrlFormatter::class)->href('', '', $this->previousParams(), false));
    }

    /** @return array<string, string> */
    private function previousParams(): array
    {
        $query = $this->getRequest()->query;
        $params = [];
        foreach (array_filter(explode(',', (string)$query->get('previousparams', ''))) as $name) {
            $value = $query->get($name);
            if (is_scalar($value)) {
                $params[$name] = (string)$value;
            }
        }

        return $params;
    }

    private function error(string $message): string
    {
        return $this->renderFullPage('@core/alert-message-with-back.twig', ['type' => 'danger', 'message' => htmlspecialchars($message)]);
    }
}
