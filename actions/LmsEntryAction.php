<?php

namespace YesWiki\Lms\Action;

use YesWiki\Content\Field\BazarField;
use YesWiki\Content\Service\FormManager;
use YesWiki\Content\Service\FormPropertiesService;
use YesWiki\Content\Service\PageManager;
use YesWiki\Core\YesWikiAction;
use YesWiki\Kernel\Performable\RegisteredAction;
use YesWiki\Lms\Field\ActivityNavigationField;
use YesWiki\Lms\Service\CourseContext;
use YesWiki\Lms\Service\CourseFields;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\LmsConfig;
use YesWiki\Social\Field\ReactionsField;

/** How a course, module or activity entry is shown: the `fiche-<form id>.twig` entry views hand their entry here. */
class LmsEntryAction extends YesWikiAction implements RegisteredAction
{
    public static function performableName(): string
    {
        return 'lmsentry';
    }

    public function run(): string
    {
        $entry = is_array($this->arguments['entry'] ?? null) ? $this->arguments['entry'] : [];
        if ($entry === [] || empty($entry['tag'])) {
            return '';
        }
        $courseManager = $this->getService(CourseManager::class);
        $data = [
            'entry' => $entry,
            'learner' => $this->getService(LearnerManager::class)->getLearner(),
        ];

        if ($courseManager->isActivityEntry($entry)) {
            return $this->render('@lms/activity-view.twig', $data + ['menu' => $this->menu()] + $this->activityData($entry));
        }
        if ($courseManager->isModuleEntry($entry)) {
            return $this->render('@lms/module-view.twig', $data + ['menu' => $this->menu()] + $this->moduleData($entry));
        }
        if ($courseManager->isCourseEntry($entry)) {
            $course = $courseManager->courseFromEntry($entry);
            $context = $this->getService(CourseContext::class);
            $description = $this->field($course->getFormId(), $this->getService(CourseFields::class)->descriptionProperty($course->getFormId()));

            return $this->render('@lms/course-view.twig', $data + [
                'course' => $course,
                'cards' => array_map(fn ($module) => $context->moduleCard($course, $module), $course->getModules()),
                'description' => $description ? $this->valueOnly($description->renderStaticIfPermitted($entry)) : '',
            ]);
        }

        return '';
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>
     */
    private function activityData(array $entry): array
    {
        $context = $this->getService(CourseContext::class);
        $fields = $this->getService(CourseFields::class);
        $activity = $this->getService(CourseManager::class)->activityFromEntry($entry);
        $course = $context->getContextualCourse();
        $module = $context->getContextualModule($course, $activity->getTag());
        $learner = $this->getService(LearnerManager::class)->getLearner();
        $formId = $activity->getFormId();
        $inCourse = $course !== null && $module !== null;
        $content = $this->field($formId, $fields->descriptionProperty($formId));
        $reactions = $fields->fieldOfClass($formId, ReactionsField::class);
        $navigation = $fields->fieldOfClass($formId, ActivityNavigationField::class);

        return [
            'activity' => $activity,
            'accessible' => $inCourse ? $activity->isAccessibleBy($learner, $course, $module) : $context->activitiesCanBeDisplayedWithoutContext(),
            'showTitle' => $this->getService(LmsConfig::class)->displayActivityTitle(),
            'content' => $content ? $this->valueOnly($content->renderStaticIfPermitted($entry)) : '',
            'reactions' => $inCourse && $reactions ? $reactions->renderStaticIfPermitted($entry) : '',
            'navigation' => $inCourse && $navigation ? $navigation->renderStaticIfPermitted($entry) : '',
        ];
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>
     */
    private function moduleData(array $entry): array
    {
        $fields = $this->getService(CourseFields::class);
        $form = $this->getService(FormManager::class)->getOne((string)($entry['form_id'] ?? ''));
        $hidden = [$fields->activitiesProperty(), $fields->moduleEnabledProperty(), (string)$this->getService(FormPropertiesService::class)->titleFieldName($form)];
        $fieldsHtml = [];
        foreach ($form['prepared'] ?? [] as $field) {
            if ($field instanceof BazarField && !in_array((string)$field->getPropertyName(), $hidden, true)) {
                $fieldsHtml[] = $field->renderStaticIfPermitted($entry);
            }
        }

        return ['fieldsHtml' => $fieldsHtml];
    }

    private function field(string $formId, ?string $property): ?BazarField
    {
        foreach ($this->getService(FormManager::class)->getOne($formId)['prepared'] ?? [] as $field) {
            if ($field instanceof BazarField && $property !== null && $field->getPropertyName() === $property) {
                return $field;
            }
        }

        return null;
    }

    /** A field's rendered value without its label and wrapper. */
    private function valueOnly(string $html): string
    {
        return preg_match('#<(?:div|span) class="BAZ_texte">\s*(.*)\s*</(?:div|span)>\s*</div>\s*$#s', $html, $matches) === 1 ? $matches[1] : $html;
    }

    private function menu(): string
    {
        return $this->getService(PageManager::class)->getOne('PageMenuLms') !== null
            ? $this->callAction('include', ['page' => 'PageMenuLms'])
            : '';
    }
}
