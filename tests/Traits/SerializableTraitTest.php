<?php

declare(strict_types=1);

namespace PHPModelGenerator\Tests\Traits;

use PHPModelGenerator\Attributes\Internal;
use PHPModelGenerator\Attributes\SchemaName;
use PHPModelGenerator\Traits\SerializableTrait;
use PHPUnit\Framework\TestCase;

class SerializableTraitTest extends TestCase
{
    /**
     * PHP stores the numeric property name "1000" as the integer key 1000. Merging the additional properties with a
     * function which renumbers integer keys loses the names of the numeric properties.
     */
    public function testNumericPropertyNamesArePreservedWithAdditionalProperties(): void
    {
        $model = new class () {
            use SerializableTrait;

            #[SchemaName('1000')]
            protected ?string $numericProperty = 'declared';

            #[SchemaName('name')]
            protected ?string $name = 'Hannes';

            #[Internal]
            protected array $_additionalProperties = [
                '2000' => 'additional',
                '1000' => 'overwritten',
                'key' => 'value',
            ];
        };

        $this->assertSame(
            [2000 => 'additional', 1000 => 'declared', 'key' => 'value', 'name' => 'Hannes'],
            $model->toArray(),
        );
        $this->assertSame('{"2000":"additional","1000":"declared","key":"value","name":"Hannes"}', $model->toJSON());
    }
}
