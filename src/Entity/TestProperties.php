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

namespace BrowscapHelper\Source\Entity;

use UaResult\Result\Result;

final readonly class TestProperties
{
    /**
     * @param non-empty-string $sourceName
     *
     * @throws void
     */
    public function __construct(
        private Result $result,
        private TestData $testData,
        private string | null $file,
        private mixed $raw,
        private string $sourceName,
    ) {
        // nothing to do
    }

    /**
     * @throws void
     *
     * @api
     */
    public function getResult(): Result
    {
        return $this->result;
    }

    /**
     * @throws void
     *
     * @api
     */
    public function getTestData(): TestData
    {
        return $this->testData;
    }

    /**
     * @throws void
     *
     * @api
     */
    public function getFile(): string | null
    {
        return $this->file;
    }

    /**
     * @throws void
     *
     * @api
     */
    public function getRaw(): mixed
    {
        return $this->raw;
    }

    /**
     * @return non-empty-string
     *
     * @throws void
     *
     * @api
     */
    public function getSourceName(): string
    {
        return $this->sourceName;
    }

    /**
     * @param non-empty-string $sourceName
     *
     * @throws void
     *
     * @api
     */
    public function withSourceName(string $sourceName): self
    {
        return clone ($this, ['sourceName' => $sourceName]);
    }

    /**
     * @throws void
     *
     * @api
     */
    public function withTestData(TestData $testData): self
    {
        return clone ($this, ['testData' => $testData]);
    }
}
