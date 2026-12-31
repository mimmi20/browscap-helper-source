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
use BrowscapHelper\Source\PdoSource;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

use function iterator_to_array;

#[CoversClass(className: PdoSource::class)]
final class PdoSourceTest extends TestCase
{
    /** @throws ExpectationFailedException */
    public function testNameAndReady(): void
    {
        $source = new PdoSource(self::createStub(PDO::class), 'db');

        self::assertSame('pdo-source(db)', $source->getName());
        self::assertTrue($source->isReady('test '));
    }

    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testProperties(): void
    {
        $row = ['headers' => '{"User-Agent": "test-agent", "X-Empty": "", "0": "a"}', 'date' => '2020-01-01'];

        $statement = self::createStub(PDOStatement::class);
        $statement->method('fetch')->willReturn(
            ['headers' => null, 'date' => ''],
            ['headers' => ' ', 'date' => ''],
            ['headers' => '1', 'date' => ''],
            ['headers' => '{}', 'date' => ''],
            $row,
            ['headers' => '{"user-agent": "no-date"}', 'date' => ''],
            false,
        );

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $output = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        $source = new PdoSource($pdo, 'db');
        $source->setOutput($output);

        $properties = iterator_to_array($source->getProperties('test '), preserve_keys: false);

        self::assertCount(2, $properties);
        self::assertSame(['user-agent' => 'test-agent'], $properties[0]->getResult()->getHeaders());
        self::assertSame('2020-01-01', $properties[0]->getTestData()->getDateFirst()?->format('Y-m-d'));
        self::assertSame('2020-01-01', $properties[0]->getTestData()->getDateLast()?->format('Y-m-d'));
        self::assertSame($row, $properties[0]->getRaw());
        self::assertNull($properties[0]->getFile());
        self::assertSame('pdo-source(db)', $properties[0]->getSourceName());
        self::assertSame(
            ['pdo-source(db)' => ['date-first' => '2020-01-01', 'date-last' => '2020-01-01']],
            $properties[0]->getTestData()->getSources(),
        );
        self::assertNull($properties[1]->getTestData()->getDateFirst());
        self::assertNull($properties[1]->getTestData()->getDateLast());
        self::assertStringContainsString('test - reading database db', $output->fetch());
    }

    /** @throws SourceException */
    public function testInvalidHeaders(): void
    {
        $statement = self::createStub(PDOStatement::class);
        $statement->method('fetch')->willReturn(['headers' => '{', 'date' => '']);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $this->expectException(SourceException::class);

        iterator_to_array((new PdoSource($pdo))->getProperties('test '));
    }

    /** @throws SourceException */
    public function testPrepareFails(): void
    {
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willThrowException(new PDOException('prepare failed'));

        $this->expectException(SourceException::class);
        $this->expectExceptionMessageIs('prepare failed');

        iterator_to_array((new PdoSource($pdo))->getProperties('test '));
    }

    /** @throws SourceException */
    public function testExecuteFails(): void
    {
        $statement = self::createStub(PDOStatement::class);
        $statement->method('execute')->willThrowException(new PDOException('execute failed'));

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $this->expectException(SourceException::class);
        $this->expectExceptionMessageIs('execute failed');

        iterator_to_array((new PdoSource($pdo))->getProperties('test '));
    }

    /** @throws SourceException */
    public function testFetchFails(): void
    {
        $statement = self::createStub(PDOStatement::class);
        $statement->method('fetch')->willThrowException(new PDOException('fetch failed'));

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        $this->expectException(SourceException::class);
        $this->expectExceptionMessageIs('fetch failed');

        iterator_to_array((new PdoSource($pdo))->getProperties('test '));
    }
}
