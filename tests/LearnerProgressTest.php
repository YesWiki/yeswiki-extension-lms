<?php

namespace YesWiki\Test\Lms;

use YesWiki\Identity\Service\AuthenticationService;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Kernel\Service\TripleStore;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\DateManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Lms\Service\QuizManager;

require_once __DIR__ . '/LmsTestCase.php';

/** A learner's progress and quiz results go into triples, keep their Doryphore shape, and read back the same. */
class LearnerProgressTest extends LmsTestCase
{
    private const USER_NAME = 'LmsTestLearner';

    protected function tearDown(): void
    {
        $services = $this->getWiki()->services;
        $services->get(TripleStore::class)->delete(self::USER_NAME, LearnerManager::PROGRESS_PROPERTY, null, '', '');
        $services->get(TripleStore::class)->delete(self::USER_NAME, QuizManager::QUIZ_RESULT_PROPERTY, null, '', '');
        $services->get(AuthenticationService::class)->logout();
        $user = $services->get(UserManager::class)->getOneByName(self::USER_NAME);
        if ($user !== null) {
            $services->get(UserManager::class)->delete($user);
        }
        parent::tearDown();
    }

    public function testOpeningActivitiesIsRecordedAndReadBack(): void
    {
        $this->installLms();
        $tags = $this->buildCourse(2);
        $services = $this->getWiki()->services;
        $users = $services->get(UserManager::class);
        $user = $users->getOneByName(self::USER_NAME) ?? $users->create(self::USER_NAME, 'lms-test-learner@example.com', 'Passw0rd!123');
        $this->assertNotNull($user);
        $services->get(AuthenticationService::class)->login($user);

        $courses = $services->get(CourseManager::class);
        $learners = $services->get(LearnerManager::class);
        $course = $courses->getCourse($tags['course']);
        $module = $courses->getModule($tags['module']);
        $first = $courses->getActivity($tags['activities'][0]);
        $second = $courses->getActivity($tags['activities'][1]);
        $this->assertNotNull($course);
        $this->assertNotNull($module);
        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame([$tags['module']], array_map(fn ($m) => $m->getTag(), $course->getModules()));
        $this->assertSame($tags['activities'], array_map(fn ($a) => $a->getTag(), $module->getActivities()));
        $this->assertSame(30, (int)$module->getDuration()?->totalMinutes);

        $learner = $learners->getLearner();
        $this->assertNotNull($learner);
        $this->assertSame(self::USER_NAME, $learner->getUsername());
        $this->assertFalse($learner->hasOpened($course, $module, $first));

        $this->assertTrue($learners->saveActivityProgress($course, $module, $first));
        $this->assertTrue($learners->saveActivityProgress($course, $module, $first), 'saving twice keeps one record');

        $stored = $services->get(TripleStore::class)->getAll(self::USER_NAME, LearnerManager::PROGRESS_PROPERTY, '', '');
        $this->assertCount(2, $stored, 'the activity and its module');
        $values = array_map(fn ($triple) => json_decode($triple['value'], true), $stored);
        $this->assertContains(['course', 'module', 'activity', 'log_time'], array_map('array_keys', $values));
        $this->assertContains(['course', 'module', 'log_time'], array_map('array_keys', $values));

        $learner = $learners->getLearner(self::USER_NAME);
        $this->assertNotNull($learner);
        $this->assertTrue($learner->hasOpened($course, $module, $first));
        $this->assertTrue($learner->hasOpened($course, $module));
        $this->assertFalse($learner->hasFinishedActivity($course, $module, $first));

        $learners->saveActivityProgress($course, $module, $second);
        $learner = $learners->getLearner(self::USER_NAME);
        $this->assertNotNull($learner);
        $this->assertTrue($learner->hasFinishedActivity($course, $module, $first));
        $this->assertTrue($learner->hasFinishedModule($course, $module));
        $this->assertSame([self::USER_NAME], $learners->getProgressesForAllLearners($course)->getAllUsernames());

        $interval = $services->get(DateManager::class)->createIntervalFromMinutes(42);
        $this->assertTrue($learners->saveElapsedTimeForLearner($learner, $course, $module, $second, $interval));
        $this->assertSame('00:42:00', $learners->getOneProgressForLearner($learner, $course, $module, $second)['elapsed_time'] ?? null);
        $this->assertTrue($learners->resetElapsedTimeForLearner($learner, $course, $module, $second));
        $reset = $learners->getOneProgressForLearner($learner, $course, $module, $second);
        $this->assertArrayNotHasKey('elapsed_time', $reset);

        $quiz = $services->get(QuizManager::class);
        $saved = $quiz->saveQuizResultForAUserAndAQuiz(null, $tags['course'], $tags['module'], $tags['activities'][0], 'quiz-1', 75.0);
        $this->assertSame(QuizManager::STATUS_CODE_OK, $saved[QuizManager::STATUS_LABEL]);
        $results = $quiz->getQuizResults(self::USER_NAME, $tags['course'], $tags['module'], $tags['activities'][0], 'quiz-1');
        $this->assertSame(QuizManager::STATUS_CODE_OK, $results[QuizManager::STATUS_LABEL]);
        $this->assertSame(75, (int)$results[QuizManager::RESULTS_LABEL][0][QuizManager::RESULT_LABEL]);
        $this->assertSame(
            QuizManager::STATUS_CODE_NO_RESULT,
            $quiz->getQuizResults(self::USER_NAME, $tags['course'], $tags['module'], $tags['activities'][0], 'quiz-2')[QuizManager::STATUS_LABEL]
        );
    }
}
