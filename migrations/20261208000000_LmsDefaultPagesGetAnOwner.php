<?php

use YesWiki\Core\Controller\UserController;
use YesWiki\Core\Service\AclService;
use YesWiki\Core\Service\PageManager;
use YesWiki\Core\YesWikiMigration;

/**
 * Gives the ownerless LMS menu and dashboard pages to an admin, and makes an ownerless menu writable by admins only.
 */
class LmsDefaultPagesGetAnOwner extends YesWikiMigration
{
    private const PAGES = ['PageMenuLms', 'ProgressDashboard', 'LearnerDashboard'];

    public function run(): void
    {
        $pageManager = $this->getService(PageManager::class);
        try {
            $admin = $this->getService(UserController::class)->getFirstAdmin();
        } catch (Exception $e) {
            return;
        }
        foreach (self::PAGES as $tag) {
            if (!$pageManager->getOne($tag) || !empty($pageManager->getOwner($tag))) {
                continue;
            }
            $pageManager->setOwner($tag, $admin);
            if ($tag === 'PageMenuLms') {
                $this->getService(AclService::class)->save($tag, 'write', '@admins');
            }
        }
    }
}
