<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use RuntimeException;

/**
 * One record cannot be stored, however often it is tried. The message is stored as the reason, so it names a
 * rule or a field and never a value.
 */
final class UnreadableRecordException extends RuntimeException {}
