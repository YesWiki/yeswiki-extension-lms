<?php

namespace YesWiki\Test\Lms;

use YesWiki\Identity\Service\AuthenticationService;
use YesWiki\Identity\Service\UserManager;
use YesWiki\Kernel\Service\TripleStore;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\LearnerManager;
use YesWiki\Render\Component\ComponentRegistry;
use YesWiki\Render\Service\ActionRunner;

require_once __DIR__ . '/LmsTestCase.php';

/** The dashboards and the course menu, rendered the way a page renders them, for a small course built here. */
class DashboardActionsTest extends LmsTestCase
{
    private const USER_NAME = 'LmsTestDashboardLearner';

    protected function tearDown(): void
    {
        $services = $this->getWiki()->services;
        $services->get(TripleStore::class)->delete(self::USER_NAME, LearnerManager::PROGRESS_PROPERTY, null, '', '');
        $services->get(AuthenticationService::class)->logout();
        $user = $services->get(UserManager::class)->getOneByName(self::USER_NAME);
        if ($user !== null) {
            $services->get(UserManager::class)->delete($user);
        }
        $_GET = [];
        parent::tearDown();
    }

    public function testTheProgressDashboardCountsWhoFinished(): void
    {
        $this->installLms();
        $tags = $this->buildCourse(2);
        $services = $this->getWiki()->services;
        $users = $services->get(UserManager::class);
        $user = $users->getOneByName(self::USER_NAME) ?? $users->create(self::USER_NAME, 'lms-test-dashboard@example.com', 'Passw0rd!123');
        $this->assertNotNull($user);
        $services->get(AuthenticationService::class)->login($user);
        $courses = $services->get(CourseManager::class);
        $course = $courses->getCourse($tags['course']);
        $module = $courses->getModule($tags['module']);
        $this->assertNotNull($course);
        $this->assertNotNull($module);
        foreach ($tags['activities'] as $activityTag) {
            $activity = $courses->getActivity($activityTag);
            $this->assertNotNull($activity);
            $services->get(LearnerManager::class)->saveActivityProgress($course, $module, $activity);
        }
        $services->get(AuthenticationService::class)->logout();

        $runner = $services->get(ActionRunner::class);
        $this->assertStringContainsString('yw-alert--danger', $runner->action('progressdashboard'), 'admins only');

        $services->get(AuthenticationService::class)->connectFirstAdmin();
        $this->setQuery(['course' => $tags['course']]);
        $html = $runner->action('progressdashboard');
        $this->assertStringContainsString('LMS test course', $html);
        $this->assertStringContainsString('LMS test module', $html);
        $this->assertMatchesRegularExpression('#lms-stat__icon--done.*?</svg>\s*1 / 1#s', $html, 'one learner, who finished the course');
        $this->assertStringContainsString(self::USER_NAME, $html);

        $this->setQuery(['course' => $tags['course'], 'module' => $tags['module']]);
        $moduleHtml = $runner->action('progressdashboard');
        $this->assertStringContainsString('LMS test activity 1', $moduleHtml);
        $this->assertStringContainsString('LMS test activity 2', $moduleHtml);

        $this->setQuery(['course' => $tags['course'], 'learner' => self::USER_NAME]);
        $learnerHtml = $runner->action('learnerdashboard');
        $this->assertStringContainsString('lms-learner-dashboard', $learnerHtml);
        $this->assertStringContainsString('100 %', $learnerHtml);

        $byId = $services->get(ComponentRegistry::class)->byId();
        foreach (['coursemenu', 'learnerdashboard', 'progressdashboard', 'quizresults'] as $id) {
            $this->assertArrayHasKey($id, $byId);
        }
    }

    public function testTheCourseMenuUnfoldsTheCurrentModule(): void
    {
        $this->installLms();
        $tags = $this->buildCourse(2);
        $services = $this->getWiki()->services;
        $services->get(AuthenticationService::class)->connectFirstAdmin();
        $services->get(\YesWiki\Kernel\Service\PageContext::class)->setRequestedTag($tags['activities'][1]);
        $this->setQuery(['course' => $tags['course'], 'module' => $tags['module']]);

        $html = $services->get(ActionRunner::class)->action('coursemenu');
        $this->assertStringContainsString('lms-course-menu', $html);
        $this->assertStringContainsString('LMS test activity 1', $html);
        $this->assertMatchesRegularExpression('#class="lms-active">\s*<a[^>]+aria-current="page">LMS test activity 2#', $html);
        $services->get(\YesWiki\Kernel\Service\PageContext::class)->setRequestedTag(null);
    }

    /** @param array<string, string> $query */
    private function setQuery(array $query): void
    {
        $_GET = $query;
        $request = $this->getWiki()->services->get(\YesWiki\Kernel\Service\CurrentRequest::class)->get();
        $request->query->replace($query);
    }
}
