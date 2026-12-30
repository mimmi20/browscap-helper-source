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

use BrowscapHelper\Source\CollectionSource;
use BrowscapHelper\Source\Exception\SourceException;
use BrowscapHelper\Source\JsonFileSource;
use BrowscapHelper\Source\TxtFileSource;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_map;
use function file_put_contents;
use function iterator_to_array;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

#[CoversClass(className: CollectionSource::class)]
final class CollectionSourceTest extends TestCase
{
    private string $dir = '';

    /** @throws void */
    #[Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('browscap-helper-source-', more_entropy: true);

        mkdir($this->dir);
        file_put_contents($this->dir . '/a.json', '[{"user-agent": "json-agent"}]');
        file_put_contents($this->dir . '/a.txt', 'txt-agent');
    }

    /** @throws void */
    #[Override]
    protected function tearDown(): void
    {
        unlink($this->dir . '/a.json');
        unlink($this->dir . '/a.txt');
        rmdir($this->dir);
    }

    /** @throws ExpectationFailedException */
    public function testNameAndReady(): void
    {
        self::assertSame('collection', (new CollectionSource())->getName());
        self::assertFalse((new CollectionSource())->isReady('test '));
        self::assertTrue((new CollectionSource(new TxtFileSource($this->dir)))->isReady('test '));
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testPropertiesKeepTheNameOfTheirSource(): void
    {
        $properties = iterator_to_array(
            $this->createCollection()->getProperties('test '),
            preserve_keys: false,
        );

        self::assertCount(2, $properties);
        self::assertSame('json-files', $properties[0]->getSourceName());
        self::assertSame('txt-files', $properties[1]->getSourceName());
    }

    /**
     * @throws LogicException
     * @throws RuntimeException
     * @throws ExpectationFailedException
     */
    public function testHeaders(): void
    {
        $headers = iterator_to_array(
            $this->createCollection()->getHeaders('test '),
            preserve_keys: false,
        );

        self::assertSame(
            ['json-agent', 'txt-agent'],
            array_map(static fn (array $header): string => $header['user-agent'] ?? '', $headers),
        );
    }

    /** @throws void */
    private function createCollection(): CollectionSource
    {
        return new CollectionSource(new JsonFileSource($this->dir), new TxtFileSource($this->dir));
    }
}
