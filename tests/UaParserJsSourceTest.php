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
use BrowscapHelper\Source\UaParserJsSource;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Console\Output\BufferedOutput;
use UaDeviceType\Type as DeviceType;
use UnexpectedValueException;

use function iterator_to_array;

#[CoversClass(className: UaParserJsSource::class)]
final class UaParserJsSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testMergesFilesWithTheSameAgent(): void
    {
        $this->writeFile(
            'browser-test.json',
            '[{"ua": "test-agent", "expect": {"name": "Chrome", "version": "12.1"}}]',
        );
        $this->writeFile(
            'device-test.json',
            '[{"ua": "test-agent", "expect": {"model": "iPad", "vendor": "Apple", "type": "tablet"}}]',
        );
        $this->writeFile(
            'os-test.json',
            '[{"ua": "test-agent", "expect": {"name": "iOS", "version": "9.3"}}]',
        );
        $this->writeFile(
            'engine-test.json',
            '[{"ua": "test-agent", "expect": {"name": "WebKit", "version": "600.1"}}]',
        );

        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame('12.1.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame('iPad', $result->getDevice()->getDeviceName());
        self::assertSame('Apple', $result->getDevice()->getBrand()->getName());
        self::assertSame(DeviceType::Tablet, $result->getDevice()->getType());
        self::assertSame('iOS', $result->getOs()->getName());
        self::assertSame('9.3.0', $result->getOs()->getVersion()->getVersion());
        self::assertSame('WebKit', $result->getEngine()->getName());
        self::assertSame('600.1.0', $result->getEngine()->getVersion()->getVersion());
        self::assertNull($property->getFile());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testUndefinedValues(): void
    {
        $undefined = '[{"ua": "test-agent", "expect": {"name": "undefined", "version": "undefined", "model": "undefined", "vendor": "undefined", "type": "undefined"}}]';

        $this->writeFile('browser-test.json', $undefined);
        $this->writeFile('device-test.json', $undefined);
        $this->writeFile('os-test.json', $undefined);
        $this->writeFile('engine-test.json', $undefined);

        $result = $this->readSingleProperty()->getResult();

        self::assertNull($result->getBrowser()->getName());
        self::assertNull($result->getBrowser()->getVersion()->getVersion());
        self::assertNull($result->getDevice()->getDeviceName());
        self::assertNull($result->getDevice()->getBrand()->getName());
        self::assertSame(DeviceType::Unknown, $result->getDevice()->getType());
        self::assertNull($result->getOs()->getName());
        self::assertNull($result->getEngine()->getName());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testInvalidJsonIsReportedAndSkipped(): void
    {
        $file   = $this->writeFile('browser-test.json', '{');
        $output = new BufferedOutput();
        $source = $this->createSource();
        $source->setOutput($output);

        self::assertSame([], iterator_to_array($source->getProperties('test ')));
        self::assertStringContainsString('file ' . $file . ' contains invalid json.', $output->fetch());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('empty.json', '');
        $this->writeFile('scalar.json', '1');
        $this->writeFile('blank.json', '[{"ua": " "}]');

        self::assertSame([], $this->readProperties());
    }

    /** @throws ExpectationFailedException */
    #[Override]
    public function testIsReadyIfPathExists(): void
    {
        $this->createPath();

        // this source always reports "not ready", which keeps it disabled
        self::assertFalse($this->createSource()->isReady('test '));
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new UaParserJsSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'ua-parser-js';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'node_modules/ua-parser-js/test';
    }
}
