<?php

declare(strict_types=1);

namespace PHPModelGenerator\Tests\Exception;

use Closure;
use PHPModelGenerator\Exception\Arrays\InvalidAdditionalTupleItemsException;
use PHPModelGenerator\Exception\Arrays\InvalidItemException;
use PHPModelGenerator\Exception\Arrays\InvalidTupleException;
use PHPModelGenerator\Exception\Arrays\InvalidUnevaluatedItemsException;
use PHPModelGenerator\Exception\ComposedValue\OneOfException;
use PHPModelGenerator\Exception\Dependency\InvalidSchemaDependencyException;
use PHPModelGenerator\Exception\ErrorRegistryException;
use PHPModelGenerator\Exception\Generic\InvalidTypeException;
use PHPModelGenerator\Exception\Number\MinimumException;
use PHPModelGenerator\Exception\Object\InvalidAdditionalPropertiesException;
use PHPModelGenerator\Exception\Object\InvalidPatternPropertiesException;
use PHPModelGenerator\Exception\Object\InvalidUnevaluatedPropertiesException;
use PHPModelGenerator\Exception\Object\MinPropertiesException;
use PHPModelGenerator\Exception\Object\NestedObjectException;
use PHPModelGenerator\Exception\Object\RequiredValueException;
use PHPModelGenerator\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The errors of an object which is an element of a collection (an array or tuple item, an additional, pattern or
 * unevaluated property value) reach the collection's exception without a NestedObjectException in between. Marked
 * with withinNestedObject(), the position the collection assigns locates the element object and is inserted in front
 * of the error's own segment instead of replacing it.
 */
class NestedObjectInCollectionTest extends TestCase
{
    /**
     * @return array<string, array{Closure(ValidationException): ValidationException, string}>
     */
    public static function collectionProvider(): array
    {
        return [
            'array item' => [
                static fn(ValidationException $error): ValidationException => new InvalidItemException(
                    [[], ['age' => -1]],
                    'members',
                    '/properties/members/items',
                    [1 => [$error]],
                ),
                '/members/1',
            ],
            'tuple item' => [
                static fn(ValidationException $error): ValidationException => new InvalidTupleException(
                    ['x', ['age' => -1]],
                    'pair',
                    '/properties/pair/items',
                    [2 => [$error]],
                ),
                '/pair/1',
            ],
            'additional tuple item' => [
                static fn(ValidationException $error): ValidationException => new InvalidAdditionalTupleItemsException(
                    ['x', ['age' => -1]],
                    'pair',
                    '/properties/pair/additionalItems',
                    [1 => [$error]],
                ),
                '/pair/1',
            ],
            'unevaluated item' => [
                static fn(ValidationException $error): ValidationException => new InvalidUnevaluatedItemsException(
                    ['x', ['age' => -1]],
                    'list',
                    '/properties/list/unevaluatedItems',
                    [1 => [$error]],
                ),
                '/list/1',
            ],
            'additional property' => [
                static fn(ValidationException $error): ValidationException => new InvalidAdditionalPropertiesException(
                    ['bob' => ['age' => -1]],
                    'Model',
                    '/additionalProperties',
                    ['bob' => [$error]],
                ),
                '/bob',
            ],
            'pattern property' => [
                static fn(ValidationException $error): ValidationException => new InvalidPatternPropertiesException(
                    ['bob' => ['age' => -1]],
                    'Model',
                    '/patternProperties',
                    '^b',
                    ['bob' => [$error]],
                ),
                '/bob',
            ],
            'unevaluated property' => [
                static fn(ValidationException $error): ValidationException => new InvalidUnevaluatedPropertiesException(
                    ['bob' => ['age' => -1]],
                    'Model',
                    '/unevaluatedProperties',
                    ['bob' => [$error]],
                ),
                '/bob',
            ],
        ];
    }

    /**
     * @param Closure(ValidationException): ValidationException $createCollection
     */
    #[DataProvider('collectionProvider')]
    public function testPositionIsInsertedInFrontOfAPropertyOfTheElementObject(
        Closure $createCollection,
        string $position,
    ): void {
        $error = (new MinimumException(-1, 'age', '/properties/age/minimum', 0))->withinNestedObject();

        $createCollection($error);

        $this->assertSame("$position/age", $error->getInstancePointer()->pointer);
    }

    /**
     * @param Closure(ValidationException): ValidationException $createCollection
     */
    #[DataProvider('collectionProvider')]
    public function testErrorsBelowANestedObjectOfTheElementObjectFollowThePosition(
        Closure $createCollection,
        string $position,
    ): void {
        $cityError = new InvalidTypeException(1, 'city', '/properties/city/type', 'string');
        $addressError = (new NestedObjectException(['city' => 1], 'address', '/properties/address', $cityError))
            ->withinNestedObject();

        $createCollection($addressError);

        $this->assertSame("$position/address", $addressError->getInstancePointer()->pointer);
        $this->assertSame("$position/address/city", $cityError->getInstancePointer()->pointer);
    }

    /**
     * An error of a validator of the element object's class itself carries the class name as a placeholder: it is
     * located at the element.
     *
     * @param Closure(ValidationException): ValidationException $createCollection
     */
    #[DataProvider('collectionProvider')]
    public function testObjectLevelErrorOfTheElementObjectIsLocatedAtThePosition(
        Closure $createCollection,
        string $position,
    ): void {
        $error = (new MinPropertiesException([], 'Model_Element', '/minProperties', 1, 0))
            ->withPlaceholderPropertyName()
            ->withinNestedObject();

        $createCollection($error);

        $this->assertSame($position, $error->getInstancePointer()->pointer);
    }

    /**
     * A schema dependency error is located at the property which triggers the dependency while the errors below it
     * concern the element object as a whole.
     *
     * @param Closure(ValidationException): ValidationException $createCollection
     */
    #[DataProvider('collectionProvider')]
    public function testSchemaDependencyErrorOfTheElementObjectFollowsThePosition(
        Closure $createCollection,
        string $position,
    ): void {
        $requiredError = new RequiredValueException(null, 'billing', '/dependencies/card/required');
        $dependencyError = (new InvalidSchemaDependencyException(
            ['card' => 1],
            'card',
            '/dependencies/card',
            $requiredError,
        ))->withinNestedObject();

        $createCollection($dependencyError);

        $this->assertSame("$position/card", $dependencyError->getInstancePointer()->pointer);
        $this->assertSame("$position/billing", $requiredError->getInstancePointer()->pointer);
    }

    /**
     * The validators of the element itself (e.g. the type check of an array item) raise their errors with a
     * placeholder name which the position replaces.
     *
     * @param Closure(ValidationException): ValidationException $createCollection
     */
    #[DataProvider('collectionProvider')]
    public function testUnmarkedErrorOfTheElementIsReplacedByThePosition(
        Closure $createCollection,
        string $position,
    ): void {
        $error = new InvalidTypeException(5, 'element placeholder', '/items/type', 'object');

        $createCollection($error);

        $this->assertSame($position, $error->getInstancePointer()->pointer);
    }

    /**
     * An element object with an array of objects (members[1].children[0].age): the collection exception of the
     * inner array is raised inside the element object and is marked itself.
     */
    public function testCollectionInsideAnElementObjectComposesBothPositions(): void
    {
        $ageError = (new MinimumException(-1, 'age', '/properties/age/minimum', 0))->withinNestedObject();
        $childrenError = (new InvalidItemException(
            [['age' => -1]],
            'children',
            '/properties/children/items',
            [0 => [$ageError]],
        ))->withinNestedObject();

        new InvalidItemException(
            [[], ['children' => [['age' => -1]]]],
            'members',
            '/properties/members/items',
            [1 => [$childrenError]],
        );

        $this->assertSame('/members/1/children', $childrenError->getInstancePointer()->pointer);
        $this->assertSame('/members/1/children/0/age', $ageError->getInstancePointer()->pointer);
    }

    public function testElementObjectInsideAnArrayOfArraysComposesBothIndices(): void
    {
        $ageError = (new MinimumException(-1, 'age', '/properties/age/minimum', 0))->withinNestedObject();
        $innerItemError = new InvalidItemException(
            [[], ['age' => -1]],
            'grid',
            '/properties/grid/items/items',
            [1 => [$ageError]],
        );

        new InvalidItemException([[], [[], ['age' => -1]]], 'grid', '/properties/grid/items', [1 => [$innerItemError]]);

        $this->assertSame('/grid/1', $innerItemError->getInstancePointer()->pointer);
        $this->assertSame('/grid/1/1/age', $ageError->getInstancePointer()->pointer);
    }

    /**
     * Wrappers which link an error without assigning a position (a nested object property, a composition branch)
     * resolve a marked error like an unmarked one.
     */
    public function testMarkerHasNoEffectWithoutAnAssignedPosition(): void
    {
        $nestedObjectPropertyError = (new MinimumException(-1, 'age', '/properties/age/minimum', 0))
            ->withinNestedObject();
        new NestedObjectException(['age' => -1], 'person', '/properties/person', $nestedObjectPropertyError);

        $branchError = (new MinimumException(-1, 'age', '/oneOf/0/properties/age/minimum', 0))->withinNestedObject();
        $branch = new ErrorRegistryException();
        $branch->addError($branchError);
        new OneOfException(['age' => -1], 'member', '/properties/member/oneOf', 0, [$branch]);

        $this->assertSame('/person/age', $nestedObjectPropertyError->getInstancePointer()->pointer);
        $this->assertSame('/member/age', $branchError->getInstancePointer()->pointer);
    }

    public function testMarkerReturnsTheSameInstance(): void
    {
        $error = new MinimumException(-1, 'age', '/properties/age/minimum', 0);

        $this->assertSame($error, $error->withinNestedObject());
    }
}
