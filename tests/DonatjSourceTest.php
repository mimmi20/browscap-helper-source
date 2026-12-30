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

use BrowscapHelper\Source\DonatjSource;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use UaBrowserType\Type;
use UnexpectedValueException;

#[CoversClass(className: DonatjSource::class)]
final class DonatjSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $this->writeFile(
            'user_agents.json',
            '{" test-agent ": {"platform": "Linux", "browser": "Firefox", "version": "9.1"}, "1": {}, "a": 1, " ": {}}',
        );

        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Linux', $result->getOs()->getName());
        self::assertSame('Firefox', $result->getBrowser()->getName());
        self::assertSame('9.1.0', $result->getBrowser()->getVersion()->getVersion());
    }

    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testUnknownValues(): void
    {
        $this->writeFile(
            'user_agents.json',
            '{"x": {"platform": null, "browser": null, "version": null}}',
        );

        $result = $this->readSingleProperty()->getResult();

        self::assertNull($result->getOs()->getName());
        self::assertNull($result->getBrowser()->getName());
        self::assertNull($result->getBrowser()->getVersion()->getVersion());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('empty.json', '');
        $this->writeFile('scalar.json', '1');

        self::assertSame([], $this->readProperties());
    }

    /** @throws SourceException */
    public function testInvalidContent(): void
    {
        $this->writeFile('a.json', '{');

        $this->expectException(SourceException::class);

        $this->readProperties();
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideClasses')]
    public function testClientType(string $class, Type $expected): void
    {
        $this->writeFile(
            'a.json',
            '{"test-agent": {"platform": null, "browser": "x", "version": null' . $class . '}}',
        );

        self::assertSame($expected, $this->readSingleProperty()->getResult()->getBrowser()->getType());
    }

    /**
     * @return iterable<string, array{string, Type}>
     *
     * @throws void
     */
    public static function provideClasses(): iterable
    {
        yield 'no class' => ['', Type::Browser];

        yield 'bot' => [', "class": ["Bots"]', Type::Bot];

        yield 'bot in both lists' => [', "class": ["Bots", "Browsers"]', Type::Bot];

        yield 'browser' => [', "class": ["Browsers"]', Type::Browser];

        yield 'in no list' => [', "class": []', Type::Unknown];
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testRawData(): void
    {
        $this->writeFile(
            'a.json',
            '{"test-agent": {"platform": "Linux", "browser": "curl", "version": "7.1", "class": ["Bots"]}}',
        );

        self::assertSame(
            ['platform' => 'Linux', 'browser' => 'curl', 'version' => '7.1', 'class' => ['Bots']],
            $this->readSingleProperty()->getRaw(),
        );
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new DonatjSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'donatj/phpuseragentparser';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/donatj/phpuseragentparser/tests';
    }
}
