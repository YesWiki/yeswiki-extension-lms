<?php

namespace YesWiki\Lms\Service;

use Carbon\Carbon;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Kernel\Service\TripleStore;
use YesWiki\Lms\Entity\Activity;
use YesWiki\Lms\Entity\Course;
use YesWiki\Lms\Entity\Learner;
use YesWiki\Lms\Entity\Module;

/** Quiz results, one `lms-quiz-results` triple per attempt, read and written for the signed-in learner (or anyone, by an admin). */
class QuizManager
{
    public const QUIZ_RESULT_PROPERTY = 'https://yeswiki.net/vocabulary/lms-quiz-results';
    public const STATUS_LABEL = 'status';
    public const RESULTS_LABEL = 'results';
    public const RESULT_LABEL = 'result';
    public const MESSAGE_LABEL = 'message';
    public const STATUS_CODE_OK = 0;
    public const STATUS_CODE_ERROR = 1;
    public const STATUS_CODE_NO_RESULT = 2;

    public function __construct(
        private readonly TripleStore $tripleStore,
        private readonly CourseManager $courseManager,
        private readonly LearnerManager $learnerManager,
        private readonly UserManager $userManager,
        private readonly DateManager $dateManager,
    ) {
    }

    /**
     * Results matching what is named; null narrows nothing.
     *
     * @return array<string, mixed>
     */
    public function getQuizResults(?string $userId = null, ?string $courseId = null, ?string $moduleId = null, ?string $activityId = null, ?string $quizId = null): array
    {
        $data = $this->checkParams($userId, $courseId, $moduleId, $activityId, $quizId);
        if ($data[self::STATUS_LABEL] === self::STATUS_CODE_ERROR) {
            return $data;
        }
        $results = $this->findResults($data);
        if ($results === []) {
            return [self::STATUS_LABEL => self::STATUS_CODE_NO_RESULT, self::MESSAGE_LABEL => 'No results'];
        }

        return [self::STATUS_LABEL => self::STATUS_CODE_OK, self::RESULTS_LABEL => $results];
    }

    /** @return array<string, mixed> */
    public function saveQuizResultForAUserAndAQuiz(?string $userId, string $courseId, string $moduleId, string $activityId, string $quizId, float $result): array
    {
        foreach (['courseId' => $courseId, 'moduleId' => $moduleId, 'activityId' => $activityId, 'quizId' => $quizId] as $name => $value) {
            if ($value === '') {
                return [self::STATUS_LABEL => self::STATUS_CODE_ERROR, self::MESSAGE_LABEL => '{' . $name . '} should be defined'];
            }
        }
        $data = $this->checkParams($userId, $courseId, $moduleId, $activityId, $quizId);
        if ($data[self::STATUS_LABEL] === self::STATUS_CODE_ERROR) {
            return $data;
        }
        $learner = $data['learner'] ?? $this->learnerManager->getLearner();
        if (!$learner instanceof Learner || !$data['course'] instanceof Course || !$data['module'] instanceof Module || !$data['activity'] instanceof Activity) {
            return [self::STATUS_LABEL => self::STATUS_CODE_ERROR, self::MESSAGE_LABEL => 'You should be connected to save a result'];
        }

        $code = $this->tripleStore->create(
            $learner->getUsername(),
            self::QUIZ_RESULT_PROPERTY,
            (string)json_encode([
                'course' => $data['course']->getTag(),
                'module' => $data['module']->getTag(),
                'activity' => $data['activity']->getTag(),
                'quizId' => $quizId,
                'log_time' => $this->dateManager->formatDatetime(Carbon::now()),
                self::RESULT_LABEL => $result,
            ]),
            '',
            ''
        );
        if ($code === 0) {
            return [self::STATUS_LABEL => self::STATUS_CODE_OK];
        }

        return [
            self::STATUS_LABEL => self::STATUS_CODE_ERROR,
            self::MESSAGE_LABEL => "Error when saving results: $result% for quiz '$quizId' in activity '{$data['activity']->getTag()}' for user: {$learner->getUsername()}"
                . ($code === 3 ? ', triple already existing!' : '!'),
        ];
    }

    /** @return array<string, mixed> */
    public function deleteQuizResults(?string $userId = null, ?string $courseId = null, ?string $moduleId = null, ?string $activityId = null, ?string $quizId = null, ?string $logTime = null): array
    {
        $current = $this->learnerManager->getLearner();
        if ($current === null || !$current->isAdmin()) {
            return [self::STATUS_LABEL => self::STATUS_CODE_ERROR, self::MESSAGE_LABEL => 'DELETE only authorized for admins!'];
        }
        $data = $this->checkParams($userId, $courseId, $moduleId, $activityId, $quizId);
        if ($data[self::STATUS_LABEL] === self::STATUS_CODE_ERROR) {
            return $data;
        }
        if (!empty($logTime)) {
            $data['log_time'] = $logTime;
        }
        $results = $this->findResults($data, true);
        if ($results === []) {
            return [self::STATUS_LABEL => self::STATUS_CODE_NO_RESULT, self::MESSAGE_LABEL => 'No results'];
        }
        foreach ($results as $result) {
            if (!$this->tripleStore->delete($result['learner'], self::QUIZ_RESULT_PROPERTY, $result['raw'], '', '')) {
                return [self::STATUS_LABEL => self::STATUS_CODE_ERROR, self::MESSAGE_LABEL => "Error when deleting quiz'results for {$result['learner']}"];
            }
        }

        return [self::STATUS_LABEL => self::STATUS_CODE_OK];
    }

    /**
     * For each learner, course, module, activity and quiz, the best attempt only.
     *
     * @param list<array<string, mixed>> $results
     *
     * @return list<array<string, mixed>>
     */
    public function keepOnlyBestResult(array $results): array
    {
        $best = [];
        foreach ($results as $result) {
            $key = implode('_', array_map(fn ($name) => (string)$result[$name], ['learner', 'course', 'module', 'activity', 'quizId']));
            if (!isset($best[$key]) || (float)$result[self::RESULT_LABEL] > (float)$best[$key][self::RESULT_LABEL]) {
                $best[$key] = $result;
            }
        }

        return array_values($best);
    }

    public function hasQuizResults(?string $userId = null, ?string $courseId = null, ?string $moduleId = null, ?string $activityId = null, ?string $quizId = null): bool
    {
        return $this->getQuizResults($userId, $courseId, $moduleId, $activityId, $quizId)[self::STATUS_LABEL] === self::STATUS_CODE_OK;
    }

    /** @return array<string, mixed> */
    private function checkParams(?string $userId, ?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): array
    {
        $course = $module = $activity = $learner = null;
        if (!empty($courseId) && !$course = $this->courseManager->getCourse($courseId)) {
            return $this->error("Not existing {courseId}: $courseId");
        }
        if (!empty($moduleId)) {
            if ($course === null) {
                return $this->error('{courseId} should be defined when {moduleId} is defined !');
            }
            if (!$module = $course->getModule($moduleId)) {
                return $this->error("{moduleId}: $moduleId is not a module of the {courseId}: $courseId");
            }
        }
        if (!empty($activityId)) {
            if ($module === null) {
                return $this->error('{courseId} and {moduleId} should be defined when {activityId} is defined !');
            }
            if (!$activity = $module->getActivity($activityId)) {
                return $this->error("{activityId}: $activityId is not an activity of the {moduleId}: $moduleId");
            }
        }

        $current = $this->learnerManager->getLearner();
        if ($current === null) {
            return $this->error('You should be connected to read quiz results !');
        }
        if (!empty($userId)) {
            if ($this->userManager->getOneByName($userId) === null) {
                return $this->error("{userId}: $userId is not existing !");
            }
            $learner = $this->learnerManager->getLearner($userId);
            if (!$current->isAdmin() && $current->getUsername() !== $userId) {
                return $this->error('You can not read results for other learner than you !');
            }
        } elseif (!$current->isAdmin()) {
            $learner = $current;
        }

        return [
            self::STATUS_LABEL => self::STATUS_CODE_OK,
            'learner' => $learner,
            'course' => $course,
            'module' => $module,
            'activity' => $activity,
            'quizId' => $quizId,
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array<string, mixed>>
     */
    private function findResults(array $data, bool $withRaw = false): array
    {
        $learner = $data['learner'] instanceof Learner ? $data['learner']->getUsername() : null;
        $wanted = array_filter([
            'course' => $data['course'] instanceof Course ? $data['course']->getTag() : null,
            'module' => $data['module'] instanceof Module ? $data['module']->getTag() : null,
            'activity' => $data['activity'] instanceof Activity ? $data['activity']->getTag() : null,
            'quizId' => $data['quizId'] ?: null,
            'log_time' => $data['log_time'] ?? null,
        ], fn ($value) => $value !== null);
        $like = $wanted === [] ? '%' : '%' . implode('%', array_map(fn ($key, $value) => '"' . $key . '":' . json_encode($value), array_keys($wanted), $wanted)) . '%';

        $results = [];
        foreach ($this->tripleStore->getMatching($learner, self::QUIZ_RESULT_PROPERTY, $like, '=', '=', 'LIKE') as $triple) {
            $values = json_decode((string)$triple['value'], true);
            if (!is_array($values)) {
                continue;
            }
            foreach ($wanted as $key => $value) {
                if ((string)($values[$key] ?? '') !== (string)$value) {
                    continue 2;
                }
            }
            $results[] = [
                'learner' => (string)$triple['resource'],
                'course' => $values['course'] ?? '',
                'module' => $values['module'] ?? '',
                'activity' => $values['activity'] ?? '',
                'quizId' => $values['quizId'] ?? '',
                'log_time' => $values['log_time'] ?? '',
                self::RESULT_LABEL => $values[self::RESULT_LABEL] ?? 0,
            ] + ($withRaw ? ['raw' => (string)$triple['value']] : []);
        }

        return $results;
    }

    /** @return array<string, mixed> */
    private function error(string $message): array
    {
        return [self::STATUS_LABEL => self::STATUS_CODE_ERROR, self::MESSAGE_LABEL => $message];
    }
}
