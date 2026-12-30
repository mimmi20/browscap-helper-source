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

namespace BrowscapHelper\Source;

use BrowserDetector\Version\Exception\NotNumericException;
use BrowserDetector\Version\NullVersion;
use BrowserDetector\Version\VersionBuilder;
use BrowserDetector\Version\VersionInterface;
use UaBrowserType\Type as ClientType;
use UaData\CompanyInterface;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UaResult\Browser\Browser;
use UaResult\Company\Company;
use UaResult\Device\Architecture;
use UaResult\Device\Device;
use UaResult\Device\Display;
use UaResult\Engine\Engine;
use UaResult\Os\Os;
use UaResult\Result\Result;

use function in_array;

trait CreateResultTrait
{
    /**
     * @param array<non-empty-string, non-empty-string>                                                                                                                                                                                                                                                                                                                                                            $headers
     * @param array{architecture: string|null, deviceName: float|int|string|null, marketingName: float|int|string|null, manufacturer: float|int|string|null, brand: float|int|string|null, dualOrientation: bool|null, simCount: int|null, display: array{width: int|null, height: int|null, touch: bool|null, size: float|int|null, type?: string|null}, type: string|null, bits: int|null, ismobile?: bool|null} $device
     * @param array{name: float|int|string|null, marketingName: float|int|string|null, version: float|int|string|null, manufacturer: float|int|string|null, bits: int|null}                                                                                                                                                                                                                                        $os
     * @param array{name: float|int|string|null, version: float|int|string|null, manufacturer: float|int|string|null, type: string|null, bits: int|null, modus: string|null}                                                                                                                                                                                                                                       $client
     * @param array{name: float|int|string|null, version: float|int|string|null, manufacturer: float|int|string|null}                                                                                                                                                                                                                                                                                              $engine
     *
     * @throws void
     */
    private function createResult(array $headers, array $device, array $os, array $client, array $engine): Result
    {
        return new Result(
            headers: $headers,
            device: new Device(
                architecture: Architecture::tryFrom(
                    $device['architecture'] ?? '',
                ) ?? Architecture::unknown,
                deviceName: $this->toStringOrNull($device['deviceName']),
                marketingName: $this->toStringOrNull($device['marketingName']),
                manufacturer: $this->createCompany($device['manufacturer']),
                brand: $this->createCompany($device['brand']),
                type: DeviceType::fromName($device['type']),
                display: new Display(
                    width: $device['display']['width'],
                    height: $device['display']['height'],
                    touch: $device['display']['touch'],
                    size: $device['display']['size'],
                ),
                dualOrientation: $device['dualOrientation'],
                simCount: $device['simCount'],
                bits: Bits::tryFrom($device['bits'] ?? 0) ?? Bits::unknown,
                isMobile: $device['ismobile'] ?? null,
            ),
            os: new Os(
                name: $this->toStringOrNull($os['name']),
                marketingName: $this->toStringOrNull($os['marketingName']),
                manufacturer: $this->createCompany($os['manufacturer']),
                version: $this->createVersion($os['version']),
                bits: Bits::tryFrom($os['bits'] ?? 0) ?? Bits::unknown,
            ),
            browser: new Browser(
                name: $this->toStringOrNull($client['name']),
                manufacturer: $this->createCompany($client['manufacturer']),
                version: $this->createVersion($client['version']),
                type: ClientType::fromName($client['type']),
                bits: Bits::tryFrom($client['bits'] ?? 0) ?? Bits::unknown,
                modus: $client['modus'],
            ),
            engine: new Engine(
                name: $this->toStringOrNull($engine['name']),
                manufacturer: $this->createCompany($engine['manufacturer']),
                version: $this->createVersion($engine['version']),
            ),
        );
    }

    /** @throws void */
    private function createCompany(float | int | string | null $name): CompanyInterface
    {
        $name = $this->toStringOrNull($name);

        if (in_array($name, [null, '', 'unknown'], strict: true)) {
            return new Company(type: 'unknown', name: null, brandname: null);
        }

        return new Company(type: $name, name: $name, brandname: $name);
    }

    /** @throws void */
    private function createVersion(float | int | string | null $version): VersionInterface
    {
        if ($version === null || $version === '') {
            return new NullVersion();
        }

        // versions which do not start with a number, like "XP" or "NT 6.1", are left empty on purpose,
        // the raw data still contains them
        try {
            return (new VersionBuilder())->set((string) $version);
        } catch (NotNumericException) {
            return new NullVersion();
        }
    }

    /**
     * Unquoted numeric names in YAML or JSON files, like the model "8110", are read as numbers
     *
     * @throws void
     */
    private function toStringOrNull(float | int | string | null $value): string | null
    {
        return $value === null ? null : (string) $value;
    }
}
