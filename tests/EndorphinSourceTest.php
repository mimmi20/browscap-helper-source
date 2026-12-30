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

use BrowscapHelper\Source\EndorphinSource;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use UaBrowserType\Type;
use UaDeviceType\Type as DeviceType;
use UnexpectedValueException;

use function ksort;

#[CoversClass(className: EndorphinSource::class)]
final class EndorphinSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testBrowser(): void
    {
        $file     = $this->writeFile(
            'browser/a.yaml',
            "checkList: {name: Chrome, type: browser}\nuaList: [test-agent]\n",
        );
        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame(Type::Browser, $result->getBrowser()->getType());
        self::assertSame(['browser' => ['name' => 'Chrome', 'type' => 'browser']], $property->getRaw());
        self::assertSame($file, $property->getFile());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testDevice(): void
    {
        $this->writeFile(
            'device/a.yaml',
            "checkList: {name: Apple, model: iPad, type: tablet}\nuaList: [test-agent]\n",
        );

        $device = $this->readSingleProperty()->getResult()->getDevice();

        self::assertSame('iPad', $device->getDeviceName());
        self::assertSame(DeviceType::Tablet, $device->getType());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideOs')]
    public function testOs(string $checkList, string $expected, string | null $version): void
    {
        $this->writeFile('os/a.yaml', 'checkList: {' . $checkList . "}\nuaList: [test-agent]\n");

        $os = $this->readSingleProperty()->getResult()->getOs();

        self::assertSame($expected, $os->getName());
        self::assertSame($version, $os->getVersion()->getVersion());
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     *
     * @throws void
     */
    public static function provideOs(): iterable
    {
        yield 'windows with version' => ['name: Windows, version: 10', 'Windows', '10.0.0'];

        yield 'windows without version' => ['name: Windows', 'Windows', null];

        yield 'other os' => ['name: iOS, version: 11.4.1', 'iOS', '11.4.1'];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testRobot(): void
    {
        $this->writeFile('robot/a.yaml', "checkList: {name: Googlebot}\nuaList: [test-agent]\n");

        $browser = $this->readSingleProperty()->getResult()->getBrowser();

        self::assertSame('Googlebot', $browser->getName());
        self::assertSame(Type::Bot, $browser->getType());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testMergesFilesWithTheSameAgent(): void
    {
        $this->writeFile('os/a.yaml', "checkList: {name: Linux}\nuaList: [test-agent]\n");
        $this->writeFile('browser/a.yaml', "checkList: {name: Chrome}\nuaList: [test-agent]\n");

        $result = $this->readSingleProperty()->getResult();

        self::assertSame('Linux', $result->getOs()->getName());
        self::assertSame('Chrome', $result->getBrowser()->getName());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('a.yaml', '1');
        $this->writeFile('b.yaml', 'checkList: 1');
        $this->writeFile('browser/c.yaml', 'checkList: {type: x}');
        $this->writeFile('other/d.yaml', 'checkList: {name: x}');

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
    #[DataProvider(methodName: 'provideDeviceTypes')]
    public function testDeviceType(string $type, DeviceType $expected): void
    {
        $this->writeFile(
            'device/a.yaml',
            'checkList: {name: x, type: ' . $type . "}\nuaList: [test-agent]\n",
        );

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getDevice()->getType());
    }

    /**
     * @return iterable<string, array{string, DeviceType}>
     *
     * @throws void
     */
    public static function provideDeviceTypes(): iterable
    {
        yield 'mobile' => ['mobile', DeviceType::MobileDevice];

        yield 'e-reader' => ['e-reader', DeviceType::EbookReader];

        yield 'player' => ['player', DeviceType::MediaPlayer];

        yield 'tv' => ['tv', DeviceType::Tv];

        yield 'console' => ['console', DeviceType::Console];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideRobotTypes')]
    public function testRobotType(string $type, Type $expected): void
    {
        $this->writeFile(
            'robot/a.yaml',
            'checkList: {type: ' . $type . ", owner: Owner Inc.}\nuaList: [test-agent]\n",
        );

        $browser = $this->readSingleProperty()->getResult()->getBrowser();

        self::assertNull($browser->getName());
        self::assertSame('Owner Inc.', $browser->getManufacturer()->getName());
        self::assertSame($expected, $browser->getType());
    }

    /**
     * @return iterable<string, array{string, Type}>
     *
     * @throws void
     */
    public static function provideRobotTypes(): iterable
    {
        yield 'crawler' => ['Bot/Crawler', Type::Bot];

        yield 'search engine' => ['Search Engine', Type::SearchBot];

        yield 'site monitor' => ['Site Monitor', Type::SiteMonitor];

        yield 'rss reader' => ['RSS Reader', Type::BotSyndicationReader];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testModelIsPreferred(): void
    {
        $this->writeFile(
            'model/a.yaml',
            "checkList: {series: Mi A, model: Mi A1}\nuaList: [test-agent]\n",
        );
        $this->writeFile(
            'device/a.yaml',
            "checkList: {name: Xiaomi, type: mobile}\nuaList: [test-agent]\n",
        );

        $property = $this->readSingleProperty();
        $device   = $property->getResult()->getDevice();

        $raw = $property->getRaw();

        self::assertIsArray($raw);

        // the order depends on the file system
        ksort($raw);

        self::assertSame('Mi A1', $device->getDeviceName());
        self::assertSame('Xiaomi', $device->getBrand()->getName());
        self::assertSame(DeviceType::MobileDevice, $device->getType());
        self::assertSame(
            [
                'device' => ['name' => 'Xiaomi', 'type' => 'mobile'],
                'model' => ['series' => 'Mi A', 'model' => 'Mi A1'],
            ],
            $raw,
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideDeviceNames')]
    public function testBrand(string $name, string | null $brand, string | null $deviceName): void
    {
        $this->writeFile('device/a.yaml', 'checkList: {name: ' . $name . "}\nuaList: [test-agent]\n");

        $device = $this->readSingleProperty()->getResult()->getDevice();

        self::assertSame($brand, $device->getBrand()->getName());
        self::assertSame($deviceName, $device->getDeviceName());
    }

    /**
     * @return iterable<string, array{string, string|null, string|null}>
     *
     * @throws void
     */
    public static function provideDeviceNames(): iterable
    {
        yield 'manufacturer' => ['Toshiba', 'Toshiba', null];

        yield 'manufacturer with two words' => ['Sony Ericsson', 'Sony Ericsson', null];

        yield 'product' => ['iPad', null, 'iPad'];

        yield 'product with manufacturer' => ['Samsung Galaxy', null, 'Samsung Galaxy'];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideBrowserTypes')]
    public function testBrowserType(string $file, string $checkList, Type $expected): void
    {
        $this->writeFile($file, 'checkList: {' . $checkList . "}\nuaList: [test-agent]\n");

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getBrowser()->getType());
    }

    /**
     * @return iterable<string, array{string, string, Type}>
     *
     * @throws void
     */
    public static function provideBrowserTypes(): iterable
    {
        yield 'mobile browser' => ['browser/a.yaml', 'name: Firefox, type: mobile', Type::Browser];

        yield 'browser without type' => ['browser/a.yaml', 'name: Opera', Type::Browser];

        yield 'no browser' => ['os/a.yaml', 'name: Linux', Type::Unknown];
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new EndorphinSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'endorphin-studio/browser-detector';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/endorphin-studio/browser-detector-tests-data/data';
    }
}
