<?php

namespace YesWiki\Lms\Field;

use Psr\Container\ContainerInterface;
use YesWiki\Content\Attribute\Field;
use YesWiki\Content\Field\BazarField;
use YesWiki\Content\Field\ContributesNoSearchableText;
use YesWiki\Content\Service\FormManager;
use YesWiki\Content\Service\FormPropertiesService;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Lms\Entity\ExtraActivityLog;
use YesWiki\Lms\Service\CourseContext;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\ExtraActivityManager;
use YesWiki\Lms\Service\LearnerManager;

/** The extra activity an attendance sheet entry stands for: when, for which course, who attended. */
#[Field(['extraactivity'])]
class ExtraActivityField extends BazarField
{
    use ContributesNoSearchableText;

    private const SUFFIXES = ['start', 'end', 'course', 'module', 'registeredLearnerNames', 'tag'];

    public function __construct(array $values, ContainerInterface $services)
    {
        parent::__construct($values, $services);
        $this->label = null;
        $this->default = '';
    }

    protected function renderStatic($entry)
    {
        $log = $this->logOf($entry);
        if ($log === null) {
            return '';
        }
        $learner = $this->getService(LearnerManager::class)->getLearner();
        $learners = [];
        if ($learner !== null && $learner->isAdmin()) {
            foreach ($log->getRegisteredLearnerNames() as $name) {
                $learners[$name] = $this->getService(LearnerManager::class)->getLearner($name);
            }
        }

        return $this->render('@lms/fields/extra-activity.twig', ['extraActivityLog' => $log, 'learners' => $learners]);
    }

    protected function renderInput($entry)
    {
        $log = $this->logOf($entry);
        $course = $log?->getCourse() ?? $this->getService(CourseContext::class)->getContextualCourse();
        $learnerManager = $this->getService(LearnerManager::class);

        $learners = [];
        foreach ($this->getService(UserManager::class)->getAll() as $user) {
            $learners[$user->getName()] = $learnerManager->getLearner($user->getName())?->getFullName() ?? $user->getName();
        }
        $courses = [];
        foreach ($this->getService(CourseManager::class)->getAllCourses() as $oneCourse) {
            $courses[$oneCourse->getTag()] = $oneCourse->getTitle();
        }
        $modules = [];
        foreach ($course?->getModules() ?? [] as $module) {
            $modules[$module->getTag()] = $module->getTitle();
        }

        return $this->render('@lms/inputs/extra-activity.twig', [
            'courses' => $courses,
            'course' => $course,
            'modules' => $modules,
            'module' => $log?->getModule()?->getTag(),
            'learners' => $learners,
            'extraActivityLog' => $log,
        ]);
    }

    public function requiresTagBeforeFormatting()
    {
        return true;
    }

    public function formatValuesBeforeSave($entry)
    {
        $property = (string)$this->getPropertyName();
        $toRemove = array_map(fn ($suffix) => $property . '_' . $suffix, self::SUFFIXES);
        if (!$this->canEdit($entry)) {
            $value = $this->getValue($entry);

            return ($value ? [$property => $value] : []) + ['fields-to-remove' => $toRemove];
        }

        $data = ['title' => $this->titleOf($entry), 'relatedLink' => (string)($entry['tag'] ?? '')];
        foreach (self::SUFFIXES as $suffix) {
            $data[$suffix] = $entry[$property . '_' . $suffix] ?? null;
        }
        $tag = $this->getService(ExtraActivityManager::class)->saveExtraActivity($data);

        return [$property => $tag, 'fields-to-remove' => $toRemove];
    }

    /** @param array<string, mixed>|null $entry */
    private function logOf($entry): ?ExtraActivityLog
    {
        $value = $this->getValue($entry);

        return is_string($value) && $value !== '' ? $this->getService(ExtraActivityManager::class)->getExtraActivityLog($value) : null;
    }

    /** @param array<string, mixed>|null $entry */
    private function titleOf($entry): string
    {
        $form = $this->getService(FormManager::class)->getOne((string)($entry['form_id'] ?? ''));
        $titleField = $this->getService(FormPropertiesService::class)->titleFieldName($form);
        $title = $titleField !== null ? ($entry[$titleField] ?? null) : ($entry['title'] ?? null);

        return is_scalar($title) ? trim((string)$title) : '';
    }
}
