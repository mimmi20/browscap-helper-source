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

use DateTimeImmutable;
use ValueError;

use function array_key_exists;
use function is_string;

final readonly class TestData
{
    /**
     * @param array<non-empty-string, non-empty-string>                                                           $headers
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $sources
     *
     * @throws void
     */
    public function __construct(private array $headers, private array $sources)
    {
        // nothing to do
    }

    /**
     * @return array<non-empty-string, non-empty-string>
     *
     * @throws void
     *
     * @api
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Returns the lowest first date of all sources
     *
     * @throws void
     *
     * @api
     */
    public function getDateFirst(): DateTimeImmutable | null
    {
        $dateFirst = null;

        foreach ($this->sources as $sourceDates) {
            $date = $this->parseDate($sourceDates['date-first'] ?? null);

            if (
                $date instanceof DateTimeImmutable
                && (
                    !$dateFirst instanceof DateTimeImmutable
                    || $date < $dateFirst
                )
            ) {
                $dateFirst = $date;
            }
        }

        return $dateFirst;
    }

    /**
     * Returns the highest last date of all sources
     *
     * @throws void
     *
     * @api
     */
    public function getDateLast(): DateTimeImmutable | null
    {
        $dateLast = null;

        foreach ($this->sources as $sourceDates) {
            $date = $this->parseDate($sourceDates['date-last'] ?? null);

            if (
                $date instanceof DateTimeImmutable
                && (
                    !$dateLast instanceof DateTimeImmutable
                    || $date > $dateLast
                )
            ) {
                $dateLast = $date;
            }
        }

        return $dateLast;
    }

    /**
     * @return array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}>
     *
     * @throws void
     *
     * @api
     */
    public function getSources(): array
    {
        return $this->sources;
    }

    /**
     * Adds sources, for already known sources the range of the dates is extended
     *
     * @param array<non-empty-string, array{date-first: non-empty-string|null, date-last: non-empty-string|null}> $sources
     *
     * @throws void
     *
     * @api
     */
    public function withSources(array $sources): self
    {
        $newSources = $this->sources;

        foreach ($sources as $sourceName => $sourceDates) {
            if (!array_key_exists($sourceName, $newSources)) {
                $newSources[$sourceName] = $sourceDates;

                continue;
            }

            $dateNewFirst = $this->parseDate($sourceDates['date-first'] ?? null);
            $dateOldFirst = $this->parseDate($newSources[$sourceName]['date-first'] ?? null);

            if (
                $dateNewFirst instanceof DateTimeImmutable
                && (
                    !$dateOldFirst instanceof DateTimeImmutable
                    || $dateNewFirst < $dateOldFirst
                )
            ) {
                $newSources[$sourceName]['date-first'] = $dateNewFirst->format('Y-m-d');
            }

            $dateNewLast = $this->parseDate($sourceDates['date-last'] ?? null);
            $dateOldLast = $this->parseDate($newSources[$sourceName]['date-last'] ?? null);

            if (
                $dateNewLast instanceof DateTimeImmutable
                && (
                    !$dateOldLast instanceof DateTimeImmutable
                    || $dateNewLast > $dateOldLast
                )
            ) {
                $newSources[$sourceName]['date-last'] = $dateNewLast->format('Y-m-d');
            }
        }

        return clone ($this, ['sources' => $newSources]);
    }

    /** @throws void */
    private function parseDate(mixed $date): DateTimeImmutable | null
    {
        if (!is_string($date)) {
            return null;
        }

        try {
            $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        } catch (ValueError) {
            return null;
        }

        // impossible dates like "0000-00-00" or "2020-02-31" are not rejected, but moved to another day
        if ($dateTime === false || $dateTime->format('Y-m-d') !== $date) {
            return null;
        }

        return $dateTime;
    }
}
