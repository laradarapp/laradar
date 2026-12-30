<?php

declare(strict_types=1);

namespace App\Services\Spool;

use InvalidArgumentException;

/**
 * Finds the text of one value in a JSON object, for what json_decode() would change.
 */
final readonly class JsonObject
{
    /**
     * @param  string  $json  an object that json_decode() has accepted
     * @return string the value of a member as it is written, and of the last one if several have the name
     */
    public static function member(string $json, string $name): string
    {
        $length = strlen($json);
        $depth = 0;
        $text = null;
        // The last text at depth 1, which is the name when a colon follows.
        $string = '';
        $start = null;

        for ($i = strcspn($json, '"{}[],:'); $i < $length; $i += 1 + strcspn($json, '"{}[],:', $i + 1)) {
            switch ($json[$i]) {
                case '"':
                    $end = $i + 1;

                    while ($json[$end += strcspn($json, '"\\', $end)] === '\\') {
                        $end += 2;
                    }

                    if ($depth === 1) {
                        $string = substr($json, $i, $end - $i + 1);
                    }

                    $i = $end;
                    break;
                case ':':
                    if ($depth === 1 && json_decode($string) === $name) {
                        $start = $i + 1;
                    }

                    break;
                case '{':
                case '[':
                    $depth++;
                    break;
                default:
                    if ($depth === 1 && $start !== null) {
                        $text = trim(substr($json, $start, $i - $start));
                        $start = null;
                    }

                    if ($json[$i] !== ',') {
                        $depth--;
                    }
            }
        }

        return $text ?? throw new InvalidArgumentException("The object has no {$name}.");
    }
}
