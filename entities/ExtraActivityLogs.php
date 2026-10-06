<?php

namespace YesWiki\Lms\Entity;

/**
 * Extra activities keyed by tag.
 *
 * @implements \IteratorAggregate<string, ExtraActivityLog>
 */
class ExtraActivityLogs extends TimeLogs implements \Countable, \IteratorAggregate
{
    /** @var array<string, ExtraActivityLog> */
    protected array $values;

    /** @param array<string, ExtraActivityLog> $values */
    public function __construct(array $values = [])
    {
        parent::__construct($values);
    }

    public function has(string $tag): bool
    {
        return isset($this->values[$tag]);
    }

    public function get(string $tag): ?ExtraActivityLog
    {
        return $this->values[$tag] ?? null;
    }

    public function set(ExtraActivityLog $extraActivityLog): void
    {
        $this->values[$extraActivityLog->getTag()] = $extraActivityLog;
    }

    /** Add a log unless one with the same tag is there. */
    public function add(ExtraActivityLog $extraActivityLog): bool
    {
        if ($this->has($extraActivityLog->getTag())) {
            return false;
        }
        $this->values[$extraActivityLog->getTag()] = $extraActivityLog;

        return true;
    }

    /** @return \ArrayIterator<string, ExtraActivityLog> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->values);
    }

    public function count(): int
    {
        return count($this->values);
    }
}
