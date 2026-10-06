<?php

namespace YesWiki\Lms\Service;

use YesWiki\Content\Service\ContentImage;
use YesWiki\Kernel\Service\CurrentRequest;
use YesWiki\Kernel\Service\PageContext;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Entity\Activity;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;
use YesWiki\Lms\Entity\ModuleStatus;

/** The course and module a page is being read in, from `?course=` and `?module=` and the page itself. */
class CourseContext
{
    public function __construct(
        private readonly CourseManager $courseManager,
        private readonly LearnerManager $learnerManager,
        private readonly DateManager $dateManager,
        private readonly PageContext $pageContext,
        private readonly CurrentRequest $currentRequest,
        private readonly UrlFormatter $urlFormatter,
        private readonly ContentImage $contentImage,
        private readonly LmsConfig $config,
    ) {
    }

    public function query(string $name): ?string
    {
        $value = $this->currentRequest->get()->query->get($name);

        return is_scalar($value) && (string)$value !== '' ? (string)$value : null;
    }

    /** The page the request is for, without its handler. */
    public function currentPageTag(): string
    {
        $tag = $this->pageContext->getRequestedTag();

        return $tag !== '' ? $tag : $this->pageContext->getTag();
    }

    /** The course named by `?course=`, otherwise the oldest course, otherwise none. */
    public function getContextualCourse(): ?Course
    {
        $courseTag = $this->query('course');
        if ($courseTag !== null && ($course = $this->courseManager->getCourse($courseTag)) !== null) {
            return $course;
        }

        return $this->courseManager->getAllCourses()[0] ?? null;
    }

    /** The module of $course the current page belongs to: `?module=` when it holds the page, the page itself when it is a module, the first module holding it. */
    public function getContextualModule(?Course $course, ?string $pageTag = null): ?Module
    {
        $pageTag ??= $this->currentPageTag();
        if ($course === null || $pageTag === '') {
            return null;
        }
        $activity = $this->getParentTabActivity($this->courseManager->activityByTag($pageTag));

        $moduleTag = $this->query('module');
        if ($moduleTag !== null) {
            $module = $course->getModule($moduleTag);

            return $module !== null && $module->hasActivity($activity->getTag()) ? $module : null;
        }
        $module = $course->getModule($activity->getTag());
        if ($module !== null) {
            return $module;
        }
        foreach ($course->getModules() as $module) {
            if ($module->hasActivity($activity->getTag())) {
                return $module;
            }
        }

        return null;
    }

    /** With tabs on, `MyActivity2` and `MyActivity3` stand for `MyActivity`, which is what modules list. */
    public function getParentTabActivity(Activity $activity): Activity
    {
        if (!$this->config->tabsEnabled()) {
            return $activity;
        }
        $parentTag = (string)preg_replace('/[0-9]*$/', '', $activity->getTag());

        return $parentTag !== $activity->getTag() ? ($this->courseManager->getActivity($parentTag) ?? $activity) : $activity;
    }

    public function activitiesCanBeDisplayedWithoutContext(): bool
    {
        return $this->config->showActivitiesWithoutContext();
    }

    public function moduleStatusMessage(Course $course, Module $module): string
    {
        $date = $module->getOpeningDate();

        return match ($module->getStatus($course)) {
            ModuleStatus::CLOSED => _t('LMS_CLOSED_MODULE'),
            ModuleStatus::TO_BE_OPEN => _t('LMS_MODULE_WILL_OPEN') . ($date ? ' ' . $this->dateManager->diffToNowInReadableFormat($date) . ' (' . $this->dateManager->formatLongDate($date) . ')' : ''),
            ModuleStatus::OPEN => _t('LMS_OPEN_MODULE') . ($date ? ' ' . _t('LMS_SINCE') . ' ' . $this->dateManager->diffToNowInReadableFormat($date) . ' (' . $this->dateManager->formatLongDate($date) . ')' : ''),
            ModuleStatus::NOT_ACCESSIBLE => _t('LMS_MODULE_NOT_ACCESSIBLE'),
            default => _t('LMS_UNKNOWN_STATUS_MODULE'),
        };
    }

    /**
     * The activity a learner should go to in a module, the button's label and the module's status line.
     *
     * @return array{0: ?string, 1: string, 2: string}
     */
    public function getLastAccessibleActivityTagAndLabelForLearner(?Learner $learner, Course $course, Module $module): array
    {
        $nextActivityTag = null;
        $isFinished = false;
        if ($learner !== null) {
            $nextActivityTag = $this->courseManager->getLastAccessibleActivityTagForLearner($learner, $course, $module);
            $isFinished = $module->getLastActivityTag() === $nextActivityTag && $learner->hasFinishedModule($course, $module);
        }

        if ($learner !== null && $learner->isAdmin() && $module->getStatus($course) != ModuleStatus::OPEN) {
            $label = _t('LMS_BEGIN_ONLY_ADMIN');
        } elseif ($learner === null || $nextActivityTag === null) {
            $label = _t('LMS_BEGIN');
        } else {
            $label = $isFinished ? _t('LMS_RESTART') : _t('LMS_RESUME');
        }

        if ($learner === null || $isFinished || $nextActivityTag === null) {
            $nextActivityTag = $module->getFirstActivityTag();
        }

        $statusMsg = $module->getStatus($course) == ModuleStatus::OPEN && !$module->isAccessibleBy($learner, $course)
            ? _t('LMS_MODULE_NOT_ACCESSIBLE')
            : $this->moduleStatusMessage($course, $module);

        return [$nextActivityTag, $label, $statusMsg];
    }

    /**
     * What the module card on a course page shows.
     *
     * @return array<string, mixed>
     */
    public function moduleCard(Course $course, Module $module): array
    {
        $learner = $this->learnerManager->getLearner();
        $disabledLink = !$module->isAccessibleBy($learner, $course);
        [$nextActivityTag, $labelStart, $statusMsg] = $this->getLastAccessibleActivityTagAndLabelForLearner($learner, $course, $module);

        return [
            'module' => $module,
            'image' => $this->contentImage->urlFor(['tag' => $module->getTag(), 'body' => $module->getFields() ?? []], 'entry'),
            'imageSize' => $this->config->moduleImageSize(),
            'activityLink' => !$disabledLink && $nextActivityTag !== null
                ? $this->urlFormatter->href('', $nextActivityTag, ['course' => $course->getTag(), 'module' => $module->getTag()], false)
                : null,
            'labelStart' => $labelStart,
            'statusMsg' => $statusMsg,
            'disabledLink' => $disabledLink,
            'status' => $module->getStatus($course),
        ];
    }
}
