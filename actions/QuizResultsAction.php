<?php

namespace YesWiki\Lms\Action;

use YesWiki\Core\YesWikiAction;
use YesWiki\Kernel\Component\Category;
use YesWiki\Kernel\Component\Component;
use YesWiki\Kernel\Component\ProvidesComponents;
use YesWiki\Kernel\Component\Setting;
use YesWiki\Kernel\Performable\RegisteredAction;
use YesWiki\Kernel\Service\PageContext;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\DateManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\QuizManager;

/** `{{quizresults}}`: for admins, the quiz results of a course, a module, an activity or a learner, which they may delete. */
class QuizResultsAction extends YesWikiAction implements RegisteredAction, ProvidesComponents
{
    private const FILTERS = ['course', 'module', 'activity', 'quizId', 'learner'];
    private const FLAGS = ['rawdata', 'onlybest', 'noadmins'];

    public static function performableName(): string
    {
        return 'quizresults';
    }

    public function components(): array
    {
        return [
            Component::for('quizresults')
                ->category(Category::Admin)
                ->label(_t('LMS_QUIZRESULTS_LABEL'))
                ->description(_t('LMS_QUIZRESULTS_DESCRIPTION'))
                ->icon('list-check')
                ->adminOnly()
                ->settings(
                    Setting::entry('course')->label(_t('LMS_COURSE')),
                    Setting::entry('module')->label(_t('LMS_MODULE')),
                    Setting::entry('activity')->label(_t('LMS_ACTIVITY')),
                    Setting::text('quizId')->label(_t('LMS_QUIZRESULTS_QUIZID')),
                    Setting::checkbox('onlybest')->label(_t('LMS_QUIZRESULTS_ONLYBEST')),
                    Setting::checkbox('noadmins')->label(_t('LMS_QUIZRESULTS_NOADMINS')),
                    Setting::checkbox('rawdata')->label(_t('LMS_QUIZRESULTS_RAWDATA')),
                ),
        ];
    }

    public function formatArguments($arg): array
    {
        $query = $this->getRequest()->query;
        $read = fn (string $name) => $query->has($name) ? $query->get($name) : ($arg[$name] ?? null);
        $arguments = [];
        foreach (self::FILTERS as $name) {
            $value = $read($name);
            $arguments[$name] = is_scalar($value) && (string)$value !== '' ? (string)$value : null;
        }
        foreach (self::FLAGS as $name) {
            $arguments[$name] = $this->formatBoolean($read($name), false);
        }
        $logTime = $query->get('log_time');
        $mode = $read('quiz_results_mode');

        return $arguments + [
            'log_time' => is_scalar($logTime) && (string)$logTime !== '' ? (string)$logTime : null,
            'urlParams' => $this->formatArray($query->get('urlParams')),
            'quiz_results_mode' => is_scalar($mode) ? (string)$mode : null,
            'content' => $this->getService(PageContext::class)->getMethod() === 'render' ? '{{quizresults}}' : null,
        ];
    }

    public function run(): string
    {
        $current = $this->getService(LearnerManager::class)->getLearner();
        if ($current === null || !$current->isAdmin()) {
            return empty($this->arguments['calledBy'])
                ? $this->render('@core/alert-message.twig', ['type' => 'danger', 'message' => htmlspecialchars(_t('ACLS_RESERVED_FOR_ADMINS') . ' (quizresults)')])
                : '';
        }
        if (!empty($this->arguments['calledBy']) && empty($this->arguments['quiz_results_mode'])) {
            return '';
        }
        if ($this->arguments['quiz_results_mode'] === 'delete') {
            $this->delete();
        }

        $quizManager = $this->getService(QuizManager::class);
        $raw = $quizManager->getQuizResults(...array_map(fn ($name) => $this->arguments[$name], ['learner', 'course', 'module', 'activity', 'quizId']));
        if ($raw[QuizManager::STATUS_LABEL] === QuizManager::STATUS_CODE_ERROR) {
            return $this->render('@core/alert-message.twig', ['type' => 'danger', 'message' => htmlspecialchars((string)$raw[QuizManager::MESSAGE_LABEL])]);
        }
        $results = $raw[QuizManager::RESULTS_LABEL] ?? [];
        if ($this->arguments['onlybest']) {
            $results = $quizManager->keepOnlyBestResult($results);
        }
        $results = $this->arguments['rawdata'] ? $results : $this->withObjects($results);
        if ($this->arguments['noadmins']) {
            $learnerManager = $this->getService(LearnerManager::class);
            $results = array_values(array_filter($results, fn (array $result) => !($learnerManager->getLearner(is_string($result['learner']) ? $result['learner'] : $result['learner']->getUsername())?->isAdmin() ?? false)));
        }

        $urlParams = [];
        foreach ([...self::FILTERS, ...self::FLAGS, 'content'] as $name) {
            if (!empty($this->arguments[$name])) {
                $urlParams[$name] = $this->arguments[$name];
            }
        }

        return $this->render('@lms/quiz-results.twig', [
            'results' => $results,
            'rawdata' => $this->arguments['rawdata'],
            'urlParams' => $urlParams,
            'handler' => !empty($this->arguments['content']) ? 'render' : '',
            'datetimeFormat' => DateManager::DATETIME_FORMAT,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $results
     *
     * @return list<array<string, mixed>>
     */
    private function withObjects(array $results): array
    {
        $courseManager = $this->getService(CourseManager::class);
        $learnerManager = $this->getService(LearnerManager::class);
        $dateManager = $this->getService(DateManager::class);
        $cache = [];
        $cached = function (string $kind, string $tag, callable $load) use (&$cache) {
            return $cache[$kind][$tag] ??= $load($tag);
        };

        return array_map(fn (array $result) => [
            'course' => $cached('course', (string)$result['course'], fn ($tag) => $courseManager->getCourse($tag)),
            'module' => $cached('module', (string)$result['module'], fn ($tag) => $courseManager->getModule($tag)),
            'activity' => $cached('activity', (string)$result['activity'], fn ($tag) => $courseManager->getActivity($tag)),
            'learner' => $cached('learner', (string)$result['learner'], fn ($tag) => $learnerManager->getLearner($tag)),
            'log_time' => $dateManager->createDatetimeFromString((string)$result['log_time']),
        ] + $result, $results);
    }

    private function delete(): void
    {
        $this->getService(QuizManager::class)->deleteQuizResults(
            ...array_map(fn ($name) => $this->arguments[$name], ['learner', 'course', 'module', 'activity', 'quizId', 'log_time'])
        );
        foreach ([...self::FILTERS, 'log_time', 'content', 'quiz_results_mode'] as $name) {
            if (!in_array($name, $this->arguments['urlParams'], true)) {
                $this->arguments[$name] = null;
            }
        }
        foreach (self::FLAGS as $name) {
            if (!in_array($name, $this->arguments['urlParams'], true)) {
                $this->arguments[$name] = false;
            }
        }
    }
}
