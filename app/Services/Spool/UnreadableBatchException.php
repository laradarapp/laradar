<?php

declare(strict_types=1);

namespace App\Services\Spool;

use RuntimeException;

/**
 * The content of a batch cannot be read, however often it is tried. A file that the disk will not give us is a
 * plain RuntimeException instead, and must never set data aside. The message is stored as the reason, so it
 * names the rule and never the content.
 */
final class UnreadableBatchException extends RuntimeException {}
