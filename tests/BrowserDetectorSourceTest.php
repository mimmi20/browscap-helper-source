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

use BrowscapHelper\Source\BrowserDetectorSource;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use JsonException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use UnexpectedValueException;

use function json_encode;

use const JSON_THROW_ON_ERROR;

#[CoversClass(className: BrowserDetectorSource::class)]
final class BrowserDetectorSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws JsonException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $test = [
            'headers' => ['user-agent' => 'test-agent', 'Sec-CH-UA' => 'x'],
            'device' => [
                'architecture' => 'arm',
                'deviceName' => 'SM-1',
                'marketingName' => 'Galaxy',
                'manufacturer' => 'samsung',
                'brand' => 'samsung-brand',
                'display' => ['width' => 1080, 'height' => 1920, 'touch' => true, 'size' => 5.5],
                'type' => 'smartphone',
                'ismobile' => true,
                'istv' => false,
                'dualOrientation' => true,
                'simCount' => 2,
                'bits' => 64,
            ],
            'client' => [
                'name' => 'Chrome',
                'modus' => 'Desktop Mode',
                'version' => '142.0.7444.171',
                'manufacturer' => 'google',
                'type' => 'browser',
                'isbot' => false,
                'bits' => 32,
            ],
            'os' => [
                'name' => 'Android',
                'marketingName' => 'Android OS',
                'version' => '11.0.0',
                'manufacturer' => 'google',
                'bits' => 64,
            ],
            'engine' => ['name' => 'Blink', 'version' => '142.0.7444.171', 'manufacturer' => 'google'],
        ];

        $file     = $this->writeFile('a/test.json', json_encode([$test], JSON_THROW_ON_ERROR));
        $property = $this->readSingleProperty();

        $expected            = $test;
        $expected['headers'] = ['user-agent' => 'test-agent', 'sec-ch-ua' => 'x'];

        self::assertSame($expected, $property->getResult()->toArray());
        self::assertSame($test, $property->getRaw());
        self::assertSame($file, $property->getFile());
        self::assertNull($property->getTestData()->getDateFirst());
        self::assertNull($property->getTestData()->getDateLast());
        self::assertSame(
            ['mimmi20/browser-detector' => ['date-first' => null, 'date-last' => null]],
            $property->getTestData()->getSources(),
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('empty.json', '');
        $this->writeFile('scalar.json', '1');
        $this->writeFile('other.txt', 'no json');
        $this->writeFile(
            'rows.json',
            '[1, {"headers": 1}, {"headers": {}}, {"headers": {"user-agent": "this is a fake ua to trigger the fallback"}}]',
        );

        self::assertSame([], $this->readProperties());
    }

    /** @throws SourceException */
    public function testInvalidContent(): void
    {
        $this->writeFile('a.json', '{');

        $this->expectException(SourceException::class);

        $this->readProperties();
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new BrowserDetectorSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'mimmi20/browser-detector';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/mimmi20/browser-detector/data/tests';
    }
}
