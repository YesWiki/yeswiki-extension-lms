<?php

namespace YesWiki\Test\Lms;

use YesWiki\Content\Service\EntryManager;
use YesWiki\Content\Service\FormManager;
use YesWiki\Content\Service\ListManager;
use YesWiki\Content\Service\PageManager;
use YesWiki\Identity\Service\AuthenticationService;
use YesWiki\Kernel\Service\ExtensionRegistry;
use YesWiki\Lms\Service\LmsConfig;
use YesWiki\Test\Core\YesWikiTestCase;

require_once 'tests/YesWikiTestCase.php';

/** What the LMS tests share: the extension switched on, its migration run, and whatever a test creates removed after it. */
abstract class LmsTestCase extends YesWikiTestCase
{
    /** @var list<string> */
    protected array $createdEntries = [];
    /** @var array{forms: list<string>, lists: list<string>, pages: list<string>} */
    protected array $installedByTest = ['forms' => [], 'lists' => [], 'pages' => []];

    protected function setUp(): void
    {
        parent::setUp();
        if (!isset($this->getWiki()->services->get(ExtensionRegistry::class)->all()['lms'])) {
            $this->markTestSkipped('lms is not switched on in this wiki');
        }
    }

    protected function tearDown(): void
    {
        $services = $this->getWiki()->services;
        $services->get(AuthenticationService::class)->connectFirstAdmin();
        foreach (array_reverse($this->createdEntries) as $tag) {
            $services->get(PageManager::class)->deleteOrphaned($tag);
        }
        foreach ($this->installedByTest['forms'] as $id) {
            $services->get(FormManager::class)->delete($id);
        }
        foreach ($this->installedByTest['lists'] as $id) {
            $services->get(ListManager::class)->delete($id);
        }
        foreach ($this->installedByTest['pages'] as $tag) {
            $services->get(PageManager::class)->deleteOrphaned($tag);
        }
        $services->get(AuthenticationService::class)->logout();
        parent::tearDown();
    }

    protected function runMigration(): \YesWiki\Core\YesWikiMigration
    {
        require_once dirname(__DIR__) . '/migrations/20250320084236_LmsInitialDatabaseAndPagesSetup.php';
        $wiki = $this->getWiki();
        $migration = new \LmsInitialDatabaseAndPagesSetup();
        $migration->setServices($wiki->services);
        $migration->setParams($wiki->services->get(\Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface::class));
        $migration->setDbService($wiki->services->get(\YesWiki\Kernel\Service\DbService::class));
        $migration->run();

        return $migration;
    }

    /** Run the migration, remembering what it added so tearDown takes it away again. */
    protected function installLms(): void
    {
        $before = $this->installedState();
        $this->runMigration();
        $after = $this->installedState();
        foreach (['forms', 'lists', 'pages'] as $kind) {
            $this->installedByTest[$kind] = array_values(array_diff($after[$kind], $before[$kind]));
        }
    }

    /** @return array{forms: list<string>, lists: list<string>, pages: list<string>} */
    protected function installedState(): array
    {
        $services = $this->getWiki()->services;
        $config = $services->get(LmsConfig::class);
        $forms = $services->get(FormManager::class);
        $forms->startNewRequest();
        $services->get(ListManager::class)->startNewRequest();

        return [
            'forms' => array_values(array_filter(
                [$config->activityFormId(), $config->moduleFormId(), $config->courseFormId(), $config->attendanceSheetFormId()],
                fn (string $id) => $forms->getOne($id) !== null
            )),
            'lists' => $services->get(ListManager::class)->isList('ListeOuiNonLms') ? ['ListeOuiNonLms'] : [],
            'pages' => array_values(array_filter(
                ['PageMenuLms', 'ProgressDashboard', 'LearnerDashboard'],
                fn (string $tag) => $services->get(PageManager::class)->getOne($tag, null, false, true) !== null
            )),
        ];
    }

    /**
     * A course of one module holding $activities activities, all created through EntryManager.
     *
     * @return array{course: string, module: string, activities: list<string>}
     */
    protected function buildCourse(int $activities = 2): array
    {
        $services = $this->getWiki()->services;
        $config = $services->get(LmsConfig::class);
        $entries = $services->get(EntryManager::class);
        $suffix = substr(md5(uniqid('', true)), 0, 6);

        $activityTags = [];
        for ($i = 1; $i <= $activities; $i++) {
            $activity = $entries->create($config->activityFormId(), [
                'bf_titre' => "LMS test activity $i $suffix",
                'bf_contenu' => "Content of activity $i",
                'bf_duree' => '15',
                'antispam' => 1,
            ]);
            $activityTags[] = $this->createdEntries[] = (string)$activity['tag'];
        }
        $module = $entries->create($config->moduleFormId(), [
            'bf_titre' => "LMS test module $suffix",
            'bf_description' => 'A module for the tests',
            'bf_actif' => 'oui',
            'bf_activites' => implode(',', $activityTags),
            'antispam' => 1,
        ]);
        $moduleTag = $this->createdEntries[] = (string)$module['tag'];
        $course = $entries->create($config->courseFormId(), [
            'bf_titre' => "LMS test course $suffix",
            'bf_description' => 'A course for the tests',
            'bf_modules' => $moduleTag,
            'bf_scenarisation_activites' => 'non',
            'bf_scenarisation_modules' => 'non',
            'antispam' => 1,
        ]);
        $courseTag = $this->createdEntries[] = (string)$course['tag'];

        return ['course' => $courseTag, 'module' => $moduleTag, 'activities' => $activityTags];
    }
}
