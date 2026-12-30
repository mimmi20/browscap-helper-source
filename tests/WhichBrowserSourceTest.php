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
use BrowscapHelper\Source\WhichBrowserSource;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use UaBrowserType\Type;
use UaDeviceType\Type as DeviceType;
use UaResult\Device\Architecture;
use UnexpectedValueException;

#[CoversClass(className: WhichBrowserSource::class)]
final class WhichBrowserSourceTest extends AbstractSourceTestCase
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
            <<<'YAML'
                - headers: "User-Agent: test-agent"
                  result:
                    browser: {name: Chrome, version: {value: "12.1"}, type: browser}
                    engine: {name: Blink, version: "13.1"}
                    os: {name: Android, version: {value: "11.0"}}
                    device: {type: tablet, manufacturer: Samsung, model: Tab}
                YAML,
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame('12.1.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame(Type::Browser, $result->getBrowser()->getType());
        self::assertSame('Blink', $result->getEngine()->getName());
        self::assertSame('13.1.0', $result->getEngine()->getVersion()->getVersion());
        self::assertSame('Android', $result->getOs()->getName());
        self::assertSame('11.0.0', $result->getOs()->getVersion()->getVersion());
        self::assertSame('Tab', $result->getDevice()->getDeviceName());
        self::assertSame('Samsung', $result->getDevice()->getBrand()->getName());
        self::assertSame(DeviceType::Tablet, $result->getDevice()->getType());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testVersionsInTheOtherNotation(): void
    {
        $this->writeFile(
            'a.yaml',
            '- {useragent: test-agent, result: {browser: {version: "12.1"}, engine: {version: {value: "13.1"}}, os: {version: "11.0"}}}',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertSame('12.1.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame('13.1.0', $result->getEngine()->getVersion()->getVersion());
        self::assertSame('11.0.0', $result->getOs()->getVersion()->getVersion());
    }

    /**
     * @param array<string, string> $expected
     *
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideHeaders')]
    public function testHeaders(string $row, array $expected): void
    {
        $this->writeFile('a.yaml', '- {' . $row . ', result: {browser: {}}}');

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getHeaders());
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     *
     * @throws void
     */
    public static function provideHeaders(): iterable
    {
        yield 'useragent' => ['useragent: " test-agent "', ['user-agent' => 'test-agent']];

        yield 'header list' => ['headers: {User-Agent: test-agent, 0: a, X-Empty: "", X-Int: 1}', ['user-agent' => 'test-agent']];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('scalar.yaml', '1');
        $this->writeFile(
            'rows.yaml',
            '[1, {a: b}, {useragent: " "}, {headers: "User-Agent:  "}, {headers: "X: y"}, {headers: {}}]',
        );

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
    public function testDeviceType(string $device, DeviceType $expected): void
    {
        $this->writeFile(
            'a.yaml',
            '- {useragent: a, result: {browser: {}, device: {' . $device . '}}}',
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
        yield 'smartphone' => ['type: mobile, subtype: smart', DeviceType::Smartphone];

        yield 'feature phone' => ['type: mobile, subtype: feature', DeviceType::FeaturePhone];

        yield 'other mobile' => ['type: mobile', DeviceType::MobileDevice];

        yield 'pda' => ['type: pda', DeviceType::MobileDevice];

        yield 'television' => ['type: television', DeviceType::Tv];

        yield 'portable console' => ['type: gaming, subtype: portable', DeviceType::MobileConsole];

        yield 'console' => ['type: gaming, subtype: console', DeviceType::Console];

        yield 'ereader' => ['type: ereader', DeviceType::EbookReader];

        yield 'media' => ['type: media', DeviceType::MediaPlayer];

        yield 'camera' => ['type: camera', DeviceType::DigitalCamera];

        yield 'same name' => ['type: desktop', DeviceType::Desktop];

        yield 'no counterpart' => ['type: signage', DeviceType::Unknown];

        yield 'missing' => ['', DeviceType::Unknown];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideClientTypes')]
    public function testClientType(string $type, Type $expected): void
    {
        $this->writeFile('a.yaml', '- {useragent: a, result: {browser: {type: "' . $type . '"}}}');

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getBrowser()->getType());
    }

    /**
     * @return iterable<string, array{string, Type}>
     *
     * @throws void
     */
    public static function provideClientTypes(): iterable
    {
        yield 'browser' => ['browser', Type::Browser];

        yield 'text browser' => ['browser:text', Type::Browser];

        yield 'app' => ['app', Type::Application];

        yield 'other app' => ['app:chat', Type::Application];

        yield 'email' => ['app:email', Type::EmailClient];

        yield 'feed reader' => ['app:feedreader', Type::FeedReader];

        yield 'media player' => ['app:mediaplayer', Type::MultimediaPlayer];

        yield 'download' => ['app:download', Type::DownloadManager];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testNumericModel(): void
    {
        $this->writeFile(
            'a.yaml',
            '- {useragent: a, result: {browser: {}, device: {model: 8110, manufacturer: 360}}}',
        );

        $device = $this->readSingleProperty()->getResult()->getDevice();

        self::assertSame('8110', $device->getDeviceName());
        self::assertSame('360', $device->getBrand()->getName());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testDeviceWithoutBrowser(): void
    {
        $this->writeFile(
            'a.yaml',
            '- {useragent: test-agent, result: {device: {type: television, model: TV}}}',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertNull($result->getBrowser()->getName());
        self::assertNull($result->getBrowser()->getVersion()->getVersion());
        self::assertSame(Type::Unknown, $result->getBrowser()->getType());
        self::assertSame('TV', $result->getDevice()->getDeviceName());
        self::assertSame(DeviceType::Tv, $result->getDevice()->getType());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideArchitectures')]
    public function testArchitecture(string $architecture, Architecture $expected): void
    {
        $this->writeFile(
            'a.yaml',
            '- {headers: "User-Agent: test-agent", result: {os: {name: Windows, architecture: ' . $architecture . '}}}',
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
        yield 'x86_64' => ['x86_64', Architecture::x64];

        yield 'x86' => ['x86', Architecture::x86];

        yield 'arm64' => ['arm64', Architecture::arm];

        yield 'not supported' => ['mips', Architecture::unknown];
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new WhichBrowserSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'whichbrowser/parser';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/whichbrowser/parser/tests/data';
    }
}
