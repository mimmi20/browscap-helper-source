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

use BrowscapHelper\Source\CbschuldSource;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use UnexpectedValueException;

#[CoversClass(className: CbschuldSource::class)]
final class CbschuldSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $file     = $this->writeFile('list.txt', "test-agent\tx\tChrome\t12.3\ty\tWindows\tz\n\n");
        $property = $this->readSingleProperty();
        $result   = $property->getResult();

        self::assertSame(['user-agent' => 'test-agent'], $result->getHeaders());
        self::assertSame('Chrome', $result->getBrowser()->getName());
        self::assertSame('12.3.0', $result->getBrowser()->getVersion()->getVersion());
        self::assertSame('Windows', $result->getOs()->getName());
        self::assertSame($file, $property->getFile());
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new CbschuldSource();
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'cbschuld/browser.php';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'vendor/cbschuld/browser.php/tests/lists';
    }
}
