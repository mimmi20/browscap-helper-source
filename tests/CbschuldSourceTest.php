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

use BrowscapHelper\Source\CbschuldSource;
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

#[CoversClass(className: CbschuldSource::class)]
final class CbschuldSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $file     = $this->writeFile('list.txt', "test-agent\tx\tChrome\t12.3\ty\tWindows\tz\n\n");
        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame(Type::Browser, $result->getBrowser()->getType());
        self::assertSame('12.3.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame('Windows', $result->getOs()->getName());
        self::assertSame($file, $property->getFile());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideDevices')]
    public function testDevice(
        string $type,
        string $platform,
        DeviceType $deviceType,
        string | null $deviceName,
        string | null $brand,
        string | null $osName,
    ): void {
        $this->writeFile('list.txt', "test-agent\t" . $type . "\tClient\t1.0\t" . $platform . "\n");

        $result = $this->readSingleProperty()->getResult();

        self::assertSame($deviceType, $result->getDevice()->getType());
        self::assertSame($deviceName, $result->getDevice()->getDeviceName());
        self::assertSame($brand, $result->getDevice()->getBrand()->getName());
        self::assertSame($osName, $result->getOs()->getName());
    }

    /**
     * @return iterable<string, array{string, string, DeviceType, string|null, string|null, string|null}>
     *
     * @throws void
     */
    public static function provideDevices(): iterable
    {
        yield 'mobile' => ['Browser', "Android\tMobile\t\t", DeviceType::MobileDevice, null, null, 'Android'];

        yield 'phone' => ['Browser', "Symbian\tMobile - Phone\t\t", DeviceType::MobilePhone, null, null, 'Symbian'];

        yield 'tablet' => ['Browser', "iOS\tMobile - Tablet\t\t", DeviceType::Tablet, null, null, 'iOS'];

        yield 'computer' => ['Browser', "Windows\tComputer\t\t", DeviceType::Desktop, null, null, 'Windows'];

        yield 'device without os' => ['Browser', "--\tMobile - Phone\t\t", DeviceType::MobilePhone, null, null, null];

        yield 'iPhone' => ['Browser', 'iPhone', DeviceType::MobilePhone, 'iPhone', 'Apple', 'iOS'];

        yield 'console' => ['Console', "unknown\tunknown\t\t", DeviceType::Console, null, null, null];

        yield 'os type only' => ['Browser', 'Android', DeviceType::Unknown, null, null, 'Android'];

        yield 'os without device' => ['Browser', "Windows\tWindows 7\t\t", DeviceType::Unknown, null, null, 'Windows 7'];

        yield 'no platform' => ['Browser', '', DeviceType::Unknown, null, null, null];
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideOsVersions')]
    public function testOsVersion(string $columns, string | null $expected): void
    {
        $this->writeFile('list.txt', "test-agent\tBrowser\tClient\t1.0\tMacintosh\tOS X" . $columns);

        self::assertSame(
            $expected,
            $this->readSingleProperty()->getResult()->getOs()->getVersion()->getVersion(),
        );
    }

    /**
     * @return iterable<string, array{string, string|null}>
     *
     * @throws void
     */
    public static function provideOsVersions(): iterable
    {
        yield 'with underscores' => ["\tSnow Leopard\t10_6_8\n", '10.6.8'];

        yield 'with dots' => ["\tLeopard\t10.5\n", '10.5.0'];

        yield 'without name' => ["\t\t10_10_1\r\n", '10.10.1'];

        yield 'major only' => ["\t\t9\n", '9.0.0'];

        yield 'unknown' => ["\tunknown\tunknown\n", null];

        yield 'empty' => ["\t\t\n", null];

        yield 'missing columns' => ["\n", null];
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new CbschuldSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'cbschuld/browser.php';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/cbschuld/browser.php/tests/lists';
    }
}
