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
use BrowscapHelper\Source\GetUserAgentsTrait;
use BrowscapHelper\Source\JsonFileSource;
use Override;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\ExpectationFailedException;

use function iterator_to_array;

#[CoversTrait(traitName: GetUserAgentsTrait::class)]
final class GetUserAgentsTraitTest extends AbstractSourceTestCase
{
    /**
     * @throws SourceException
     * @throws ExpectationFailedException
     */
    public function testHeadersAreTakenFromTheResult(): void
    {
        $this->writeFile(
            'a.json',
            '[{"user-agent": "a"}, {"headers": {"user-agent": "b", "sec-ch-ua": "c"}}]',
        );

        $headers = iterator_to_array($this->createSource()->getHeaders('test '));

        self::assertCount(2, $headers);
        self::assertContains(['user-agent' => 'a'], $headers);
        self::assertContains(['user-agent' => 'b', 'sec-ch-ua' => 'c'], $headers);
    }

    /** @throws void */
    #[Override]
    protected function createSource(): JsonFileSource
    {
        return new JsonFileSource($this->getPath());
    }

    /** @throws void */
    #[Override]
    protected function getExpectedName(): string
    {
        return 'json-files';
    }

    /** @throws void */
    #[Override]
    protected function getPath(): string
    {
        return 'data';
    }
}
