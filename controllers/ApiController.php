<?php

namespace YesWiki\Lms\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use YesWiki\Core\ApiResponse;
use YesWiki\Core\YesWikiController;
use YesWiki\Kernel\Service\UrlFormatter;
use YesWiki\Lms\Service\ConditionsChecker;
use YesWiki\Lms\Service\QuizManager;
use YesWiki\Render\Service\TemplateEngine;

/** `/api/lms/…`: quiz results read, saved and deleted, and the navigation conditions of an activity. */
class ApiController extends YesWikiController
{
    private const OPTIONAL = ['courseId' => null, 'moduleId' => null, 'activityId' => null, 'quizId' => null];

    #[Route('/api/lms/users/{userId}/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}', methods: ['GET'], defaults: self::OPTIONAL, options: ['acl' => ['public', '+']])]
    public function getQuizResultsForAUser(Request $request, string $userId, ?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): ApiResponse
    {
        return $this->quizResults($request, $userId, $courseId, $moduleId, $activityId, $quizId);
    }

    #[Route('/api/lms/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}', methods: ['GET'], defaults: self::OPTIONAL, options: ['acl' => ['public', '+']])]
    public function getQuizResults(Request $request, ?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): ApiResponse
    {
        return $this->quizResults($request, null, $courseId, $moduleId, $activityId, $quizId);
    }

    #[Route('/api/lms/users/{userId}/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}', methods: ['POST'], options: ['acl' => ['public', '+']])]
    public function saveQuizResultForAUser(Request $request, string $userId, string $courseId, string $moduleId, string $activityId, string $quizId): ApiResponse
    {
        return $this->saveQuizResult($request, $userId, $courseId, $moduleId, $activityId, $quizId);
    }

    #[Route('/api/lms/users/{userId}/quizresults/{quizId}', methods: ['POST'], options: ['acl' => ['public', '+']])]
    public function saveQuizResultForAUserByPost(Request $request, string $userId, string $quizId): ApiResponse
    {
        foreach (['course', 'module', 'activity'] as $key) {
            if (!$request->request->has($key)) {
                return $this->response([QuizManager::STATUS_LABEL => QuizManager::STATUS_CODE_ERROR, QuizManager::MESSAGE_LABEL => "you must define \$_POST['$key']"], 400);
            }
        }

        return $this->saveQuizResult(
            $request,
            $userId,
            (string)$request->request->get('course'),
            (string)$request->request->get('module'),
            (string)$request->request->get('activity'),
            $quizId
        );
    }

    #[Route('/api/lms/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}', methods: ['POST'], options: ['acl' => ['public', '+']])]
    public function saveQuizResultForCurrentUser(Request $request, string $courseId, string $moduleId, string $activityId, string $quizId): ApiResponse
    {
        return $this->saveQuizResult($request, null, $courseId, $moduleId, $activityId, $quizId);
    }

    #[Route('/api/lms/users/{userId}/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}', methods: ['DELETE'], defaults: self::OPTIONAL, options: ['acl' => ['+']])]
    public function deleteQuizResultsForAUser(string $userId, ?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): ApiResponse
    {
        return $this->deleteQuizResults($userId, $courseId, $moduleId, $activityId, $quizId);
    }

    #[Route('/api/lms/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}', methods: ['DELETE'], defaults: self::OPTIONAL, options: ['acl' => ['+']])]
    public function deleteQuizResultsForAll(?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): ApiResponse
    {
        return $this->deleteQuizResults(null, $courseId, $moduleId, $activityId, $quizId);
    }

    #[Route('/api/lms/activity-navigation-conditions/{courseId}/{moduleId}/{activityId}', methods: ['GET'], options: ['acl' => ['public', '+']])]
    public function checkActivityNavigationConditions(string $courseId, string $moduleId, string $activityId): ApiResponse
    {
        $result = $this->getService(ConditionsChecker::class)->checkActivityNavigationConditions($courseId, $moduleId, $activityId);
        $code = $result->getErrorStatus() ? 400 : 200;

        return $this->response($result->jsonSerialize(), $code);
    }

    #[Route('/api/lms', methods: ['GET'], options: ['acl' => ['public']])]
    public function onlineDoc(): Response
    {
        return new Response($this->getService(TemplateEngine::class)->renderPage($this->getDocumentation()));
    }

    /** The lms part of `/api`'s documentation. */
    public function getDocumentation(): string
    {
        $url = $this->getService(UrlFormatter::class);
        $api = fn (string $path) => htmlspecialchars($url->href('', 'api/lms/' . $path));

        return $this->getService(TemplateEngine::class)->render('@lms/api-documentation.twig', [
            'quizResults' => $api('users/{userId}/quizresults/{courseId}/{moduleId}/{activityId}/{quizId}'),
            'allQuizResults' => $api('quizresults/{courseId}/{moduleId}/{activityId}/{quizId}'),
            'byPost' => $api('users/{userId}/quizresults/{quizId}'),
            'conditions' => $api('activity-navigation-conditions/{courseId}/{moduleId}/{activityId}'),
            'statusOk' => QuizManager::STATUS_CODE_OK,
            'statusError' => QuizManager::STATUS_CODE_ERROR,
            'statusNoResult' => QuizManager::STATUS_CODE_NO_RESULT,
        ]);
    }

    private function quizResults(Request $request, ?string $userId, ?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): ApiResponse
    {
        if ($courseId === null) {
            $courseId = $this->queryValue($request, 'course');
            $moduleId = $this->queryValue($request, 'module');
            $activityId = $this->queryValue($request, 'activity');
        }
        $result = $this->getService(QuizManager::class)->getQuizResults($userId, $courseId, $moduleId, $activityId, $quizId);

        return $this->response($result, match ($result[QuizManager::STATUS_LABEL]) {
            QuizManager::STATUS_CODE_OK => 200,
            QuizManager::STATUS_CODE_ERROR => 500,
            default => 400,
        });
    }

    private function saveQuizResult(Request $request, ?string $userId, string $courseId, string $moduleId, string $activityId, string $quizId): ApiResponse
    {
        if (!$request->request->has(QuizManager::RESULT_LABEL)) {
            return $this->response([QuizManager::STATUS_LABEL => QuizManager::STATUS_CODE_ERROR, QuizManager::MESSAGE_LABEL => "you must define \$_POST['result']"], 400);
        }
        $result = $this->getService(QuizManager::class)->saveQuizResultForAUserAndAQuiz($userId, $courseId, $moduleId, $activityId, $quizId, (float)$request->request->get(QuizManager::RESULT_LABEL));

        return $this->response($result, $result[QuizManager::STATUS_LABEL] === QuizManager::STATUS_CODE_OK ? 200 : 400);
    }

    private function deleteQuizResults(?string $userId, ?string $courseId, ?string $moduleId, ?string $activityId, ?string $quizId): ApiResponse
    {
        $result = $this->getService(QuizManager::class)->deleteQuizResults($userId, $courseId, $moduleId, $activityId, $quizId);

        return $this->response($result, match ($result[QuizManager::STATUS_LABEL]) {
            QuizManager::STATUS_CODE_OK => 200,
            QuizManager::STATUS_CODE_ERROR => 500,
            default => 400,
        });
    }

    private function queryValue(Request $request, string $name): ?string
    {
        $value = $request->query->get($name);

        return is_scalar($value) && (string)$value !== '' ? (string)$value : null;
    }

    /** @param array<string, mixed> $data */
    private function response(array $data, int $code): ApiResponse
    {
        return new ApiResponse(['code' => $code] + $data, $code);
    }
}
