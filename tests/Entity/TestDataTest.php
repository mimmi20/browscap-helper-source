<?php

/**
 * This file is part of the browscap-helper-source package.
 *
 * Copyright (c) 2016-2026, Thomas Mueller <mimmi20@live.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types = 1);

namespace BrowscapHelperTest\Source\Entity;

use BrowscapHelper\Source\Entity\TestData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;

#[CoversClass(className: TestData::class)]
final class TestDataTest extends TestCase
{
    /** @throws ExpectationFailedException */
    public function testGetters(): void
    {
        $sources = ['a' => ['date-first' => '2020-01-01', 'date-last' => null]];
        $object  = $this->createObject($sources);

        self::assertSame(['user-agent' => 'test-agent'], $object->getHeaders());
        self::assertSame($sources, $object->getSources());
    }

    /**
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $sources
     *
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideDates')]
    public function testDatesAreTakenFromAllSources(
        array $sources,
        string | null $expectedFirst,
        string | null $expectedLast,
    ): void {
        $object = $this->createObject($sources);

        self::assertSame($expectedFirst, $object->getDateFirst()?->format('Y-m-d H:i:s'));
        self::assertSame($expectedLast, $object->getDateLast()?->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}>, string|null, string|null}>
     *
     * @throws void
     */
    public static function provideDates(): iterable
    {
        $early = ['date-first' => '2020-01-01', 'date-last' => '2020-02-01'];
        $late  = ['date-first' => '2021-01-01', 'date-last' => '2021-02-01'];
        $wide  = ['date-first' => '2019-01-01', 'date-last' => '2022-02-01'];
        $none  = ['date-first' => null, 'date-last' => null];

        yield 'no sources' => [[], null, null];

        yield 'only sources without dates' => [['a' => $none], null, null];

        yield 'one source' => [['a' => $early], '2020-01-01 00:00:00', '2020-02-01 00:00:00'];

        yield 'ascending' => [['a' => $early, 'b' => $late], '2020-01-01 00:00:00', '2021-02-01 00:00:00'];

        yield 'descending' => [['a' => $late, 'b' => $early], '2020-01-01 00:00:00', '2021-02-01 00:00:00'];

        yield 'both from the same source' => [
            ['a' => $early, 'b' => $wide, 'c' => $late],
            '2019-01-01 00:00:00',
            '2022-02-01 00:00:00',
        ];

        yield 'impossible dates are ignored' => [
            [
                'a' => ['date-first' => '0000-00-00', 'date-last' => '2020-02-31'],
                'b' => $early,
                'c' => ['date-first' => '2019-13-01', 'date-last' => '2021-2-1'],
            ],
            '2020-01-01 00:00:00',
            '2020-02-01 00:00:00',
        ];

        yield 'missing and invalid dates are ignored' => [
            ['a' => $none, 'b' => $early, 'c' => ['date-first' => 'x', 'date-last' => "\0"]],
            '2020-01-01 00:00:00',
            '2020-02-01 00:00:00',
        ];
    }

    /**
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $old
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $new
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $expected
     *
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideSources')]
    public function testWithSources(array $old, array $new, array $expected): void
    {
        $object = $this->createObject($old);

        self::assertSame($expected, $object->withSources($new)->getSources());
        self::assertSame($old, $object->getSources(), 'the original object must not change');
    }

    /**
     * @return iterable<string, array{array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}>, array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}>, array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}>}>
     *
     * @throws void
     */
    public static function provideSources(): iterable
    {
        $base  = ['date-first' => '2020-02-01', 'date-last' => '2020-03-01'];
        $wider = ['date-first' => '2020-01-01', 'date-last' => '2020-04-01'];

        yield 'no old sources' => [[], ['a' => $base], ['a' => $base]];

        yield 'additional source' => [['a' => $base], ['b' => $wider], ['a' => $base, 'b' => $wider]];

        yield 'wider range replaces' => [['a' => $base], ['a' => $wider], ['a' => $wider]];

        yield 'narrower range is ignored' => [['a' => $wider], ['a' => $base], ['a' => $wider]];

        yield 'invalid date is ignored' => [
            ['a' => $base],
            ['a' => ['date-first' => 'x', 'date-last' => "\0"]],
            ['a' => $base],
        ];

        yield 'missing date is filled' => [
            ['a' => ['date-first' => null, 'date-last' => null]],
            ['a' => $base],
            ['a' => $base],
        ];

        yield 'missing date is ignored' => [
            ['a' => $base],
            ['a' => ['date-first' => null, 'date-last' => null]],
            ['a' => $base],
        ];
    }

    /**
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $sources
     *
     * @throws void
     */
    private function createObject(array $sources): TestData
    {
        return new TestData(
            headers: ['user-agent' => 'test-agent'],
            sources: $sources,
        );
    }
}
