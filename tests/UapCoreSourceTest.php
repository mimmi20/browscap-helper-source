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
use BrowscapHelper\Source\UapCoreSource;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

use function iterator_to_array;
use function mkdir;

#[CoversClass(className: UapCoreSource::class)]
final class UapCoreSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testMergesFilesWithTheSameAgent(): void
    {
        $this->writeFile(
            'test_device.yaml',
            'test_cases: [{user_agent_string: test-agent, brand: Apple, model: iPad}]',
        );
        $this->writeFile(
            'test_os.yaml',
            'test_cases: [{user_agent_string: test-agent, family: iOS, major: "9"}]',
        );
        $this->writeFile(
            '../test_resources/pgts_browser_list.yaml',
            'test_cases: [{user_agent_string: test-agent, family: Safari, major: "10"}]',
        );

        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('iPad', $result->getDevice()->getDeviceName());
        self::assertSame('Apple', $result->getDevice()->getBrand()->getName());
        self::assertSame('iOS', $result->getOs()->getName());
        self::assertSame('9.0.0', $result->getOs()->getVersion()->getVersion());
        self::assertSame('Safari', $result->getBrowser()->getName());
        self::assertSame('10.0.0', $result->getBrowser()->getVersion()->getVersion());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideDeviceFamilies')]
    public function testMarketingName(string $family, string | null $expected): void
    {
        $this->writeFile(
            'test_device.yaml',
            'test_cases: [{user_agent_string: test-agent, brand: Alcatel, model: OT510A' . $family . '}]',
        );

        $device = $this->readSingleProperty()->getResult()->getDevice();

        self::assertSame($expected, $device->getMarketingName());
        self::assertSame('OT510A', $device->getDeviceName());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     *
     * @throws void
     */
    public static function provideDeviceFamilies(): iterable
    {
        yield 'family' => [', family: Alcatel OT510A', 'Alcatel OT510A'];

        yield 'not detected' => [', family: Other', null];

        yield 'no family' => ['', null];
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideVersions')]
    public function testVersion(string $version, string | null $expected): void
    {
        $content = 'test_cases: [{user_agent_string: test-agent, family: x' . $version . '}]';

        $this->writeFile('test_ua.yaml', $content);
        $this->writeFile('test_os.yaml', $content);

        $result = $this->readSingleProperty()->getResult();

        self::assertSame($expected, $result->getBrowser()->getVersion()->getVersion());
        self::assertSame($expected, $result->getOs()->getVersion()->getVersion());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     *
     * @throws void
     */
    public static function provideVersions(): iterable
    {
        yield 'major and minor' => [', major: "12", minor: "3"', '12.3.0'];

        yield 'minor is zero' => [', major: "12", minor: "0"', '12.0.0'];

        yield 'major is zero' => [', major: "0", minor: "9"', '0.9.0'];

        yield 'major only' => [', major: "12"', '12.0.0'];

        yield 'minor is empty' => [', major: "12", minor: ""', '12.0.0'];

        yield 'with patch' => [', major: "2", minor: "7", patch: "5"', '2.7.5'];

        yield 'with patch minor' => [
            ', major: "60", minor: "0", patch: "3112", patch_minor: "78"',
            '60.0.3112.78',
        ];

        yield 'patch minor is empty' => [', major: "1", minor: "2", patch: "3", patch_minor: ""', '1.2.3'];

        yield 'patch without minor' => [', major: "1", patch: "3"', '1.0.0'];

        yield 'beta' => [', major: "4", minor: "0", patch: "b4"', '4.0.0-beta+4'];

        yield 'alpha' => [', major: "3", minor: "7", patch: "a1"', '3.7.0-alpha+1'];

        yield 'minor only' => [', minor: "3"', null];

        yield 'no version' => ['', null];
    }

    /** @throws ExpectationFailedException */
    #[DataProvider(methodName: 'provideDirectories')]
    public function testIsReadyIfAnyDirectoryExists(string $existing, string $missing): void
    {
        mkdir('vendor/ua-parser/uap-php/uap-core/' . $existing, recursive: true);

        $output = new BufferedOutput();
        $source = $this->createSource();
        $source->setOutput($output);

        self::assertTrue($source->isReady('test '));

        $messages = $output->fetch();

        self::assertStringContainsString(
            'test - path vendor/ua-parser/uap-php/uap-core/' . $missing . ' not found',
            $messages,
        );
        self::assertStringNotContainsString(
            'path vendor/ua-parser/uap-php/uap-core/' . $existing . ' not found',
            $messages,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     *
     * @throws void
     */
    public static function provideDirectories(): iterable
    {
        yield 'only tests' => ['tests', 'test_resources'];

        yield 'only test_resources' => ['test_resources', 'tests'];
    }

    /** @throws ExpectationFailedException */
    public function testReportsAllMissingDirectories(): void
    {
        $output = new BufferedOutput();
        $source = $this->createSource();
        $source->setOutput($output);

        self::assertFalse($source->isReady('test '));

        $messages = $output->fetch();

        self::assertStringContainsString(
            'path vendor/ua-parser/uap-php/uap-core/tests not found',
            $messages,
        );
        self::assertStringContainsString(
            'path vendor/ua-parser/uap-php/uap-core/test_resources not found',
            $messages,
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testReportsAllReadDirectories(): void
    {
        mkdir('vendor/ua-parser/uap-php/uap-core/tests', recursive: true);
        mkdir('vendor/ua-parser/uap-php/uap-core/test_resources', recursive: true);

        $output = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        $source = $this->createSource();
        $source->setOutput($output);

        self::assertSame([], iterator_to_array($source->getProperties('test ')));

        $messages = $output->fetch();

        self::assertStringContainsString(
            'reading path vendor/ua-parser/uap-php/uap-core/tests',
            $messages,
        );
        self::assertStringContainsString(
            'reading path vendor/ua-parser/uap-php/uap-core/test_resources',
            $messages,
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideClientFiles')]
    public function testClientFiles(string $file): void
    {
        $this->writeFile($file, 'test_cases: [{user_agent_string: test-agent, family: Client}]');

        self::assertSame('Client', $this->readSingleProperty()->getResult()->getBrowser()->getName());
    }

    /**
     * @return iterable<string, array{string}>
     *
     * @throws void
     */
    public static function provideClientFiles(): iterable
    {
        yield 'test_ua' => ['test_ua.yaml'];

        yield 'firefox' => ['../test_resources/firefox_user_agent_strings.yaml'];

        yield 'opera mini' => ['../test_resources/opera_mini_user_agent_strings.yaml'];

        yield 'pgts' => ['../test_resources/pgts_browser_list.yaml'];

        yield 'podcasting' => ['../test_resources/podcasting_user_agent_strings.yaml'];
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
        $this->writeFile('empty.yaml', '');
        $this->writeFile('scalar.yaml', '1');
        $this->writeFile('rows.yaml', 'test_cases: [1, {user_agent_string: ""}]');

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
    public function testNotDetectedNames(): void
    {
        $this->writeFile(
            'test_os.yaml',
            'test_cases: [{user_agent_string: test-agent, family: Other}]',
        );
        $this->writeFile(
            'test_ua.yaml',
            'test_cases: [{user_agent_string: test-agent, family: Other}]',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertNull($result->getOs()->getName());
        self::assertNull($result->getBrowser()->getName());
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new UapCoreSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'ua-parser/uap-core';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/ua-parser/uap-php/uap-core/tests';
    }
}
