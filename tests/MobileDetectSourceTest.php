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
use PHPUnit\Framework\ExpectationFailedException;
use UaDeviceType\Type as DeviceType;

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
