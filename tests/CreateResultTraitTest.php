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

use BrowscapHelper\Source\CreateResultTrait;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use UaResult\Result\Result;
use UnexpectedValueException;

#[CoversTrait(traitName: CreateResultTrait::class)]
final class CreateResultTraitTest extends TestCase
{
    use CreateResultTrait;

    /**
     * @throws UnexpectedValueException
     * @throws ExpectationFailedException
     */
    #[DataProvider(methodName: 'provideVersions')]
    public function testVersion(float | int | string | null $version, string | null $expected): void
    {
        $result = $this->createResultWith(
            version: $version,
            company: null,
            bits: null,
            architecture: null,
        );

        self::assertSame($expected, $result->getBrowser()->getVersion()->getVersion());
        self::assertSame($expected, $result->getOs()->getVersion()->getVersion());
        self::assertSame($expected, $result->getEngine()->getVersion()->getVersion());
    }

    /**
     * @return iterable<string, array{float|int|string|null, string|null}>
     *
     * @throws void
     */
    public static function provideVersions(): iterable
    {
        yield 'null' => [null, null];

        yield 'empty' => ['', null];

        yield 'not numeric' => ['XP', null];

        yield 'int' => [11, '11.0.0'];

        yield 'float' => [11.5, '11.5.0'];

        yield 'string' => ['1.2.3.4', '1.2.3.4'];
    }

    /** @throws ExpectationFailedException */
    #[DataProvider(methodName: 'provideCompanies')]
    public function testCompany(string | null $company, string $key, string | null $name): void
    {
        $brand = $this->createResultWith(
            version: null,
            company: $company,
            bits: null,
            architecture: null,
        )
            ->getDevice()
            ->getBrand();

        self::assertSame($key, $brand->getKey());
        self::assertSame($name, $brand->getName());
        self::assertSame($name, $brand->getBrandname());
    }

    /**
     * @return iterable<string, array{string|null, string, string|null}>
     *
     * @throws void
     */
    public static function provideCompanies(): iterable
    {
        yield 'null' => [null, 'unknown', null];

        yield 'empty' => ['', 'unknown', null];

        yield 'unknown' => ['unknown', 'unknown', null];

        yield 'known' => ['google', 'google', 'google'];
    }

    /** @throws ExpectationFailedException */
    public function testUnsupportedEnumValuesAreUnknown(): void
    {
        $device = $this->createResultWith(version: null, company: null, bits: 7, architecture: 'mips')
            ->getDevice()
            ->toArray();

        self::assertSame(0, $device['bits']);
        self::assertSame('', $device['architecture']);
    }

    /** @throws void */
    private function createResultWith(
        float | int | string | null $version,
        string | null $company,
        int | null $bits,
        string | null $architecture,
    ): Result {
        return $this->createResult(
            headers: ['user-agent' => 'test-agent'],
            device: [
                'architecture' => $architecture,
                'deviceName' => null,
                'marketingName' => null,
                'manufacturer' => $company,
                'brand' => $company,
                'dualOrientation' => null,
                'simCount' => null,
                'display' => ['width' => null, 'height' => null, 'touch' => null, 'size' => null],
                'type' => null,
                'bits' => $bits,
            ],
            os: ['name' => null, 'marketingName' => null, 'version' => $version, 'manufacturer' => $company, 'bits' => $bits],
            client: [
                'name' => null,
                'version' => $version,
                'manufacturer' => $company,
                'type' => null,
                'bits' => $bits,
                'modus' => null,
            ],
            engine: ['name' => null, 'version' => $version, 'manufacturer' => $company],
        );
    }
}
