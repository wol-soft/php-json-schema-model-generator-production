<?php

declare(strict_types=1);

namespace PHPModelGenerator\Exception\Arrays;

use PHPModelGenerator\Exception\MessageFormatter;
use PHPModelGenerator\Exception\ValidationException;

class InvalidTupleException extends ValidationException
{
    /**
     * @param $providedValue
     * @param ValidationException[][] $invalidTuples Indexed by the 0-based index of the tuple element in the
     *                                               array, like the items of InvalidItemException
     */
    public function __construct(
        $providedValue,
        string $propertyName,
        string $jsonPointer,
        protected array $invalidTuples
    ) {
        foreach ($this->invalidTuples as $tupleIndex => $exceptions) {
            foreach ($exceptions as $exception) {
                $exception->setInstancePointerParent($this, $tupleIndex);
            }
        }

        parent::__construct($this->getErrorMessage($propertyName), $propertyName, $providedValue, $jsonPointer);
    }

    /**
     * @return ValidationException[][] Indexed by the 0-based index of the tuple element in the array
     */
    public function getInvalidTuples(): array
    {
        return $this->invalidTuples;
    }

    protected function getErrorMessage(string $propertyName): string
    {
        $output = "Invalid tuple item in array '$propertyName':";
        foreach ($this->invalidTuples as $tupleIndex => $exceptions) {
            $output .= "\n  - invalid tuple #$tupleIndex\n    * " . MessageFormatter::bulletList($exceptions);
        }

        return $output;
    }
}
