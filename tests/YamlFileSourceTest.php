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

namespace BrowscapHelperTest\Source;

use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use BrowscapHelper\Source\YamlFileSource;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;

#[CoversClass(className: YamlFileSource::class)]
final class YamlFileSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $file     = $this->writeFile(
            'a.yaml',
            '[{"headers": {"user-agent": "test-agent"}, "date-first": "2020-01-01", "date-last": "2021-01-01", "sources": {"other": {"date-first": null, "date-last": null}}}]',
        );
        $property = $this->readSingleProperty();

        self::assertSame(['user-agent' => 'test-agent'], $property->getResult()->getHeaders());
        self::assertSame('2020-01-01', $property->getTestData()->getDateFirst()?->format('Y-m-d'));
        self::assertSame('2021-01-01', $property->getTestData()->getDateLast()?->format('Y-m-d'));
        self::assertSame($file, $property->getFile());
        self::assertSame(
            [
                'other' => ['date-first' => null, 'date-last' => null],
                'yaml-files' => ['date-first' => '2020-01-01', 'date-last' => '2021-01-01'],
            ],
            $property->getTestData()->getSources(),
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testRowIsUsedAsHeadersIfThereIsNoHeadersKey(): void
    {
        $this->writeFile('a.yaml', '[{"user-agent": "test-agent"}]');

        $property = $this->readSingleProperty();

        self::assertSame(['user-agent' => 'test-agent'], $property->getResult()->getHeaders());
        self::assertSame(
            ['yaml-files' => ['date-first' => null, 'date-last' => null]],
            $property->getTestData()->getSources(),
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('empty.yaml', '');
        $this->writeFile('scalar.yaml', '1');
        $this->writeFile('rows.yaml', '[1]');

        self::assertSame([], $this->readProperties());
    }

    /** @throws SourceException */
    public function testInvalidContent(): void
    {
        $this->writeFile('a.yaml', 'a: [');

        $this->expectException(SourceException::class);

        $this->readProperties();
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new YamlFileSource($this->getPath());
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'yaml-files';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'data';
    }
}
