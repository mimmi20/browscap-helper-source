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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Console\Output\BufferedOutput;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Device\Architecture;
use UnexpectedValueException;

use function iterator_to_array;
use function ksort;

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
            'browser/test.json',
            '[{"ua": "test-agent", "expect": {"name": "Chrome", "version": "12.1"}}]',
        );
        $this->writeFile(
            'device/test.json',
            '[{"ua": "test-agent", "expect": {"model": "iPad", "vendor": "Apple", "type": "tablet"}}]',
        );
        $this->writeFile(
            'os/test.json',
            '[{"ua": "test-agent", "expect": {"name": "iOS", "version": "9.3"}}]',
        );
        $this->writeFile(
            'engine/test.json',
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

        $this->writeFile('browser/test.json', $undefined);
        $this->writeFile('device/test.json', $undefined);
        $this->writeFile('os/test.json', $undefined);
        $this->writeFile('engine/test.json', $undefined);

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
        $file   = $this->writeFile('browser/test.json', '{');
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

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testReadsAllFilesOfADirectory(): void
    {
        $this->writeFile(
            'os/aix.json',
            '[{"ua": "agent-1", "expect": {"name": "AIX", "version": "undefined"}}]',
        );
        $this->writeFile(
            'os/ios.json',
            '[{"ua": "agent-2", "expect": {"name": "iOS", "version": "9.3"}}]',
        );

        $names = [];

        foreach ($this->readProperties() as $property) {
            $names[$property->getTestData()->getHeaders()['user-agent']] = $property->getResult()->getOs()->getName();
        }

        self::assertEqualsCanonicalizing(['agent-1' => 'AIX', 'agent-2' => 'iOS'], $names);
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testRawDataIsGroupedByType(): void
    {
        $this->writeFile('browser/chrome.json', '[{"ua": "test-agent", "expect": {"name": "Chrome"}}]');
        $this->writeFile('os/ios.json', '[{"ua": "test-agent", "expect": {"name": "iOS"}}]');

        $raw = $this->readSingleProperty()->getRaw();

        self::assertIsArray($raw);

        // the order depends on the file system
        ksort($raw);

        self::assertSame(['browser' => ['name' => 'Chrome'], 'os' => ['name' => 'iOS']], $raw);
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testNumericAgentAndMissingExpectation(): void
    {
        $this->writeFile('browser/test.json', '[{"ua": "115"}]');

        $property = $this->readSingleProperty();

        self::assertSame(['user-agent' => '115'], $property->getTestData()->getHeaders());
        self::assertNull($property->getResult()->getBrowser()->getName());
        self::assertSame([], $property->getRaw());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideArchitectures')]
    public function testArchitecture(string $architecture, Architecture $expected): void
    {
        $this->writeFile(
            'cpu/cpu-all.json',
            '[{"ua": "test-agent", "expect": {"architecture": "' . $architecture . '"}}]',
        );

        self::assertSame(
            $expected,
            $this->readSingleProperty()->getResult()->getDevice()->getArchitecture(),
        );
    }

    /**
     * @return iterable<string, array{string, Architecture}>
     *
     * @throws void
     */
    public static function provideArchitectures(): iterable
    {
        yield 'amd64' => ['amd64', Architecture::x64];

        yield 'ia32' => ['ia32', Architecture::x86];

        yield 'arm' => ['arm', Architecture::arm];

        yield 'arm64' => ['arm64', Architecture::arm];

        yield 'not supported' => ['sparc', Architecture::unknown];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideDeviceTypes')]
    public function testDeviceType(string $directory, string $type, DeviceType $expected): void
    {
        $this->writeFile(
            $directory . '/test.json',
            '[{"ua": "test-agent", "expect": {"model": "Model", "vendor": "Vendor", "type": "' . $type . '"}}]',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame('Model', $result->getDevice()->getDeviceName());
        self::assertSame('Vendor', $result->getDevice()->getBrand()->getName());
        self::assertSame($expected, $result->getDevice()->getType());
        self::assertNull($result->getBrowser()->getName());
        self::assertSame(ClientType::Unknown, $result->getBrowser()->getType());
    }

    /**
     * @return iterable<string, array{string, string, DeviceType}>
     *
     * @throws void
     */
    public static function provideDeviceTypes(): iterable
    {
        yield 'mobile' => ['device', 'mobile', DeviceType::MobileDevice];

        yield 'tablet' => ['device', 'tablet', DeviceType::Tablet];

        yield 'smarttv' => ['device', 'smarttv', DeviceType::Tv];

        yield 'console' => ['device', 'console', DeviceType::Console];

        yield 'wearable' => ['device', 'wearable', DeviceType::Wearable];

        yield 'embedded' => ['device', 'embedded', DeviceType::Unknown];

        yield 'extension' => ['extension', 'tablet', DeviceType::Tablet];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideClientTypes')]
    public function testClientType(string $directory, string $type, ClientType $expected): void
    {
        $this->writeFile(
            $directory . '/test.json',
            '[{"ua": "test-agent", "expect": {"name": "Client", "version": "1.2", "type": "' . $type . '"}}]',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame('Client', $result->getBrowser()->getName());
        self::assertSame($expected, $result->getBrowser()->getType());
        self::assertSame(DeviceType::Unknown, $result->getDevice()->getType());
    }

    /**
     * @return iterable<string, array{string, string, ClientType}>
     *
     * @throws void
     */
    public static function provideClientTypes(): iterable
    {
        yield 'browser' => ['browser', 'inapp', ClientType::Application];

        yield 'crawler' => ['extension', 'crawler', ClientType::Crawler];

        yield 'fetcher' => ['extension', 'fetcher', ClientType::Bot];

        yield 'email' => ['extension', 'email', ClientType::EmailClient];

        yield 'library' => ['extension', 'library', ClientType::Library];

        yield 'cli' => ['extension', 'cli', ClientType::Tool];

        yield 'undefined' => ['extension', 'undefined', ClientType::Unknown];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testExtensionOnlyFillsMissingValues(): void
    {
        $this->writeFile(
            'browser/test.json',
            '[{"ua": "test-agent", "expect": {"name": "Lighthouse"}}]',
        );
        $this->writeFile(
            'extension/test.json',
            '[{"ua": "test-agent", "expect": {"name": "Other", "type": "fetcher"}}]',
        );

        $browser = $this->readSingleProperty()->getResult()->getBrowser();

        self::assertSame('Lighthouse', $browser->getName());
        self::assertSame(ClientType::Bot, $browser->getType());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testMediaPlayer(): void
    {
        $this->writeFile(
            'extension/mediaplayer.json',
            '[{"ua": "test-agent", "expect": {"name": "VLC", "version": "1.2"}}]',
        );

        $property = $this->readSingleProperty();

        self::assertSame(ClientType::MultimediaPlayer, $property->getResult()->getBrowser()->getType());
        self::assertSame(['extension' => ['name' => 'VLC', 'version' => '1.2']], $property->getRaw());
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
        return 'node_modules/ua-parser-js/test/data/ua';
    }
}
