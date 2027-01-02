<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What became of an attempt to hand something over.
 */
enum DeliveryOutcome
{
    case Sent;

    /** Known to have delivered nothing, so that trying again makes no copy. */
    case Refused;

    /** It may have arrived all the same. */
    case Uncertain;
}
