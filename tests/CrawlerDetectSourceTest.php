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

use BrowscapHelper\Source\CrawlerDetectSource;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use UaBrowserType\Type;

#[CoversClass(className: CrawlerDetectSource::class)]
final class CrawlerDetectSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testCrawler(): void
    {
        $file     = $this->writeFile('data/user_agent/crawlers.txt', "bot-agent\n\n");
        $property = $this->readSingleProperty();

        self::assertSame(['user-agent' => 'bot-agent'], $property->getResult()->getHeaders());
        self::assertSame(Type::Crawler, $property->getResult()->getBrowser()->getType());
        self::assertSame('bot-agent', $property->getRaw());
        self::assertSame($file, $property->getFile());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testDeviceWithClientHint(): void
    {
        $this->writeFile('data/sec_ch_ua/devices.txt', "\"Chromium\";v=\"128\"\n0\n");

        $result = $this->readSingleProperty()->getResult();

        self::assertSame(['sec-ch-ua' => '"Chromium";v="128"'], $result->getHeaders());
        self::assertSame(Type::Unknown, $result->getBrowser()->getType());
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new CrawlerDetectSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'jaybizzle/crawler-detect';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/jaybizzle/crawler-detect/tests';
    }
}
