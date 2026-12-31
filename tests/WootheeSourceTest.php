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
use BrowscapHelper\Source\WootheeSource;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use UaBrowserType\Type;
use UaDeviceType\Type as DeviceType;
use UnexpectedValueException;

#[CoversClass(className: WootheeSource::class)]
final class WootheeSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $this->writeFile(
            'a.yaml',
            '- {target: test-agent, name: Chrome, version: "12.1", os: Android, os_version: "11.0", category: smartphone}',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame('12.1.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame('Android', $result->getOs()->getName());
        self::assertSame('11.0.0', $result->getOs()->getVersion()->getVersion());
        self::assertSame(DeviceType::Smartphone, $result->getDevice()->getType());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testCrawler(): void
    {
        $this->writeFile(
            'a.yaml',
            '- {target: test-agent, name: Googlebot, os: UNKNOWN, category: crawler}',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame(Type::Crawler, $result->getBrowser()->getType());
        self::assertSame(DeviceType::Unknown, $result->getDevice()->getType());
        self::assertNull($result->getOs()->getName());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('scalar.yaml', '1');
        $this->writeFile('rows.yaml', '[1, {a: b}, {target: " "}]');

        self::assertSame([], $this->readProperties());
    }

    /** @throws SourceException */
    public function testInvalidContent(): void
    {
        $this->writeFile('a.yaml', 'a: [');

        $this->expectException(SourceException::class);

        $this->readProperties();
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testPcWithNumericName(): void
    {
        $this->writeFile('a.yaml', '- {target: test-agent, name: 360, category: pc}');

        $result = $this->readSingleProperty()->getResult();

        self::assertSame('360', $result->getBrowser()->getName());
        self::assertSame(DeviceType::Desktop, $result->getDevice()->getType());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideMobilePhones')]
    public function testMobilePhone(string $row, string | null $deviceName): void
    {
        $this->writeFile('a.yaml', '- {target: test-agent, category: mobilephone, ' . $row . '}');

        $result = $this->readSingleProperty()->getResult();

        self::assertSame($deviceName, $result->getDevice()->getDeviceName());
        self::assertSame(DeviceType::MobilePhone, $result->getDevice()->getType());
        self::assertNull($result->getBrowser()->getVersion()->getVersion());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     *
     * @throws void
     */
    public static function provideMobilePhones(): iterable
    {
        yield 'model' => ['name: docomo, version: SH01A', 'SH01A'];

        yield 'model with leading number' => ['name: SoftBank Mobile, version: 841SH', '841SH'];

        yield 'unknown model' => ['name: jig browser, version: UNKNOWN', null];

        yield 'no model' => ['name: emobile', null];

        yield 'transcoder' => ['name: Mobile Transcoder, version: Google', null];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testUnknownBrowserName(): void
    {
        $this->writeFile('a.yaml', '[{target: test-agent, category: pc, name: UNKNOWN, os: Linux}]');

        $result = $this->readSingleProperty()->getResult();

        self::assertNull($result->getBrowser()->getName());
        self::assertSame('Linux', $result->getOs()->getName());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideAppliances')]
    public function testAppliance(string $os, DeviceType $expected): void
    {
        $this->writeFile(
            'a.yaml',
            '[{target: test-agent, category: appliance, name: Opera, os: ' . $os . '}]',
        );

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getDevice()->getType());
    }

    /**
     * @return iterable<string, array{string, DeviceType}>
     *
     * @throws void
     */
    public static function provideAppliances(): iterable
    {
        yield 'tv' => ['DigitalTV', DeviceType::Tv];

        yield 'playstation' => ['PlayStation 4', DeviceType::Console];

        yield 'xbox' => ['Xbox 360', DeviceType::Console];

        yield 'wii' => ['Nintendo Wii U', DeviceType::Console];

        yield 'portable playstation' => ['PlayStation Portable', DeviceType::MobileConsole];

        yield 'vita' => ['PlayStation Vita', DeviceType::MobileConsole];

        yield 'nintendo 3ds' => ['Nintendo 3DS', DeviceType::MobileConsole];

        yield 'nintendo dsi' => ['Nintendo DSi', DeviceType::MobileConsole];

        yield 'not known' => ['UNKNOWN', DeviceType::Unknown];
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new WootheeSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'woothee/woothee-testset';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/woothee/woothee-testset/testsets';
    }
}
