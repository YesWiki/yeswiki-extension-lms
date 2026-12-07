<?php

use YesWiki\Core\Service\PageManager;
use YesWiki\Core\YesWikiMigration;

/**
 * Creates the LMS menu and dashboard pages that do not exist yet.
 */
class LmsDefaultPages extends YesWikiMigration
{
    private const PAGES = [
        'PageMenuLms' => '""<div style="margin-bottom: 5px; margin-left: 3px; font-size: 0.85em;">""'
            . '{{button link="config/root_page" nobtn="1" icon="fas fa-door-open"}}'
            . '""<span style="float: right;">""'
            . '{{button link="UserEntries" nobtn="1" text="Accès à mes fiches" icon="far fa-clone"}}'
            . '""</span></div>""{{coursemenu}}',
        'ProgressDashboard' => '{{progressdashboard}}',
        'LearnerDashboard' => '{{learnerdashboard}}',
    ];

    public function run(): void
    {
        $pageManager = $this->getService(PageManager::class);
        foreach (self::PAGES as $tag => $body) {
            if (!$pageManager->getOne($tag)) {
                $pageManager->save($tag, $body, '', true);
            }
        }
    }
}
