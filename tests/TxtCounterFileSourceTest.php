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
use BrowscapHelper\Source\TxtCounterFileSource;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Console\Output\BufferedOutput;

use function chmod;
use function is_readable;
use function iterator_to_array;

#[CoversClass(className: TxtCounterFileSource::class)]
final class TxtCounterFileSourceTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $file     = $this->writeFile('a.ctxt', "3 test agent\n\n");
        $property = $this->readSingleProperty();

        self::assertSame(['user-agent' => 'test agent'], $property->getResult()->getHeaders());
        self::assertSame($file, $property->getFile());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testUnreadableFile(): void
    {
        $file = $this->writeFile('a.ctxt', '3 test agent');
        chmod($file, 0o000);

        if (is_readable($file)) {
            self::markTestSkipped('the current user is allowed to read every file');
        }

        $output = new BufferedOutput();
        $source = $this->createSource();
        $source->setOutput($output);

        self::assertSame([], iterator_to_array($source->getProperties('test ')));
        self::assertStringContainsString(
            'reading file ' . $file . ' caused an error',
            $output->fetch(),
        );
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testSkipsUnusableContent(): void
    {
        $this->writeFile('a.ctxt', 'only-counter');

        self::assertSame([], $this->readProperties());
    }

    /** @throws void */
    #[Override]
    protected function createSource(): OutputAwareInterface & SourceInterface
    {
        return new TxtCounterFileSource($this->getPath());
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'ctxt-files';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'data';
    }
}
