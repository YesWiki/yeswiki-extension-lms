<?php

namespace YesWiki\Lms\Action;

use YesWiki\Core\YesWikiAction;
use YesWiki\Kernel\Component\Category;
use YesWiki\Kernel\Component\Component;
use YesWiki\Kernel\Component\ProvidesComponents;
use YesWiki\Kernel\Component\Setting;
use YesWiki\Kernel\Performable\RegisteredAction;
use YesWiki\Lms\Service\CourseContext;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\LearnerManager;

/** `{{coursemenu}}`: the modules of the current course, the current one unfolded into its activities. */
class CourseMenuAction extends YesWikiAction implements RegisteredAction, ProvidesComponents
{
    public static function performableName(): string
    {
        return 'coursemenu';
    }

    public function components(): array
    {
        return [
            Component::for('coursemenu')
                ->category(Category::Navigation)
                ->label(_t('LMS_COURSEMENU_LABEL'))
                ->description(_t('LMS_COURSEMENU_DESCRIPTION'))
                ->icon('school')
                ->settings(
                    Setting::entry('moduledebut')->label(_t('LMS_COURSEMENU_FIRST_MODULE'))->hint(_t('LMS_COURSEMENU_FIRST_MODULE_HINT')),
                    Setting::entry('modulefin')->label(_t('LMS_COURSEMENU_LAST_MODULE'))->hint(_t('LMS_COURSEMENU_LAST_MODULE_HINT')),
                ),
        ];
    }

    public function formatArguments($arg): array
    {
        return [
            'moduledebut' => trim((string)($arg['moduledebut'] ?? '')),
            'modulefin' => trim((string)($arg['modulefin'] ?? '')),
        ];
    }

    public function run(): string
    {
        $context = $this->getService(CourseContext::class);
        $course = $context->getContextualCourse();
        $pageTag = $context->currentPageTag();
        $module = $context->getContextualModule($course, $pageTag);
        if ($course === null || $module === null) {
            return '';
        }

        $modulesDisplayed = $course->getModulesBetween(
            $this->arguments['moduledebut'] ?: (string)$course->getFirstModuleTag(),
            $this->arguments['modulefin'] ?: (string)$course->getLastModuleTag()
        );
        $displayed = array_filter($modulesDisplayed, fn ($item) => $item->getTag() === $module->getTag());
        if ($displayed === []) {
            return '';
        }
        $activity = $context->getParentTabActivity($this->getService(CourseManager::class)->activityByTag($pageTag));

        return $this->render('@lms/course-menu.twig', [
            'pageTag' => $activity->getTag(),
            'course' => $course,
            'module' => $module,
            'modulesDisplayed' => $modulesDisplayed,
            'learner' => $this->getService(LearnerManager::class)->getLearner(),
        ]);
    }
}
