<?php

namespace YesWiki\Lms\Entity;

/** Where a module stands for the learners of a course. */
class ModuleStatus
{
    public const UNKNOWN = 0;
    public const CLOSED = 1;
    public const TO_BE_OPEN = 2;
    public const OPEN = 3;
    public const NOT_ACCESSIBLE = 4;
}
