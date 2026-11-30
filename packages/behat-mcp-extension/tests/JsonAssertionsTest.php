<?php

declare(strict_types=1);

use Ggiraud\BehatMcp\JsonAssertions;
use Imbo\BehatApiExtension\ArrayContainsComparator;
use Imbo\BehatApiExtension\ArrayContainsComparator\Matcher\ArrayLength;
use Imbo\BehatApiExtension\ArrayContainsComparator\Matcher\RegExp;
use PHPUnit\Framework\TestCase;

final class JsonAssertionsTest extends TestCase
{
    public function testContainsUsesTheImboMatchers(): void
    {
        JsonAssertions::contains(
            (object) ['title' => 'Choral score', 'tracks' => [1, 2]],
            (object) ['title' => '@regExp(/score$/)', 'tracks' => '@arrayLength(2)'],
            new ArrayContainsComparator()->addFunction('regExp', new RegExp())->addFunction('arrayLength', new ArrayLength()),
        );
        self::expectNotToPerformAssertions();
    }

    public function testEqualityDistinguishesAnEmptyObjectFromAnEmptyArray(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Expected JSON {}, got [].');

        JsonAssertions::equal([], new stdClass());
    }
}
