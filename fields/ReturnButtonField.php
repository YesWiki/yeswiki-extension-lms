<?php

namespace YesWiki\Lms\Field;

use YesWiki\Content\Attribute\Field;

/** A button back to the page the reader came from; hidden when the entry is shown in a modal. */
#[Field(['boutonretour', 'returnbutton'])]
class ReturnButtonField extends LmsField
{
    protected function renderStatic($entry)
    {
        return $this->getCurrentTag($entry) === null ? '' : $this->render('@lms/fields/returnbutton.twig');
    }
}
