<?php

declare(strict_types=1);

namespace PHPModelGenerator\Exception;

/**
 * Class ErrorRegistryException
 *
 * @package PHPModelGeneratorException
 */
class ErrorRegistryException extends JSONModelValidationException implements ErrorRegistryExceptionInterface
{
    protected $errors = [];

    /**
     * @inheritdoc
     */
    public function addError(ValidationException $exception): ErrorRegistryExceptionInterface
    {
        $this->errors[] = $exception;

        // appended: joining the messages of all errors again for each error grows quadratically with their number
        $this->message = count($this->errors) > 1
            ? "$this->message\n{$exception->getMessage()}"
            : $exception->getMessage();

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
