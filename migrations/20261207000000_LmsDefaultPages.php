<?php

use YesWiki\Core\Controller\UserController;
use YesWiki\Core\Service\AclService;
use YesWiki\Core\Service\PageManager;
use YesWiki\Core\YesWikiMigration;

/**
 * Creates the LMS menu and dashboard pages that do not exist yet, owned by an admin, with the menu writable by admins only.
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
                if (empty($pageManager->getOwner($tag)) && ($admin = $this->firstAdmin())) {
                    $pageManager->setOwner($tag, $admin);
                }
                if ($tag === 'PageMenuLms') {
                    $this->getService(AclService::class)->save($tag, 'write', '@admins');
                }
            }
        }
    }

    /** The first account of the admins group, or an empty string when there is none. */
    private function firstAdmin(): string
    {
        try {
            return $this->getService(UserController::class)->getFirstAdmin();
        } catch (Exception $e) {
            return '';
        }
    }
}
