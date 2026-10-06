<?php

namespace YesWiki\Test\Lms;

use YesWiki\Kernel\Service\TripleStore;
use YesWiki\Lms\Service\CourseManager;
use YesWiki\Lms\Service\ExtraActivityManager;
use YesWiki\Lms\Service\LearnerManager;

require_once __DIR__ . '/LmsTestCase.php';

/** An extra activity is one triple per registered learner, read back as one log, and removed learner by learner. */
class ExtraActivityTest extends LmsTestCase
{
    private const LEARNERS = ['LmsTestExtraOne', 'LmsTestExtraTwo'];

    protected function tearDown(): void
    {
        foreach (self::LEARNERS as $name) {
            $this->getWiki()->services->get(TripleStore::class)->delete($name, ExtraActivityManager::EXTRA_ACTIVITY_PROPERTY, null, '', '');
        }
        parent::tearDown();
    }

    public function testAnExtraActivityIsSavedReadAndRemoved(): void
    {
        $this->installLms();
        $tags = $this->buildCourse(1);
        $services = $this->getWiki()->services;
        $manager = $services->get(ExtraActivityManager::class);
        $course = $services->get(CourseManager::class)->getCourse($tags['course']);
        $this->assertNotNull($course);

        $tag = $manager->saveExtraActivity([
            'title' => 'Atelier de test',
            'start' => '2026-10-01 10:00',
            'end' => '2026-10-01 12:30',
            'course' => $tags['course'],
            'registeredLearnerNames' => self::LEARNERS,
        ]);
        $this->assertSame('atelier-de-test', $tag);

        $log = $manager->getExtraActivityLog($tag);
        $this->assertNotNull($log);
        $this->assertSame(150, $log->getDuration());
        $this->assertSame(self::LEARNERS, $log->getRegisteredLearnerNames());
        $this->assertSame([$tag], array_keys(iterator_to_array($manager->getExtraActivityLogs($course))));
        $learner = $services->get(LearnerManager::class)->getLearner(self::LEARNERS[0]);
        $this->assertNotNull($learner);
        $this->assertCount(1, $manager->getExtraActivityLogs($course, null, $learner));

        $manager->deleteExtraActivity($tag, self::LEARNERS[0]);
        $this->assertSame([self::LEARNERS[1]], $manager->getExtraActivityLog($tag)?->getRegisteredLearnerNames());
        $manager->deleteExtraActivity($tag);
        $this->assertNull($manager->getExtraActivityLog($tag));
    }
}
