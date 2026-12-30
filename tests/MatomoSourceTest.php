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
use BrowscapHelper\Source\MatomoSource;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use UaBrowserType\Type;
use UaDeviceType\Type as DeviceType;
use UaResult\Device\Architecture;
use UnexpectedValueException;

#[CoversClass(className: MatomoSource::class)]
final class MatomoSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testClient(): void
    {
        $file = $this->writeFile(
            'a.yml',
            <<<'YAML'
                - user_agent: "test\n agent"
                  headers: {Sec-CH-UA: x}
                  os: {name: Android, version: "11.0"}
                  client: {type: browser, name: Chrome, version: "142.0", engine: Blink, engine_version: "142.1"}
                  device: {type: smartphone, brand: SA, model: Galaxy}
                YAML,
        );

        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test agent', 'sec-ch-ua' => 'x'], $result->getHeaders());
        self::assertSame('Android', $result->getOs()->getName());
        self::assertSame('11.0.0', $result->getOs()->getVersion()->getVersion());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame('142.0.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame(Type::Browser, $result->getBrowser()->getType());
        self::assertSame('Blink', $result->getEngine()->getName());
        self::assertSame('142.1.0', $result->getEngine()->getVersion()->getVersion());
        self::assertSame('Galaxy', $result->getDevice()->getDeviceName());
        self::assertSame('Samsung', $result->getDevice()->getBrand()->getName());
        self::assertSame(DeviceType::Smartphone, $result->getDevice()->getType());
        self::assertSame($file, $property->getFile());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testBot(): void
    {
        $this->writeFile(
            'a.yml',
            '- {user_agent: test-agent, bot: {name: Googlebot, category: Search bot}}',
        );

        $browser = $this->readSingleProperty()->getResult()->getBrowser();

        self::assertSame('Googlebot', $browser->getName());
        self::assertSame(Type::SearchBot, $browser->getType());
        self::assertNull($browser->getVersion()->getVersion());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[Override]
    public function testMissingPath(): void
    {
        self::assertSame([], $this->readProperties(), 'missing paths are skipped');
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('scalar.yml', '1');
        $this->writeFile('rows.yml', '[1, {a: b}, {user_agent: " "}]');

        self::assertSame([], $this->readProperties());
    }

    /** @throws SourceException */
    public function testInvalidContent(): void
    {
        $this->writeFile('a.yml', 'a: [');

        $this->expectException(SourceException::class);

        $this->readProperties();
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideClientTypes')]
    public function testClientType(string $row, Type $expected): void
    {
        $this->writeFile('a.yml', '- {user_agent: a, ' . $row . '}');

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getBrowser()->getType());
    }

    /**
     * @return iterable<string, array{string, Type}>
     *
     * @throws void
     */
    public static function provideClientTypes(): iterable
    {
        yield 'mobile app' => ['client: {type: mobile app}', Type::MobileApplication];

        yield 'mediaplayer' => ['client: {type: mediaplayer}', Type::MultimediaPlayer];

        yield 'feed reader' => ['client: {type: feed reader}', Type::FeedReader];

        yield 'library' => ['client: {type: library}', Type::Library];

        yield 'unknown client' => ['client: {type: foo}', Type::Unknown];

        yield 'no client' => ['os: {}', Type::Unknown];

        yield 'crawler' => ['bot: {name: a, category: Crawler}', Type::Crawler];

        yield 'security search bot' => ['bot: {name: a, category: Security search bot}', Type::SecuritySearchBot];

        yield 'feed fetcher' => ['bot: {name: a, category: Feed Fetcher}', Type::BotSyndicationReader];

        yield 'feed parser' => ['bot: {name: a, category: Feed Parser}', Type::BotSyndicationReader];

        yield 'service bot' => ['bot: {name: a, category: Service bot}', Type::ServiceAgent];

        yield 'read-it-later' => ['bot: {name: a, category: Read-it-later Service}', Type::ServiceAgent];

        yield 'network monitor' => ['bot: {name: a, category: Network Monitor}', Type::SiteMonitor];

        yield 'other bot' => ['bot: {name: a, category: Benchmark}', Type::Bot];

        yield 'bot without category' => ['bot: {name: a}', Type::Bot];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideDeviceTypes')]
    public function testDeviceType(string $type, DeviceType $expected): void
    {
        $this->writeFile('a.yml', '- {user_agent: a, device: {type: ' . $type . '}}');

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getDevice()->getType());
    }

    /**
     * @return iterable<string, array{string, DeviceType}>
     *
     * @throws void
     */
    public static function provideDeviceTypes(): iterable
    {
        yield 'car browser' => ['car browser', DeviceType::Car];

        yield 'camera' => ['camera', DeviceType::DigitalCamera];

        yield 'same name' => ['smart speaker', DeviceType::SmartSpeaker];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testBotProducer(): void
    {
        $this->writeFile(
            'a.yml',
            '- {user_agent: test-agent, bot: {name: Googlebot, producer: {name: Google Inc., url: x}}}',
        );

        self::assertSame(
            'Google Inc.',
            $this->readSingleProperty()->getResult()->getBrowser()->getManufacturer()->getName(),
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideArchitectures')]
    public function testArchitecture(string $platform, Architecture $expected): void
    {
        $this->writeFile(
            'a.yml',
            '- {user_agent: test-agent, os: {name: Linux, platform: "' . $platform . '"}}',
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
        yield 'ARM' => ['ARM', Architecture::arm];

        yield 'x64' => ['x64', Architecture::x64];

        yield 'x86' => ['x86', Architecture::x86];

        yield 'not supported' => ['MIPS', Architecture::unknown];

        yield 'empty' => ['', Architecture::unknown];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideModels')]
    public function testDeviceName(string $model, string | null $expected): void
    {
        $this->writeFile(
            'a.yml',
            '[{user_agent: test-agent, device: {type: tv, model: ' . $model . '}}]',
        );

        self::assertSame(
            $expected,
            $this->readSingleProperty()->getResult()->getDevice()->getDeviceName(),
        );
    }

    /**
     * @return iterable<string, array{string, string|null}>
     *
     * @throws void
     */
    public static function provideModels(): iterable
    {
        yield 'known' => ['Bravia', 'Bravia'];

        yield 'numeric' => ['8110', '8110'];

        yield 'zero' => ['"0"', '0'];

        yield 'empty' => ['""', null];
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideOsVersions')]
    public function testOsVersion(string $version, string | null $expected): void
    {
        $this->writeFile(
            'a.yml',
            '[{user_agent: test-agent, os: {name: Nintendo Mobile, version: ' . $version . '}}]',
        );

        $property = $this->readSingleProperty();

        self::assertSame($expected, $property->getResult()->getOs()->getVersion()->getVersion());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     *
     * @throws void
     */
    public static function provideOsVersions(): iterable
    {
        yield 'version' => ['"3.1"', '3.1.0'];

        yield 'name of the console' => ['3DS', null];
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new MatomoSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'matomo/device-detector';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/matomo/device-detector/Tests/fixtures';
    }
}
