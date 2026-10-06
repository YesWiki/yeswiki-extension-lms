<?php

use YesWiki\Content\Service\FormManager;
use YesWiki\Content\Service\ListManager;
use YesWiki\Content\Service\PageManager;
use YesWiki\Core\YesWikiMigration;
use YesWiki\Lms\Service\LmsConfig;

/** The LMS value list, its four forms and its three pages, each created only when missing. */
class LmsInitialDatabaseAndPagesSetup extends YesWikiMigration
{
    public function run(): void
    {
        $setup = __DIR__ . '/../setup/';
        $config = $this->getService(LmsConfig::class);
        $listManager = $this->getService(ListManager::class);
        $formManager = $this->getService(FormManager::class);
        $pageManager = $this->getService(PageManager::class);

        foreach (glob($setup . 'lists/*.json') ?: [] as $file) {
            $id = basename($file, '.json');
            $list = json_decode((string)file_get_contents($file), true);
            if (!is_array($list) || $listManager->isList($id) || $pageManager->getOne($id, null, true, true) !== null) {
                continue;
            }
            $listManager->create((string)$list['title'], $list['nodes'] ?? [], $id);
            $this->say("List $id created");
        }

        $ids = [
            '{{formActivityId}}' => $config->activityFormId(),
            '{{formModuleId}}' => $config->moduleFormId(),
            '{{formCourseId}}' => $config->courseFormId(),
            '{{formSheetId}}' => $config->attendanceSheetFormId(),
        ];
        foreach (['activity', 'module', 'course', 'attendance_sheet'] as $name) {
            $form = json_decode(strtr((string)file_get_contents($setup . "forms/$name.json"), $ids), true);
            if (!is_array($form) || $formManager->getOne((string)$form['id']) !== null) {
                continue;
            }
            $formManager->create($form);
            $this->say("Form {$form['id']} ({$form['label']}) created");
        }

        foreach (glob($setup . 'pages/*.md') ?: [] as $file) {
            $tag = basename($file, '.md');
            if ($pageManager->getOne($tag, null, true, true) !== null) {
                continue;
            }
            $pageManager->save($tag, ['content' => (string)file_get_contents($file)], '', true);
            $this->say("Page $tag created");
        }
    }
}
