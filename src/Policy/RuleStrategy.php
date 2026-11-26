<?php

declare(strict_types=1);

namespace RuleWire\Policy;

enum RuleStrategy: string
{
    /** All registered rules must evaluate truthy (logical AND). */
    case AllMatch = 'all';

    /** At least one rule must evaluate truthy (logical OR). */
    case AnyMatch = 'any';

    /** Stops at the highest-priority rule that evaluates truthy (priority router / tier selection). */
    case FirstMatch = 'first';

    /** Evaluates every rule and gathers all matching and rejected rules with metadata. */
    case CollectAll = 'collect';
}
