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
        self::assertSame(['name' => 'Chrome', 'type' => 'browser'], $property->getRaw());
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
     * @throws ExpectationFailedException
     */
    #[DataProvider('provideOs')]
    public function testOs(string $checkList, string $expected): void
    {
        $this->writeFile('os/a.yaml', 'checkList: {' . $checkList . "}\nuaList: [test-agent]\n");

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getOs()->getName());
    }

    /**
     * @return iterable<string, array{string, string}>
     *
     * @throws void
     */
    public static function provideOs(): iterable
    {
        yield 'windows with version' => ['name: Windows, version: 10', 'Windows10'];

        yield 'windows without version' => ['name: Windows', 'Windows'];

        yield 'other os' => ['name: Linux, version: 5', 'Linux'];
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
