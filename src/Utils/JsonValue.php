<?php

declare(strict_types=1);

namespace PHPModelGenerator\Utils;

use PHPModelGenerator\Interfaces\JSONModelInterface;

use function abs;
use function array_is_list;
use function array_key_exists;
use function array_map;
use function count;
use function floor;
use function is_array;
use function is_float;
use function is_int;
use function is_nan;
use function is_object;
use function is_string;
use function ksort;
use function pack;
use function spl_object_id;
use function strlen;

/**
 * Comparison of values decoded from JSON, as done by the `enum` and `const` keywords. The generator uses the very same
 * comparison while it generates the code (removing duplicated allowed values, checking a default against an enum) and
 * the generated code calls it to validate the provided data, so both sides always follow the same rules.
 *
 * Structures are equal if they hold the same keys with equal values, independent of the order of the keys of an
 * object (the order of a list matters). A number inside of a structure equals a number of the other type with the same
 * value (1 and 1.0), 0, false, null, "" and "0" are all different from each other. A scalar which is not part of a
 * structure is compared with its type: the type of the property which holds the value is derived from the allowed
 * values, an integer must not be accepted for a float and vice versa.
 *
 * A loose comparison (==) was rejected: it equals 0, false, null, "" and "0". Sorting the keys of both values and
 * comparing the results strictly was rejected as well: numbers of different types inside of a structure (1 and 1.0)
 * must be equal, which a strict comparison of arrays rejects.
 */
final class JsonValue
{
    public static function equals(mixed $left, mixed $right): bool
    {
        return self::compare($left, $right, false);
    }

    public static function contains(array $values, mixed $needle): bool
    {
        foreach ($values as $value) {
            if (self::equals($value, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes the values which equal a value which is already part of the list. Unlike array_unique() the values are
     * not compared as strings, which would merge 1, "1" and true and can't handle arrays.
     *
     * @return mixed[] A list of the remaining values
     */
    public static function unique(array $values): array
    {
        $uniqueValues = [];

        foreach ($values as $value) {
            if (!self::contains($uniqueValues, $value)) {
                $uniqueValues[] = $value;
            }
        }

        return $uniqueValues;
    }

    /**
     * Whether two values of the list are the same item of an array, as decided by the `uniqueItems` keyword: the values
     * are compared like the elements of a structure (see equals()), 1 and 1.0 are the same item.
     *
     * Each value is identified by a key, so the list is iterated once. Comparing every value with all previous values
     * was rejected: the number of comparisons grows quadratically, a provided array of some thousand items blocked the
     * process for seconds.
     *
     * A list with a value which has no exact key is grouped by a key which equal values share, but different values may
     * share as well: only the values of a group are compared with each other. Comparing all values of such a list with
     * each other was rejected, a single huge number in the provided array made the check quadratic again.
     */
    public static function hasDuplicates(array $values): bool
    {
        $seenKeys = [];

        foreach ($values as $value) {
            $key = self::getItemKey($value);

            if ($key === null) {
                return self::hasEqualPair(self::normalize($values));
            }

            if (isset($seenKeys[$key])) {
                return true;
            }

            $seenKeys[$key] = true;
        }

        return false;
    }

    /**
     * The data of a value of a model: a model (the value of an object property, also inside of an array) is replaced
     * by the data it was set up with. A comparison with the model itself, or with an array cast of it, would never
     * match the data of the schema.
     */
    public static function normalize(mixed $value): mixed
    {
        if ($value instanceof JSONModelInterface) {
            $value = $value->meta()->rawInput();
        }

        return is_array($value) ? array_map(self::normalize(...), $value) : $value;
    }

    private static function compare(mixed $left, mixed $right, bool $nested): bool
    {
        if (is_array($left) && is_array($right)) {
            if (count($left) !== count($right)) {
                return false;
            }

            foreach ($left as $key => $item) {
                if (!array_key_exists($key, $right) || !self::compare($item, $right[$key], true)) {
                    return false;
                }
            }

            return true;
        }

        if ($nested && (is_int($left) || is_float($left)) && (is_int($right) || is_float($right))) {
            return $left == $right;
        }

        return $left === $right;
    }

    private static function hasEqualPair(array $values): bool
    {
        $groups = [];

        foreach ($values as $value) {
            $groupKey = self::getItemKey($value, false);

            // wrapped to compare the value as an element of a structure
            if (self::contains($groups[$groupKey] ?? [], [$value])) {
                return true;
            }

            $groups[$groupKey][] = [$value];
        }

        return false;
    }

    /**
     * A key which two values share exactly if they are equal as elements of a structure, null if there is no such key.
     *
     * An integral float shares the key of the integer. From 2^53 on a float can't represent every integer, a float
     * equals several integers which differ from each other: no key can express that. NAN has no key either, it doesn't
     * equal itself.
     *
     * The strings are prefixed with their length, so a string inside of a structure can't imitate the end of the string
     * and the start of the next element. The digits of a fractional float were rejected as its key, the number of
     * digits depends on the configuration of PHP.
     *
     * @param bool $exact If set to false each value has a key, which different values may share: a huge integer shares
     *                    the key of the float it is compared as
     */
    private static function getItemKey(mixed $value, bool $exact = true): ?string
    {
        if (is_string($value)) {
            return 's' . strlen($value) . ':' . $value;
        }

        if (!$exact && is_int($value) && abs($value) >= 2 ** 53) {
            $value = (float) $value;
        }

        if (is_int($value)) {
            return "i$value;";
        }

        if (is_float($value)) {
            if (is_nan($value) || abs($value) >= 2 ** 53) {
                return $exact ? null : 'h' . pack('E', $value);
            }

            return floor($value) === $value ? 'i' . (int) $value . ';' : 'f' . pack('E', $value);
        }

        if ($value instanceof JSONModelInterface) {
            $value = $value->meta()->rawInput();
        }

        if (is_array($value)) {
            // The order of the keys of an object doesn't matter. The keys 0..n become a list, whose keys are not sorted
            // as strings: "10" is sorted before "2". Sorting mixed keys by their type isn't a total order.
            if (!array_is_list($value)) {
                ksort($value);

                if (!array_is_list($value)) {
                    ksort($value, SORT_STRING);
                }
            }

            $structureKey = 'a' . count($value) . ':';

            foreach ($value as $key => $item) {
                $itemKey = self::getItemKey($item, $exact);

                if ($itemKey === null) {
                    return null;
                }

                $structureKey .= strlen((string) $key) . ':' . $key . $itemKey;
            }

            return $structureKey;
        }

        return match ($value) {
            null => 'n',
            true => 't',
            false => 'b',
            // the result of a filter only equals itself
            default => is_object($value) ? 'o' . spl_object_id($value) . ';' : 'u',
        };
    }
}
