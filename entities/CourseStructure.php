<?php

namespace YesWiki\Lms\Entity;

use YesWiki\Content\Service\EntryManager;
use YesWiki\Lms\Service\CourseFields;
use YesWiki\Lms\Service\DateManager;

/** What a course, a module and an activity share: an entry, read lazily, and the extra activities logged against it. */
abstract class CourseStructure
{
    /** @var array<string, mixed>|null */
    protected ?array $fields = null;
    protected bool $fieldsLoaded = false;
    protected ExtraActivityLogs $extraActivityLogs;

    /** @param array<string, mixed>|null $fields */
    public function __construct(
        protected readonly CourseFields $courseFields,
        protected readonly EntryManager $entryManager,
        protected readonly DateManager $dateManager,
        protected readonly string $tag,
        ?array $fields = null,
    ) {
        if ($fields !== null) {
            $this->fields = $fields;
            $this->fieldsLoaded = true;
        }
        $this->extraActivityLogs = new ExtraActivityLogs();
    }

    public function getTag(): string
    {
        return $this->tag;
    }

    /** @return array<string, mixed>|null */
    public function getFields(): ?array
    {
        if (!$this->fieldsLoaded) {
            $this->fields = $this->entryManager->getOne($this->tag);
            $this->fieldsLoaded = true;
        }

        return $this->fields;
    }

    public function getField(string $key): mixed
    {
        return $this->getFields()[$key] ?? null;
    }

    public function getTitle(): string
    {
        $title = $this->getField('title') ?? $this->getField('bf_titre');

        return is_scalar($title) && trim((string)$title) !== '' ? (string)$title : $this->tag;
    }

    public function getFormId(): string
    {
        $formId = $this->getField('form_id');

        return is_scalar($formId) ? (string)$formId : '';
    }

    public function getExtraActivityLogs(): ExtraActivityLogs
    {
        return $this->extraActivityLogs;
    }

    public function setExtraActivityLogs(ExtraActivityLogs $extraActivityLogs): void
    {
        $this->extraActivityLogs = $extraActivityLogs;
    }

    /**
     * The tags a linked-entries field holds, in order.
     *
     * @return list<string>
     */
    protected function linkedTags(string $property): array
    {
        $value = $this->getField($property);
        if (is_array($value)) {
            $tags = array_map(fn ($tag) => is_scalar($tag) ? trim((string)$tag) : '', $value);
        } elseif (is_scalar($value)) {
            $tags = array_map('trim', explode(',', (string)$value));
        } else {
            $tags = [];
        }

        return array_values(array_filter($tags, fn (string $tag) => $tag !== ''));
    }

    protected function stringField(?string $property): ?string
    {
        if ($property === null) {
            return null;
        }
        $value = $this->getField($property);

        return is_scalar($value) && trim((string)$value) !== '' ? (string)$value : null;
    }
}
