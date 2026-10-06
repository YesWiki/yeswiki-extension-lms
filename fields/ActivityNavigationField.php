<?php

namespace YesWiki\Lms\Field;

use Psr\Container\ContainerInterface;
use YesWiki\Content\Attribute\Field;
use YesWiki\Content\Service\FormManager;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Service\ConditionsChecker;
use YesWiki\Lms\Service\CourseManager;

/** The previous and next buttons of an activity, which also record the learner's progress; it stores the conditions to go on. */
#[Field(['navigationactivite', 'activitynavigation'])]
class ActivityNavigationField extends LmsField
{
    public const LABEL_REACTION_NEEDED = 'reaction_needed';
    public const LABEL_QUIZ_PASSED = 'quiz_passed';
    public const LABEL_QUIZ_PASSED_MINIMUM_LEVEL = 'quiz_passed_minimum_level';
    public const LABEL_QUIZ_MINIMUM_LEVEL = 'quiz_minimum_level';
    public const LABEL_QUIZ_ID = 'quizId';
    public const LABEL_FORM_FILLED = 'form_filled';
    public const LABEL_FORM_ID = 'formId';
    protected const LABEL_NEW_VALUES = 'new_values';

    protected const FIELD_MODAL = 2;

    protected CourseManager $courseManager;
    protected ConditionsChecker $conditionsChecker;

    public function __construct(array $values, ContainerInterface $services)
    {
        parent::__construct($values, $services);

        $this->default = [];
        $this->courseManager = $services->get(CourseManager::class);
        $this->conditionsChecker = $services->get(ConditionsChecker::class);
        $this->moduleModal = ($values[self::FIELD_MODAL] ?? '') === 'module_modal';
    }

    protected function renderStatic($entry)
    {
        $currentTag = $this->getCurrentTag($entry);
        if ($currentTag === null) {
            return '';
        }
        $activity = $this->courseContext->getParentTabActivity($this->courseManager->activityByTag($currentTag));
        $course = $this->courseContext->getContextualCourse();
        $module = $this->courseContext->getContextualModule($course, $activity->getTag());
        if ($course === null || $module === null || $module->getActivities() === []) {
            return '';
        }

        $learner = $this->learnerManager->getLearner();
        if ($learner !== null && $activity->isAccessibleBy($learner, $course, $module)) {
            $this->learnerManager->saveActivityProgress($course, $module, $activity);
        }

        $next = $this->courseManager->getNextActivityOrModule($course, $module, $activity);
        $conditionsResults = null;
        if ($next !== null && $this->conditionsChecker->isConditionsEnabled()) {
            $conditions = $this->getValue($entry);
            $conditionsResults = $this->conditionsChecker->checkActivityNavigationConditions($course, $module, $activity, is_array($conditions) ? array_values($conditions) : [], true, $next);
        }

        return $this->render('@lms/fields/activity-navigation.twig', [
            'activity' => $activity,
            'module' => $module,
            'course' => $course,
            'previousActivity' => $module->getPreviousActivity($activity->getTag()),
            'nextModule' => $next instanceof Module ? $next : null,
            'nextActivity' => $next instanceof Module ? null : $next,
            'conditionsEnabled' => $this->conditionsChecker->isConditionsEnabled(),
            'conditionsResults' => $conditionsResults,
        ]);
    }

    protected function renderInput($entry)
    {
        if (!$this->conditionsChecker->isConditionsEnabled()) {
            return '';
        }
        $formOptions = [];
        foreach ($this->getService(FormManager::class)->getAll() as $id => $form) {
            $formOptions[$id] = $form['label'] ?? (string)$id;
        }

        return $this->render('@lms/inputs/activity-navigation.twig', [
            'value' => $this->getValue($entry),
            'options' => [
                self::LABEL_REACTION_NEEDED => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_REACTION_NEEDED'),
                self::LABEL_QUIZ_PASSED => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_QUIZ_PASSED'),
                self::LABEL_QUIZ_PASSED_MINIMUM_LEVEL => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_QUIZ_PASSED_WITH_MINIMUM_LEVEL'),
                self::LABEL_FORM_FILLED => _t('LMS_ACTIVITY_NAVIGATION_CONDITIONS_FORM_FILLED'),
            ],
            'formOptions' => $formOptions,
            'scopeOptions' => $this->courseManager->getActivityParents($entry ?? []),
        ]);
    }

    /** The conditions as the edit form posted them, turned into the list the entry stores. */
    public function formatValuesBeforeSave($entry)
    {
        $value = $this->getValue($entry);
        if ($this->canEdit($entry) && is_array($value) && isset($value[self::LABEL_NEW_VALUES])) {
            $value = $this->conditionsFromPost($value);
        }
        $property = (string)$this->getPropertyName();

        return (!empty($value) ? [$property => $value] : []) + ['fields-to-remove' => [$property]];
    }

    protected function getValue($entry)
    {
        return $entry[$this->propertyName] ?? $this->getRequest()->request->all()[$this->propertyName] ?? $this->default;
    }

    /**
     * @param array<string, mixed> $posted
     *
     * @return list<array<string, mixed>>
     */
    private function conditionsFromPost(array $posted): array
    {
        $scopes = is_array($posted['scope'] ?? null) ? $posted['scope'] : [];
        $withScope = fn ($id, array $condition) => $condition + (isset($scopes[$id]) ? ['scope' => $this->extractScope($scopes[$id])] : []);

        $data = [];
        foreach ((array)($posted[self::LABEL_REACTION_NEEDED] ?? []) as $id => $unused) {
            $data[] = $withScope($id, ['condition' => self::LABEL_REACTION_NEEDED]);
        }
        $quiz = (array)($posted[self::LABEL_QUIZ_PASSED] ?? []);
        foreach ((array)($quiz['head'] ?? []) as $id => $unused) {
            if (isset($quiz[self::LABEL_QUIZ_ID][$id])) {
                $data[] = $withScope($id, ['condition' => self::LABEL_QUIZ_PASSED, self::LABEL_QUIZ_ID => $quiz[self::LABEL_QUIZ_ID][$id]]);
            }
        }
        $level = (array)($posted[self::LABEL_QUIZ_PASSED_MINIMUM_LEVEL] ?? []);
        foreach ((array)($level['head'] ?? []) as $id => $unused) {
            if (isset($level[self::LABEL_QUIZ_ID][$id], $level[self::LABEL_QUIZ_MINIMUM_LEVEL][$id])) {
                $data[] = $withScope($id, [
                    'condition' => self::LABEL_QUIZ_PASSED_MINIMUM_LEVEL,
                    self::LABEL_QUIZ_ID => $level[self::LABEL_QUIZ_ID][$id],
                    self::LABEL_QUIZ_MINIMUM_LEVEL => $level[self::LABEL_QUIZ_MINIMUM_LEVEL][$id],
                ]);
            }
        }
        $form = (array)($posted[self::LABEL_FORM_FILLED] ?? []);
        foreach ((array)($form['head'] ?? []) as $id => $unused) {
            if (isset($form[self::LABEL_FORM_ID][$id])) {
                $data[] = $withScope($id, ['condition' => self::LABEL_FORM_FILLED, self::LABEL_FORM_ID => $form[self::LABEL_FORM_ID][$id]]);
            }
        }

        return $data;
    }

    /**
     * `course/module` strings, `*` for any, into scope entries.
     *
     * @return list<array<string, string>>
     */
    private function extractScope(mixed $scope): array
    {
        $results = [];
        foreach (is_array($scope) ? $scope : [$scope] as $item) {
            $parts = is_string($item) ? explode('/', $item) : [];
            if (count($parts) < 2) {
                continue;
            }
            $result = ($parts[0] === '*' ? [] : ['course' => $parts[0]]) + ($parts[1] === '*' ? [] : ['module' => $parts[1]]);
            if ($result !== []) {
                $results[] = $result;
            }
        }

        return $results;
    }
}
