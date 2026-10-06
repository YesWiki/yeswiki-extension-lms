<?php

namespace YesWiki\Lms\Entity;

/** A list of time-stamped records read from triples. */
class TimeLogs
{
    /** @param array<array-key, mixed> $values */
    public function __construct(protected array $values)
    {
    }

    /** @return array<array-key, mixed> */
    public function getValues(): array
    {
        return $this->values;
    }
}
