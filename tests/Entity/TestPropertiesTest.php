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
use BrowscapHelper\Source\Entity\TestProperties;
use BrowserDetector\Version\NullVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UaResult\Browser\Browser;
use UaResult\Company\Company;
use UaResult\Device\Architecture;
use UaResult\Device\Device;
use UaResult\Device\Display;
use UaResult\Engine\Engine;
use UaResult\Os\Os;
use UaResult\Result\Result;

#[CoversClass(className: TestProperties::class)]
final class TestPropertiesTest extends TestCase
{
    /** @throws ExpectationFailedException */
    public function testGetters(): void
    {
        $result   = self::createResult();
        $testData = self::createTestData();
        $object   = new TestProperties(
            result: $result,
            testData: $testData,
            file: 'file.json',
            raw: ['raw'],
            sourceName: 'a',
        );

        self::assertSame($result, $object->getResult());
        self::assertSame($testData, $object->getTestData());
        self::assertSame('file.json', $object->getFile());
        self::assertSame(['raw'], $object->getRaw());
        self::assertSame('a', $object->getSourceName());
    }

    /** @throws ExpectationFailedException */
    public function testWithers(): void
    {
        $testData = self::createTestData();
        $object   = new TestProperties(
            result: self::createResult(),
            testData: $testData,
            file: null,
            raw: null,
            sourceName: 'a',
        );

        $newTestData = self::createTestData();

        self::assertSame('b', $object->withSourceName('b')->getSourceName());
        self::assertSame($newTestData, $object->withTestData($newTestData)->getTestData());
        self::assertSame('a', $object->getSourceName());
        self::assertSame($testData, $object->getTestData());
    }

    /** @throws void */
    private static function createTestData(): TestData
    {
        return new TestData(headers: [], sources: []);
    }

    /** @throws void */
    private static function createResult(): Result
    {
        $company = new Company(type: 'unknown', name: null, brandname: null);
        $version = new NullVersion();

        return new Result(
            headers: [],
            device: new Device(
                architecture: Architecture::unknown,
                deviceName: null,
                marketingName: null,
                manufacturer: $company,
                brand: $company,
                type: DeviceType::Unknown,
                display: new Display(),
                dualOrientation: null,
                simCount: null,
                bits: Bits::unknown,
            ),
            os: new Os(name: null, marketingName: null, manufacturer: $company, version: $version),
            browser: new Browser(
                name: null,
                manufacturer: $company,
                version: $version,
                type: ClientType::Unknown,
            ),
            engine: new Engine(name: null, manufacturer: $company, version: $version),
        );
    }
}
