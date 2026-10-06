<?php

namespace YesWiki\Lms\Handler;

use YesWiki\Content\Service\EntryManager;
use YesWiki\Core\YesWikiHandler;
use YesWiki\Kernel\Performable\RegisteredHandler;
use YesWiki\Kernel\Service\PageContext;
use YesWiki\Lms\Service\CourseFields;
use YesWiki\Lms\Service\CourseManager;

/** `/ActivityTag/lmsraw`: an activity's content as plain text, the way `/raw` gives a page's. */
class LmsRawHandler extends YesWikiHandler implements RegisteredHandler
{
    public static function performableName(): string
    {
        return 'lmsraw';
    }

    public function run(): string
    {
        $this->denyAccessUnlessGranted('read');
        $entry = $this->getService(EntryManager::class)->getOne($this->getService(PageContext::class)->getTag());
        if ($entry === null || !$this->getService(CourseManager::class)->isActivityEntry($entry)) {
            return '';
        }
        $property = $this->getService(CourseFields::class)->descriptionProperty((string)$entry['form_id']);
        header('Content-type: text/plain; charset=' . YW_CHARSET);

        return is_scalar($entry[$property ?? ''] ?? null) ? (string)$entry[$property] : '';
    }
}
