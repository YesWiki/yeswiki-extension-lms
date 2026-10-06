<?php

namespace YesWiki\Lms\Action;

use YesWiki\Content\Field\EnumField;
use YesWiki\Content\Service\FormManager;
use YesWiki\Core\YesWikiAction;
use YesWiki\Kernel\Component\Category;
use YesWiki\Kernel\Component\Component;
use YesWiki\Kernel\Component\ProvidesComponents;
use YesWiki\Kernel\Performable\RegisteredAction;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Entity\Progresses;
use YesWiki\Lms\Service\CourseContext;
use YesWiki\Lms\Service\ExtraActivityManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\LmsConfig;
use YesWiki\Lms\Service\QuizManager;

/** `{{progressdashboard}}`: for admins, who finished each module and activity of a course. */
class ProgressDashboardAction extends YesWikiAction implements RegisteredAction, ProvidesComponents
{
    private Progresses $progresses;
    /** @var array<string, Learner> */
    private array $learners = [];
    /** @var array<string, array<string, mixed>> */
    private array $activitiesStat = [];
    /** @var array<string, array<string, mixed>> */
    private array $modulesStat = [];
    /** @var array<string, array<string, mixed>> */
    private array $coursesStat = [];

    public static function performableName(): string
    {
        return 'progressdashboard';
    }

    public function components(): array
    {
        return [
            Component::for('progressdashboard')
                ->category(Category::Admin)
                ->label(_t('LMS_PROGRESSDASHBOARD_LABEL'))
                ->description(_t('LMS_PROGRESSDASHBOARD_DESCRIPTION'))
                ->icon('chart-bar')
                ->adminOnly(),
        ];
    }

    public function run(): string
    {
        $current = $this->getService(LearnerManager::class)->getLearner();
        if ($current === null || !$current->isAdmin()) {
            return $this->alert('danger', htmlspecialchars(_t('ACLS_RESERVED_FOR_ADMINS') . ' (progressdashboard)'));
        }
        $course = $this->getService(CourseContext::class)->getContextualCourse();
        if ($course === null) {
            return $this->alert('info', htmlspecialchars(_t('LMS_MISSING_COURSE')) . ' <a href="'
                . htmlspecialchars($this->getService(UrlFormatter::class)->href('', 'dashboard/forms')) . '">' . _t('LMS_MISSING_COURSE_PAGELINK') . '</a>.');
        }

        $config = $this->getService(LmsConfig::class);
        if ($config->extraActivityEnabled() && $this->getRequest()->get('extra_activity_mode')) {
            $extra = $this->callAction('extraactivity', ['calledBy' => 'progressdashboard']);
            if ($extra !== '') {
                return $extra;
            }
        }

        $this->progresses = $this->getService(LearnerManager::class)->getProgressesForAllLearners($course);
        $filters = $this->filters();
        foreach ($this->progresses->getAllUsernames() as $username) {
            $learner = $this->getService(LearnerManager::class)->getLearner($username);
            if ($learner !== null && $this->passesFilters($learner, $filters)) {
                $this->learners[$username] = $learner;
            }
        }
        ksort($this->learners);

        $moduleTag = trim((string)$this->getRequest()->query->get('module', ''));
        if ($moduleTag !== '') {
            $module = $course->getModule($moduleTag);
            if ($module === null) {
                return $this->alert('danger', htmlspecialchars(_t('LMS_ERROR_NOT_A_VALID_MODULE') . ' (progressdashboard)'));
            }
            $this->processActivitiesAndModuleStat($course, $module);

            return $this->render('@lms/progress-dashboard-module.twig', [
                'course' => $course,
                'module' => $module,
                'activitiesStat' => $this->activitiesStat,
                'modulesStat' => $this->modulesStat,
                'extraActivityEnabled' => $config->extraActivityEnabled(),
                'learners' => $this->learners,
            ]);
        }

        foreach ($course->getModules() as $module) {
            $this->processActivitiesAndModuleStat($course, $module);
        }
        $this->processCourseStat($course);

        return $this->render('@lms/progress-dashboard-course.twig', [
            'course' => $course,
            'modulesStat' => $this->modulesStat,
            'courseStat' => $this->coursesStat,
            'extraActivityEnabled' => $config->extraActivityEnabled(),
            'learners' => $this->learners,
            'filters' => $filters,
        ]);
    }

    /**
     * The learner form's fields named in `progress_dashboard_filters`, with their options and what the URL selects.
     *
     * @return array<string, array{label: string, options: array<int|string, mixed>, selected: string}>
     */
    private function filters(): array
    {
        $config = $this->getService(LmsConfig::class);
        $form = $this->getService(FormManager::class)->getOne($config->learnerFormId());
        $names = $config->progressDashboardFilters();
        if ($form === null || $names === []) {
            return [];
        }
        $asked = $this->getRequest()->query->all()['filter'] ?? [];
        $filters = [];
        foreach ($form['prepared'] ?? [] as $field) {
            if (!$field instanceof EnumField || !in_array($field->getName(), $names, true) && !in_array($field->getPropertyName(), $names, true)) {
                continue;
            }
            $field->loadOptionsFromList();
            $property = (string)$field->getPropertyName();
            $filters[$property] = [
                'label' => strip_tags((string)$field->getLabel()),
                'options' => $field->getOptions(),
                'selected' => is_array($asked) && is_scalar($asked[$property] ?? null) ? (string)$asked[$property] : '',
            ];
        }

        return $filters;
    }

    /** @param array<string, array{label: string, options: array<int|string, mixed>, selected: string}> $filters */
    private function passesFilters(Learner $learner, array $filters): bool
    {
        foreach ($filters as $property => $filter) {
            if ($filter['selected'] === '') {
                continue;
            }
            $value = $learner->getUserEntry()[$property] ?? '';
            $values = is_array($value) ? array_map('strval', $value) : array_map('trim', explode(',', is_scalar($value) ? (string)$value : ''));
            if (!in_array($filter['selected'], $values, true)) {
                return false;
            }
        }

        return true;
    }

    private function processActivitiesAndModuleStat(Course $course, Module $module): void
    {
        $quizManager = $this->getService(QuizManager::class);
        $finishedModule = null;
        foreach ($module->getActivities() as $activity) {
            $finished = array_values(array_intersect($this->progresses->getUsernamesForFinishedActivity($course, $module, $activity), array_keys($this->learners)));
            $this->activitiesStat[$activity->getTag()] = [
                'finished' => $finished,
                'notFinished' => array_values(array_diff(array_keys($this->learners), $finished)),
                'hasQuizResults' => $quizManager->hasQuizResults(null, $course->getTag(), $module->getTag(), $activity->getTag()),
            ];
            $finishedModule = $finishedModule === null ? $finished : array_values(array_intersect($finishedModule, $finished));
        }
        $finishedModule ??= [];

        if ($this->getService(LmsConfig::class)->extraActivityEnabled()) {
            $module->setExtraActivityLogs($this->getService(ExtraActivityManager::class)->getExtraActivityLogs($course, $module));
        }
        $this->modulesStat[$module->getTag()] = [
            'finished' => $finishedModule,
            'notFinished' => array_values(array_diff(array_keys($this->learners), $finishedModule)),
            'hasQuizResults' => $quizManager->hasQuizResults(null, $course->getTag(), $module->getTag()),
        ];
    }

    private function processCourseStat(Course $course): void
    {
        $finished = null;
        foreach ($course->getModules() as $module) {
            $moduleFinished = $this->modulesStat[$module->getTag()]['finished'];
            $finished = $finished === null ? $moduleFinished : array_values(array_intersect($finished, $moduleFinished));
        }
        $finished ??= [];

        if ($this->getService(LmsConfig::class)->extraActivityEnabled()) {
            $course->setExtraActivityLogs($this->getService(ExtraActivityManager::class)->getExtraActivityLogs($course));
        }
        $this->coursesStat[$course->getTag()] = [
            'finished' => $finished,
            'notFinished' => array_values(array_diff(array_keys($this->learners), $finished)),
        ];
    }

    private function alert(string $type, string $message): string
    {
        return $this->render('@core/alert-message.twig', ['type' => $type, 'message' => $message]);
    }
}
