<?php

namespace YesWiki\Lms\Action;

use YesWiki\Core\YesWikiAction;
use YesWiki\Kernel\Performable\RegisteredAction;
use YesWiki\Kernel\Service\Redirector;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\ExtraActivityManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\LmsConfig;

/** `{{extraactivity}}`: the add, edit, save, remove and delete screens of extra activities, driven by `?extra_activity_mode=`; the dashboards call it. */
class ExtraActivityAction extends YesWikiAction implements RegisteredAction
{
    public static function performableName(): string
    {
        return 'extraactivity';
    }

    public function formatArguments($arg): array
    {
        $request = $this->getRequest();
        $read = function (string $name) use ($request): ?string {
            $value = $request->request->has($name) ? $request->request->get($name) : $request->query->get($name);

            return is_scalar($value) && (string)$value !== '' ? (string)$value : null;
        };

        return [
            'mode' => $read('extra_activity_mode'),
            'course' => $read('course'),
            'module' => $read('module'),
            'tag' => $read('tag'),
            'learner' => $read('learner'),
            'confirm' => $read('confirm'),
        ];
    }

    public function run(): string
    {
        if (!$this->getService(LmsConfig::class)->extraActivityEnabled()) {
            return '';
        }
        $current = $this->getService(LearnerManager::class)->getLearner();
        if ($current === null || !$current->isAdmin()) {
            return empty($this->arguments['calledBy'])
                ? $this->render('@core/alert-message.twig', ['type' => 'danger', 'message' => htmlspecialchars(_t('ACLS_RESERVED_FOR_ADMINS') . ' (extraactivity)')])
                : '';
        }

        return match ($this->arguments['mode']) {
            'add' => $this->edit(),
            'edit' => $this->edit((string)$this->arguments['tag']),
            'save' => $this->save(),
            'remove' => $this->remove(),
            'delete' => $this->delete(),
            default => '',
        };
    }

    private function edit(string $tag = ''): string
    {
        $manager = $this->getService(ExtraActivityManager::class);
        $log = $tag !== '' ? $manager->getExtraActivityLog($tag) : null;
        $course = $log?->getCourse() ?? $this->getService(CourseManager::class)->getCourse((string)$this->arguments['course']);
        if ($course === null) {
            return $this->render('@core/alert-message.twig', ['type' => 'danger', 'message' => htmlspecialchars(_t('LMS_MISSING_COURSE'))]);
        }
        $modules = [];
        foreach ($course->getModules() as $module) {
            $modules[$module->getTag()] = $module->getTitle();
        }
        $learnerManager = $this->getService(LearnerManager::class);
        $learners = [];
        foreach ($learnerManager->getProgressesForAllLearners($course)->getAllUsernames() as $username) {
            $learners[$username] = $learnerManager->getLearner($username)?->getFullName() ?? $username;
        }

        return $this->render('@lms/extra-activity-form.twig', [
            'course' => $course,
            'module' => $log?->getModule()?->getTag() ?? $this->arguments['module'],
            'modules' => $modules,
            'learners' => $learners,
            'extraActivityLog' => $log,
        ]);
    }

    private function save(): string
    {
        $post = $this->getRequest()->request->all();
        try {
            $this->getService(ExtraActivityManager::class)->saveExtraActivity($post);
        } catch (\Throwable $t) {
            return $this->failure(_t('LMS_EXTRA_ACTIVITY_ERROR_AT_SAVE') . ($post['title'] ?? ''), $t);
        }
        $this->backToDashboard();
    }

    private function remove(): string
    {
        if ($this->arguments['confirm'] !== 'yes') {
            return $this->confirm(_t('LMS_EXTRA_ACTIVITY_REMOVE_LEARNER') . '"' . $this->arguments['learner'] . '"' . _t('LMS_EXTRA_ACTIVITY_REMOVE_LEARNER_END') . '"' . $this->arguments['tag'] . '"');
        }
        try {
            $this->getService(ExtraActivityManager::class)->deleteExtraActivity((string)$this->arguments['tag'], (string)$this->arguments['learner']);
        } catch (\Throwable $t) {
            return $this->failure(_t('LMS_EXTRA_ACTIVITY_ERROR_AT_REMOVE') . '"' . $this->arguments['learner'] . '"' . _t('LMS_EXTRA_ACTIVITY_REMOVE_LEARNER_END') . '"' . $this->arguments['tag'] . '"', $t);
        }
        $this->backToDashboard(['learner' => $this->arguments['learner']]);
    }

    private function delete(): string
    {
        if ($this->arguments['confirm'] !== 'yes') {
            return $this->confirm(_t('LMS_EXTRA_ACTIVITY_DELETE_CONFIRM') . '"' . $this->arguments['tag'] . '"');
        }
        try {
            $this->getService(ExtraActivityManager::class)->deleteExtraActivity((string)$this->arguments['tag']);
        } catch (\Throwable $t) {
            return $this->failure(_t('LMS_EXTRA_ACTIVITY_ERROR_AT_DELETE') . $this->arguments['tag'], $t);
        }
        $this->backToDashboard();
    }

    private function confirm(string $message): string
    {
        return $this->render('@lms/extra-activity-confirm.twig', [
            'message' => $message,
            'course' => $this->arguments['course'],
            'module' => $this->arguments['module'],
            'tag' => $this->arguments['tag'],
            'learner' => $this->arguments['learner'],
            'mode' => $this->arguments['mode'],
        ]);
    }

    private function failure(string $message, \Throwable $t): string
    {
        $debug = ($this->params->has('debug') ? $this->params->get('debug') : '') === 'yes' ? '<br>' . htmlspecialchars($t->getMessage()) : '';

        return $this->render('@core/alert-message.twig', ['type' => 'danger', 'message' => htmlspecialchars($message) . $debug])
            . $this->render('@lms/extra-activity-backlink.twig', ['course' => $this->arguments['course'], 'module' => $this->arguments['module']]);
    }

    /** @param array<string, ?string> $extra */
    private function backToDashboard(array $extra = []): never
    {
        $this->getService(Redirector::class)->redirect($this->getService(UrlFormatter::class)->href('', '', array_filter([
            'course' => $this->arguments['course'],
            'module' => $this->arguments['module'],
        ] + $extra), false));
    }
}
