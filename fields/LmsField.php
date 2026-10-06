<?php

namespace YesWiki\Lms\Field;

use Psr\Container\ContainerInterface;
use YesWiki\Content\Field\BazarField;
use YesWiki\Content\Field\ContributesNoSearchableText;
use YesWiki\Lms\Service\CourseContext;
use YesWiki\Lms\Service\LearnerManager;

/** A field that stores nothing and draws course navigation around the entry it is shown in. */
abstract class LmsField extends BazarField
{
    use ContributesNoSearchableText;

    protected CourseContext $courseContext;
    protected LearnerManager $learnerManager;
    protected bool $moduleModal = false;

    public function __construct(array $values, ContainerInterface $services)
    {
        parent::__construct($values, $services);

        $this->label = null;
        $this->courseContext = $services->get(CourseContext::class);
        $this->learnerManager = $services->get(LearnerManager::class);
    }

    /** @param array<string, mixed>|null $entry */
    protected function getCurrentTag($entry): ?string
    {
        $tag = $entry['tag'] ?? null;

        return is_string($tag) && $tag !== '' ? $tag : null;
    }

    protected function renderInput($entry)
    {
        return '';
    }

    public function formatValuesBeforeSave($entry)
    {
        return [];
    }

    protected function getValue($entry)
    {
        return null;
    }

    public function getModuleModal(): bool
    {
        return $this->moduleModal;
    }

    /** @return array<string, mixed> */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return array_merge(parent::jsonSerialize(), ['moduleModal' => $this->moduleModal]);
    }
}
