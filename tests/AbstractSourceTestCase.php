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

use BrowscapHelper\Source\Entity\TestProperties;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\OutputAwareInterface;
use BrowscapHelper\Source\SourceInterface;
use FilesystemIterator;
use Override;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

use function assert;
use function chdir;
use function dirname;
use function file_put_contents;
use function getcwd;
use function is_dir;
use function is_string;
use function iterator_to_array;
use function mb_strlen;
use function mkdir;
use function rmdir;
use function sprintf;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * The sources read from paths relative to the working directory, so every test runs inside its own temporary directory.
 */
abstract class AbstractSourceTestCase extends TestCase
{
    private string $previousDir = '';
    private string $workDir     = '';

    /** @throws void */
    #[Override]
    protected function setUp(): void
    {
        $previousDir = getcwd();
        assert(is_string($previousDir));

        $this->previousDir = $previousDir;
        $this->workDir     = sys_get_temp_dir() . '/' . uniqid(
            'browscap-helper-source-',
            more_entropy: true,
        );

        mkdir($this->workDir);
        chdir($this->workDir);
    }

    /** @throws UnexpectedValueException */
    #[Override]
    protected function tearDown(): void
    {
        chdir($this->previousDir);

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->workDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($this->workDir);
    }

    /** @throws ExpectationFailedException */
    public function testName(): void
    {
        static::assertSame($this->getExpectedName(), $this->createSource()->getName());
    }

    /** @throws ExpectationFailedException */
    public function testIsNotReadyIfPathIsMissing(): void
    {
        $output = new BufferedOutput();
        $source = $this->createSource();

        static::assertFalse($source->isReady('test '), 'must not fail without an output');

        $source->setOutput($output);

        static::assertFalse($source->isReady('test '));
        static::assertStringContainsString(
            sprintf('test - path %s not found', $this->getPath()),
            $output->fetch(),
        );
    }

    /** @throws ExpectationFailedException */
    public function testIsReadyIfPathExists(): void
    {
        $this->createPath();

        static::assertTrue($this->createSource()->isReady('test '));
    }

    /** @throws SourceException */
    public function testMissingPath(): void
    {
        $this->expectException(SourceException::class);

        $this->readProperties();
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testEmptyPath(): void
    {
        $this->createPath();

        static::assertSame([], $this->readProperties());
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testProgressMessages(): void
    {
        $this->createPath();

        $output = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        $source = $this->createSource();
        $source->setOutput($output);

        $messageLength = 0;

        iterator_to_array($source->getProperties('test ', $messageLength));

        $message = sprintf('test - reading path %s', $this->getPath());

        static::assertStringContainsString($message, $output->fetch());
        static::assertGreaterThanOrEqual(mb_strlen($message), $messageLength);
    }

    /** @throws void */
    abstract protected function createSource(): OutputAwareInterface & SourceInterface;

    /** @throws void */
    abstract protected function getExpectedName(): string;

    /** @throws void */
    abstract protected function getPath(): string;

    /** @throws void */
    final protected function createPath(): void
    {
        if (is_dir($this->getPath())) {
            return;
        }

        mkdir($this->getPath(), recursive: true);
    }

    /** @throws void */
    final protected function writeFile(string $name, string $content): string
    {
        $file = $this->getPath() . '/' . $name;

        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), recursive: true);
        }

        file_put_contents($file, $content);

        return $file;
    }

    /**
     * @return list<TestProperties>
     *
     * @throws SourceException
     */
    final protected function readProperties(): array
    {
        return iterator_to_array($this->createSource()->getProperties('test '), preserve_keys: false);
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    final protected function readSingleProperty(): TestProperties
    {
        $properties = $this->readProperties();

        static::assertCount(1, $properties);
        static::assertArrayHasKey(0, $properties);
        static::assertSame($this->getExpectedName(), $properties[0]->getSourceName());
        static::assertArrayHasKey(
            $this->getExpectedName(),
            $properties[0]->getTestData()->getSources(),
        );

        static::assertSame(
            $properties[0]->getTestData()->getHeaders(),
            $properties[0]->getResult()->getHeaders(),
        );

        return $properties[0];
    }
}
