<?php

declare(strict_types=1);

namespace PHPModelGenerator\Filter;

use function trim;

/**
 * Class Trim
 *
 * @package PHPModelGenerator\Filter
 */
class Trim
{
    public static function filter(?string $value): ?string
    {
        return $value !== null ? trim($value) : null;
    }
}
