<?php

namespace YesWiki\Test\Lms;

use YesWiki\Content\Service\FormManager;
use YesWiki\Content\Service\ListManager;
use YesWiki\Content\Service\PageManager;
use YesWiki\Lms\Field\ActivityNavigationField;
use YesWiki\Lms\Service\CourseFields;
use YesWiki\Lms\Service\LmsConfig;

require_once __DIR__ . '/LmsTestCase.php';

/** The rewritten migration installs the list, the forms and the pages, and a second run changes nothing. */
class LmsMigrationTest extends LmsTestCase
{
    public function testTheMigrationInstallsEverythingOnceAndOnlyOnce(): void
    {
        $this->installLms();
        $services = $this->getWiki()->services;
        $config = $services->get(LmsConfig::class);
        $installed = $this->installedState();

        $this->assertCount(4, $installed['forms']);
        $this->assertSame(['ListeOuiNonLms'], $installed['lists']);
        $this->assertCount(3, $installed['pages']);

        $list = $services->get(ListManager::class)->getOne('ListeOuiNonLms');
        $this->assertSame(['oui', 'non'], array_column($list['nodes'] ?? [], 'id'));

        $activityForm = $services->get(FormManager::class)->getOne($config->activityFormId());
        $this->assertNotNull($activityForm);
        $this->assertSame('{{bf_titre}}', $activityForm['entry_title_template']);
        $this->assertSame('navigationactivite', end($activityForm['template'])['type']);

        $fields = $services->get(CourseFields::class);
        $this->assertSame('bf_activites', $fields->activitiesProperty());
        $this->assertSame('bf_modules', $fields->modulesProperty());
        $this->assertSame('bf_actif', $fields->moduleEnabledProperty());
        $this->assertSame('bf_navigation', $fields->propertyOfClass($config->activityFormId(), ActivityNavigationField::class));

        $menu = $services->get(PageManager::class)->getOne('PageMenuLms', null, false, true);
        $this->assertStringContainsString('{{coursemenu}}', (string)($menu['body']['content'] ?? ''));

        $migration = $this->runMigration();
        $this->assertSame([], $migration->notes(), 'a second run creates nothing');
        $this->assertSame($installed, $this->installedState());
    }
}
