<?php

namespace YesWiki\Lms\Service;

use YesWiki\Content\Service\EntryManager;
use YesWiki\Content\Service\FormManager;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Entity\Activity;
use YesWiki\Lms\Entity\ConditionsState;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\CourseStructure;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Entity\ModuleStatus;
use YesWiki\Lms\Field\ActivityNavigationField;
use YesWiki\Social\Service\ReactionManager;

/** Whether the signed-in learner meets an activity's conditions to go on: a reaction, a quiz, a filled-in form. */
class ConditionsChecker
{
    public function __construct(
        private readonly CourseManager $courseManager,
        private readonly CourseFields $courseFields,
        private readonly EntryManager $entryManager,
        private readonly FormManager $formManager,
        private readonly LearnerManager $learnerManager,
        private readonly QuizManager $quizManager,
        private readonly ReactionManager $reactionManager,
        private readonly UrlFormatter $urlFormatter,
        private readonly LmsConfig $config,
    ) {
    }

    /**
     * @param Course|string|null              $course
     * @param Module|string|null              $module
     * @param Activity|string|null            $activity
     * @param list<array<string, mixed>>|null $conditions
     */
    public function checkActivityNavigationConditions(
        $course,
        $module,
        $activity,
        ?array $conditions = [],
        bool $checkStatus = true,
        ?CourseStructure $nextCourseStructure = null,
    ): ConditionsState {
        try {
            $data = $this->checkParams($course, $module, $activity, $conditions ?? []);
            if ($data['conditions'] === []) {
                $data['conditions'] = $this->conditionsOf($data['activity']);
            }
        } catch (\Throwable $th) {
            $result = new ConditionsState();
            $result->setError();
            $result->addMessage($th->getMessage());

            return $result;
        }

        $data['conditions'] = $this->conditionsInScope($data['conditions'], $data['course'], $data['module']);
        $result = $this->checkConditions($data);

        if ($result->getConditionsMet()) {
            $nextCourseStructure ??= $this->courseManager->getNextActivityOrModule($data['course'], $data['module'], $data['activity']);
            if ($nextCourseStructure === null) {
                $result->setError();
                $result->addMessage("Next activity or module not found for activity: '{$data['activity']->getTag()}'!");
            } else {
                if ($checkStatus && !$data['learner']->isAdmin()) {
                    $result = $this->checkStatus($data, $result, $nextCourseStructure);
                }
                if ($result->getConditionsMet()) {
                    $result->setURL($this->urlFormatter->href(
                        '',
                        $nextCourseStructure->getTag(),
                        ['course' => $data['course']->getTag()] + ($nextCourseStructure instanceof Activity ? ['module' => $data['module']->getTag()] : []),
                        false
                    ));
                }
            }
        }

        return $result;
    }

    /**
     * @param Course|string|null   $course
     * @param Module|string|null   $module
     * @param Activity|string|null $activity
     */
    public function passActivityNavigationConditions($course, $module, $activity, ?CourseStructure $nextCourseStructure = null): bool
    {
        return $this->checkActivityNavigationConditions($course, $module, $activity, [], false, $nextCourseStructure)->getConditionsMet();
    }

    public function isConditionsEnabled(): bool
    {
        return $this->config->navigationConditionsEnabled();
    }

    /**
     * @param Course|string|null         $course
     * @param Module|string|null         $module
     * @param Activity|string|null       $activity
     * @param list<array<string, mixed>> $conditions
     *
     * @return array{course: Course, module: Module, activity: Activity, conditions: list<array<string, mixed>>, learner: Learner}
     */
    private function checkParams($course, $module, $activity, array $conditions): array
    {
        if (!$course instanceof Course) {
            $course = $course ? $this->courseManager->getCourse((string)$course) : null;
            if ($course === null) {
                throw new \Error('{course} should be a course or a course\'s tag !');
            }
        }
        if (!$module instanceof Module) {
            $module = $module ? $this->courseManager->getModule((string)$module) : null;
            if ($module === null) {
                throw new \Error('{module} should be a module or a module\'s tag !');
            }
        }
        if (!$course->hasModule($module->getTag())) {
            throw new \Error("{module} '{$module->getTag()}' is not a module of the {course} '{$course->getTag()}' !");
        }
        if (!$activity instanceof Activity) {
            $activity = $activity ? $this->courseManager->getActivity((string)$activity) : null;
            if ($activity === null) {
                throw new \Error('{activity} should be an activity or an activity\'s tag !');
            }
        }
        if (!$module->hasActivity($activity->getTag())) {
            throw new \Error("{activity} '{$activity->getTag()}' is not an activity of the {module} '{$module->getTag()}' !");
        }
        $learner = $this->learnerManager->getLearner();
        if ($learner === null) {
            throw new \Error('You should be connected to check conditions !');
        }

        return [
            'course' => $course,
            'module' => $module,
            'activity' => $activity,
            'conditions' => $conditions,
            'learner' => $learner,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function conditionsOf(Activity $activity): array
    {
        $property = $this->courseFields->propertyOfClass($activity->getFormId(), ActivityNavigationField::class);
        $conditions = $property === null ? null : $activity->getField($property);

        return is_array($conditions) ? array_values(array_filter($conditions, 'is_array')) : [];
    }

    /**
     * The conditions whose scope, when they have one, names this course (and this module, when the scope names one).
     *
     * @param list<array<string, mixed>> $conditions
     *
     * @return list<array<string, mixed>>
     */
    private function conditionsInScope(array $conditions, Course $course, Module $module): array
    {
        return array_values(array_filter($conditions, function (array $item) use ($course, $module) {
            if (!isset($item['condition'])) {
                return false;
            }
            if (!isset($item['scope']) || !is_array($item['scope'])) {
                return true;
            }
            foreach ($item['scope'] as $scope) {
                if (is_array($scope) && ($scope['course'] ?? null) === $course->getTag()
                    && (!isset($scope['module']) || $scope['module'] === $module->getTag())) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** @param array{course: Course, module: Module, activity: Activity, conditions: list<array<string, mixed>>, learner: Learner} $data */
    private function checkConditions(array $data): ConditionsState
    {
        $result = new ConditionsState();
        foreach ($data['conditions'] as $condition) {
            $quizId = (string)($condition[ActivityNavigationField::LABEL_QUIZ_ID] ?? '');
            switch ($condition['condition']) {
                case ActivityNavigationField::LABEL_REACTION_NEEDED:
                    $this->checkReactionNeeded($data, $result);
                    break;
                case ActivityNavigationField::LABEL_QUIZ_PASSED:
                    $this->checkQuizPassed($data, $result, $quizId, null);
                    break;
                case ActivityNavigationField::LABEL_QUIZ_PASSED_MINIMUM_LEVEL:
                    $this->checkQuizPassed($data, $result, $quizId, (string)($condition[ActivityNavigationField::LABEL_QUIZ_MINIMUM_LEVEL] ?? '0'));
                    break;
                case ActivityNavigationField::LABEL_FORM_FILLED:
                    $this->checkFormFilled($data, $result, (string)($condition[ActivityNavigationField::LABEL_FORM_ID] ?? ''));
                    break;
                default:
                    $result->setError();
                    $result->addMessage("condition:'{$condition['condition']}' is unknown in activity: '{$data['activity']->getTag()}'!");
            }
        }

        return $result;
    }

    /** @param array{course: Course, module: Module, activity: Activity, conditions: list<array<string, mixed>>, learner: Learner} $data */
    private function checkReactionNeeded(array $data, ConditionsState $result): void
    {
        $pageTag = $data['activity']->getTag();
        $reactions = $this->reactionManager->getReactions($pageTag, [], $data['learner']->getUsername());
        $given = $reactions["reactionField|$pageTag"]['reactions'] ?? ($reactions === [] ? [] : (reset($reactions)['reactions'] ?? []));
        if (empty($given)) {
            $result->setNotOk();
            $result->addMessage(_t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_REACTION_NEEDED_HELP'));
        } else {
            $result->setReactionsNeeded();
        }
    }

    /**
     * @param array{course: Course, module: Module, activity: Activity, conditions: list<array<string, mixed>>, learner: Learner} $data
     */
    private function checkQuizPassed(array $data, ConditionsState $result, string $quizId, ?string $minimumLevel): void
    {
        $quizResults = $this->quizManager->getQuizResults(
            $data['learner']->getUsername(),
            $data['course']->getTag(),
            $data['module']->getTag(),
            $data['activity']->getTag(),
            $quizId !== '' ? $quizId : null
        );
        $help = $quizId !== ''
            ? _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_QUIZ_PASSED_HELP') . " '$quizId'"
            : _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_QUIZ_PASSED_HELP_FOR_ANY');

        switch ($quizResults[QuizManager::STATUS_LABEL]) {
            case QuizManager::STATUS_CODE_OK:
                if ($minimumLevel === null) {
                    break;
                }
                foreach ($quizResults[QuizManager::RESULTS_LABEL] ?? [] as $quizResult) {
                    if ((float)$quizResult[QuizManager::RESULT_LABEL] >= (float)$minimumLevel) {
                        return;
                    }
                }
                $result->setNotOk();
                $result->addMessage($help . _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_QUIZ_MINIMUM_LEVEL_HELP') . ' ' . $minimumLevel . ' %');
                break;
            case QuizManager::STATUS_CODE_NO_RESULT:
                $result->setNotOk();
                $result->addMessage($help);
                break;
            default:
                $result->setError();
                $result->addMessage((string)($quizResults[QuizManager::MESSAGE_LABEL] ?? ''));
        }
    }

    /** @param array{course: Course, module: Module, activity: Activity, conditions: list<array<string, mixed>>, learner: Learner} $data */
    private function checkFormFilled(array $data, ConditionsState $result, string $formId): void
    {
        $entries = $this->entryManager->search(['formsIds' => [$formId], 'user' => $data['learner']->getUsername()]);
        if (empty($entries)) {
            $form = $this->formManager->getOne($formId);
            $result->setNotOk();
            $result->addMessage(_t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_FORM_FILLED_HELP') . " '" . ($form['label'] ?? $formId) . "'");
        }
    }

    /** @param array{course: Course, module: Module, activity: Activity, conditions: list<array<string, mixed>>, learner: Learner} $data */
    private function checkStatus(array $data, ConditionsState $result, CourseStructure $next): ConditionsState
    {
        if ($next instanceof Module && !$data['learner']->canAccessModule($data['course'], $next)) {
            $result->setNotOk();
            $result->addMessage(match ($next->getStatus($data['course'])) {
                ModuleStatus::CLOSED => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_NEXT_MODULE_CLOSED'),
                ModuleStatus::TO_BE_OPEN => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_NEXT_MODULE_TO_BE_OPEN'),
                default => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_NEXT_MODULE_NOT_ACCESSIBLE'),
            });
        } elseif ($next instanceof Activity && !$data['learner']->canAccessActivity($data['course'], $data['module'], $next, false)) {
            $result->setNotOk();
            $result->addMessage(_t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_NEXT_ACTIVITY_NOT_ACCESSIBLE'));
        }

        return $result;
    }
}
