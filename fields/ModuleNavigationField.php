<?php

namespace YesWiki\Lms\Field;

use Psr\Container\ContainerInterface;
use YesWiki\Content\Attribute\Field;
use YesWiki\Lms\Service\CourseManager;

/** A module's status line and its start (or resume) button, which also records that the learner opened it. */
#[Field(['navigationmodule', 'modulenavigation'])]
class ModuleNavigationField extends LmsField
{
    protected CourseManager $courseManager;

    public function __construct(array $values, ContainerInterface $services)
    {
        parent::__construct($values, $services);
        $this->courseManager = $services->get(CourseManager::class);
    }

    protected function renderStatic($entry)
    {
        $currentTag = $this->getCurrentTag($entry);
        if ($currentTag === null) {
            return '';
        }
        $course = $this->courseContext->getContextualCourse();
        $module = is_array($entry) && $this->courseManager->isModuleEntry($entry) ? $this->courseManager->moduleFromEntry($entry) : null;
        if ($course === null || $module === null || !$course->hasModule($module->getTag())) {
            return '';
        }

        $learner = $this->learnerManager->getLearner();
        if ($learner !== null && $module->isAccessibleBy($learner, $course)) {
            $this->learnerManager->saveModuleProgress($course, $module);
        }
        [$nextActivityTag, $labelStart, $statusMsg] = $this->courseContext->getLastAccessibleActivityTagAndLabelForLearner($learner, $course, $module);

        return $this->render('@lms/fields/module-navigation.twig', [
            'disabledLink' => !$module->isAccessibleBy($learner, $course),
            'statusMsg' => $statusMsg,
            'labelStart' => $labelStart,
            'course' => $course,
            'module' => $module,
            'nextModule' => $course->getNextModule($module->getTag()),
            'previousModule' => $course->getPreviousModule($module->getTag()),
            'nextActivityTag' => $nextActivityTag ?? $module->getTag(),
        ]);
    }
}
