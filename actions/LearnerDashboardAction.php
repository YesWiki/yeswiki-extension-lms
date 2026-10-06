<?php

namespace YesWiki\Lms\Action;

use YesWiki\Core\YesWikiAction;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Kernel\Component\Category;
use YesWiki\Kernel\Component\Component;
use YesWiki\Kernel\Component\ProvidesComponents;
use YesWiki\Kernel\Component\Setting;
use YesWiki\Kernel\Performable\RegisteredAction;
use YesWiki\Kernel\Service\Redirector;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\LearnerDashboardManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\LmsConfig;

/** `{{learnerdashboard}}`: a learner's progress in every course; admins first pick whose. */
class LearnerDashboardAction extends YesWikiAction implements RegisteredAction, ProvidesComponents
{
    public static function performableName(): string
    {
        return 'learnerdashboard';
    }

    public function components(): array
    {
        return [
            Component::for('learnerdashboard')
                ->category(Category::Other)
                ->label(_t('LMS_LEARNERDASHBOARD_LABEL'))
                ->description(_t('LMS_LEARNERDASHBOARD_DESCRIPTION'))
                ->icon('award')
                ->settings(
                    Setting::checkbox('selectuser')->label(_t('LMS_LEARNERDASHBOARD_SELECTUSER'))->hint(_t('LMS_LEARNERDASHBOARD_SELECTUSER_HINT'))->default(true),
                ),
        ];
    }

    public function formatArguments($arg): array
    {
        return [
            'selectuser' => $this->formatBoolean($arg['selectuser'] ?? true, true),
        ];
    }

    public function run(): string
    {
        $learnerManager = $this->getService(LearnerManager::class);
        $current = $learnerManager->getLearner();
        if ($current === null) {
            return $this->alert('danger', _t('LMS_LOGGED_USERS_ONLY_ACTION') . ' (learnerdashboard)');
        }

        $request = $this->getRequest();
        $asked = trim((string)($request->query->get('learner') ?? $request->request->get('learner') ?? ''));
        $learner = $current->isAdmin() && $asked !== '' ? $learnerManager->getLearner($asked) : $current;
        if ($learner === null) {
            return $this->alert('danger', _t('LMS_LOGGED_USERS_ONLY_ACTION') . ' (learnerdashboard)');
        }

        if ($this->getService(LmsConfig::class)->extraActivityEnabled()) {
            $extra = $this->callAction('extraactivity', ['calledBy' => 'learnerdashboard']);
            if ($extra !== '') {
                return $extra;
            }
        }

        if ($current->isAdmin() && $this->arguments['selectuser'] && $asked === '') {
            return $this->renderSelectUser();
        }

        return $this->renderDashboard($learner, $asked !== '');
    }

    private function renderDashboard(Learner $learner, bool $learnerInUrl): string
    {
        $courseManager = $this->getService(CourseManager::class);
        $courseTag = trim((string)$this->getRequest()->query->get('course', ''));
        $course = $courseTag !== '' ? $courseManager->getCourse($courseTag) : null;
        $courses = $course !== null ? [$course] : $courseManager->getAllCourses();

        if (!$learnerInUrl) {
            $this->getService(Redirector::class)->redirect($this->getService(UrlFormatter::class)->href(
                '',
                '',
                ['learner' => $learner->getUsername()] + ($course !== null ? ['course' => $course->getTag()] : []),
                false
            ));
        }

        $config = $this->getService(LmsConfig::class);

        return $this->render('@lms/learner-dashboard.twig', [
            'learner' => $learner,
            'courses' => $courses,
            'coursesStat' => $this->getService(LearnerDashboardManager::class)->processCoursesStat($courses, $learner),
            'display_activity_elapsed_time' => $config->displayActivityElapsedTime(),
            'use_only_custom_elapsed_time' => $config->useOnlyCustomElapsedTime(),
            'user_is_admin' => $this->getService(LearnerManager::class)->getLearner()?->isAdmin() ?? false,
            'extraActivityEnabled' => $config->extraActivityEnabled(),
        ]);
    }

    private function renderSelectUser(): string
    {
        $learnerManager = $this->getService(LearnerManager::class);
        $users = [];
        foreach ($this->getService(UserManager::class)->getAll() as $user) {
            $learner = $learnerManager->getLearner($user->getName());
            $users[] = ['tag' => $user->getName(), 'fullname' => $learner?->getFullName() ?? $user->getName()];
        }

        return $this->render('@lms/learner-dashboard-select-user.twig', ['usersList' => $users]);
    }

    private function alert(string $type, string $message): string
    {
        return $this->render('@core/alert-message.twig', ['type' => $type, 'message' => htmlspecialchars($message)]);
    }
}
