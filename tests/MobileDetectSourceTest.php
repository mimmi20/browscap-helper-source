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
use BrowscapHelper\Source\MobileDetectSource;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use UaDeviceType\Type as DeviceType;
use UnexpectedValueException;

#[CoversClass(className: MobileDetectSource::class)]
final class MobileDetectSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $this->writeFile(
            'Samsung.php',
            '<?php return ["Samsung" => [" test-agent " => ["isMobile" => true, "model" => "SM-1"], 0 => "x", " " => []]];',
        );

        $property = $this->readSingleProperty();

        self::assertSame(['user-agent' => 'test-agent'], $property->getResult()->getHeaders());
        self::assertSame('SM-1', $property->getResult()->getDevice()->getDeviceName());
        self::assertSame(DeviceType::MobileDevice, $property->getResult()->getDevice()->getType());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testNotMobile(): void
    {
        $this->writeFile(
            'Other.php',
            '<?php return ["Other" => ["test-agent" => ["isMobile" => false]]];',
        );

        $device = $this->readSingleProperty()->getResult()->getDevice();

        self::assertNull($device->getDeviceName());
        self::assertSame(DeviceType::Unknown, $device->getType());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testTablet(): void
    {
        $this->writeFile(
            'Other.php',
            '<?php return ["Other" => ["test-agent" => ["isMobile" => true, "isTablet" => true]]];',
        );

        self::assertSame(
            DeviceType::Tablet,
            $this->readSingleProperty()->getResult()->getDevice()->getType(),
        );
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideVersions')]
    public function testVersions(
        string $versions,
        string | null $osName,
        string | null $osVersion,
        string | null $browserName,
        string | null $browserVersion,
    ): void {
        $this->writeFile(
            'Other.php',
            '<?php return ["Other" => ["test-agent" => ["isMobile" => true, "version" => [' . $versions . ']]]];',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame($osName, $result->getOs()->getName());
        self::assertSame($osVersion, $result->getOs()->getVersion()->getVersion());
        self::assertSame($browserName, $result->getBrowser()->getName());
        self::assertSame($browserVersion, $result->getBrowser()->getVersion()->getVersion());
    }

    /**
     * @return iterable<string, array{string, string|null, string|null, string|null, string|null}>
     *
     * @throws void
     */
    public static function provideVersions(): iterable
    {
        yield 'android with chrome' => ['"Android" => "4.0.3", "Chrome" => "32.0.1700.99"', 'Android', '4.0.3', 'Chrome', '32.0.1700.99'];

        yield 'ios with safari' => ['"iOS" => "5_1_1", "Safari" => "5.1"', 'iOS', '5.1.1', 'Safari', '5.1.0'];

        yield 'android browser is not safari' => ['"Android" => "4.0.3", "Safari" => "4.0"', 'Android', '4.0.3', null, null];

        yield 'windows phone' => ['"IE" => "9.0", "Windows Phone OS" => "7.5"', 'Windows Phone OS', '7.5.0', 'IE', '9.0.0'];

        yield 'opera mini' => ['"Opera Mini" => "7.0.31380", "Presto" => "2.8.119"', null, null, 'Opera Mini', '7.0.31380'];

        yield 'build only' => ['"Build" => "IML74K"', null, null, null, null];
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new MobileDetectSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'mobiledetect/mobiledetectlib';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/mobiledetect/mobiledetectlib/tests/providers/vendors';
    }
}
