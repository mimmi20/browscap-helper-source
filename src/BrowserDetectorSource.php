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

use BrowscapHelper\Source\Entity\OldTestProperties;
use BrowserDetector\Iterator\FilterIterator;
use JsonException;
use Override;
use Ramsey\Uuid\Uuid;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Output\OutputInterface;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UaResult\Browser\Browser;
use UaResult\Device\Architecture;
use UaResult\Device\Device;
use UaResult\Device\Display;
use UaResult\Engine\Engine;
use UaResult\Os\Os;
use UaResult\Result\Result;
use UnexpectedValueException;

use function array_change_key_case;
use function assert;
use function file_exists;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;
use function mb_str_pad;
use function mb_strlen;
use function sprintf;
use function str_replace;

use const CASE_LOWER;
use const JSON_THROW_ON_ERROR;
use const PHP_EOL;
use const STR_PAD_RIGHT;

final class BrowserDetectorSource implements OutputAwareInterface, SourceInterface
{
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'mimmi20/browser-detector';

    private const string PATH = 'vendor/mimmi20/browser-detector/data/tests';

    /** @throws void */
    public function __construct()
    {
        // do nothing
    }

    /** @throws void */
    #[Override]
    public function isReady(string $parentMessage): bool
    {
        if (file_exists(self::PATH)) {
            return true;
        }

        $this->writeln(
            "\r" . '<error>' . $parentMessage . sprintf('- path %s not found', self::PATH) . '</error>',
        );

        return false;
    }

    /**
     * @return iterable<non-empty-string, OldTestProperties>
     *
     * @throws Exception\SourceException
     */
    #[Override]
    public function getProperties(string $parentMessage, int &$messageLength = 0): iterable
    {
        $message = $parentMessage . sprintf('- reading path %s', self::PATH);

        if (mb_strlen($message) > $messageLength) {
            $messageLength = mb_strlen($message);
        }

        $this->write(
            "\r" . '<info>' . mb_str_pad($message, $messageLength, ' ', STR_PAD_RIGHT) . '</info>',
            options: OutputInterface::VERBOSITY_VERBOSE,
        );

        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::PATH));
        } catch (UnexpectedValueException $e) {
            throw new Exception\SourceException($e->getMessage(), 0, $e);
        }

        $files = new FilterIterator($iterator, 'json');

        foreach ($files as $file) {
            $pathName = $file->getPathname();
            $filepath = str_replace('\\', '/', $pathName);
            assert(is_string($filepath));

            $message = $parentMessage . sprintf('- reading file %s', $filepath);

            if (mb_strlen($message) > $messageLength) {
                $messageLength = mb_strlen($message);
            }

            $this->write(
                "\r" . '<info>' . mb_str_pad($message, $messageLength, ' ', STR_PAD_RIGHT) . '</info>',
                options: OutputInterface::VERBOSITY_VERY_VERBOSE,
            );

            $content = file_get_contents($filepath);

            if (in_array($content, [false, '', PHP_EOL], strict: true)) {
                continue;
            }

            try {
                $data = json_decode($content, associative: true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new Exception\SourceException($e->getMessage(), 0, $e);
            }

            if (!is_array($data)) {
                continue;
            }

            foreach ($data as $test) {
                /** @var array{headers: array<non-empty-string, non-empty-string>, device: array{architecture: string|null, deviceName: string|null, marketingName: string|null, manufacturer: string|null, brand: string|null, dualOrientation: bool|null, simCount: int|null, display: array{width: int|null, height: int|null, touch: bool|null, size: float|null, type?: string|null}, type: string|null, ismobile: bool, istv: bool, bits: int|null}, os: array{name: string|null, marketingName: string|null, version: string|null, manufacturer: string|null, bits: int|null}, client: array{name: string|null, version: string|null, manufacturer: string|null, type: string|null, isbot: bool, bits: int|null, modus: string|null}, engine: array{name: string|null, version: string|null, manufacturer: string|null}} $test */
                if (!is_array($test)) {
                    continue;
                }

                if (!is_array($test['headers']) || !isset($test['headers']['user-agent'])) {
                    continue;
                }

                if ($test['headers']['user-agent'] === 'this is a fake ua to trigger the fallback') {
                    continue;
                }

                $uid = Uuid::uuid4()->toString();

                /*
                new Result(
                    headers: $headers,
                    device: new Device(
                        architecture: Architecture::tryFrom($data['device']['architecture'] ?? '')
                        ?? Architecture::unknown,
                        deviceName: $data['device']['deviceName'] ?? null,
                        marketingName: $data['device']['marketingName'] ?? null,
                        manufacturer: $deviceManufacturer,
                        brand: $deviceBrand,
                        type: DeviceType::fromName($data['device']['type'] ?? null),
                        display: new Display(
                            width: $data['device']['display']['width'] ?? null,
                            height: $data['device']['display']['height'] ?? null,
                            touch: $data['device']['display']['touch'] ?? null,
                            size: $data['device']['display']['size'] ?? null,
                        ),
                        dualOrientation: $data['device']['dualOrientation'] ?? null,
                        simCount: $data['device']['simCount'] ?? null,
                        bits: Bits::tryFrom($data['device']['bits'] ?? 0) ?? Bits::unknown,
                        isMobile: $data['device']['ismobile'] ?? null,
                    ),
                    os: new Os(
                        name: $data['os']['name'] ?? null,
                        marketingName: $data['os']['marketingName'] ?? null,
                        manufacturer: $osManufacturer,
                        version: $osVersion,
                        bits: Bits::tryFrom($data['os']['bits'] ?? 0) ?? Bits::unknown,
                    ),
                    browser: new Browser(
                        name: $data['client']['name'] ?? null,
                        manufacturer: $clientManufacturer,
                        version: $clientVersion,
                        type: ClientType::fromName($data['client']['type'] ?? null),
                        bits: Bits::tryFrom($data['client']['bits'] ?? 0) ?? Bits::unknown,
                        modus: $data['client']['modus'] ?? null,
                    ),
                    engine: new Engine(
                        name: $data['engine']['name'] ?? null,
                        manufacturer: $engineManufacturer,
                        version: $engineVersion,
                    ),
                )
                /**/

                yield $uid => new OldTestProperties(
                    headers: array_change_key_case($test['headers'], CASE_LOWER),
                    device: [
                        'architecture' => $test['device']['architecture'],
                        'brand' => $test['device']['brand'],
                        'deviceName' => $test['device']['deviceName'],
                        'display' => [
                            'height' => $test['device']['display']['height'],
                            'size' => $test['device']['display']['size'],
                            'touch' => $test['device']['display']['touch'],
                            'width' => $test['device']['display']['width'],
                        ],
                        'dualOrientation' => $test['device']['dualOrientation'] ?? null,
                        'manufacturer' => $test['device']['manufacturer'],
                        'marketingName' => $test['device']['marketingName'],
                        'simCount' => $test['device']['simCount'] ?? null,
                        'type' => $test['device']['type'],
                        'bits' => $test['device']['bits'] ?? null,
                    ],
                    os: [
                        'bits' => $test['os']['bits'] ?? null,
                        'manufacturer' => $test['os']['manufacturer'],
                        'marketingName' => $test['os']['marketingName'],
                        'name' => $test['os']['name'],
                        'version' => $test['os']['version'] ?? null,
                    ],
                    client: [
                        'bits' => $test['client']['bits'] ?? null,
                        'manufacturer' => $test['client']['manufacturer'] ?? null,
                        'modus' => $test['client']['modus'] ?? null,
                        'name' => $test['client']['name'] ?? null,
                        'type' => $test['client']['type'] ?? null,
                        'version' => $test['client']['version'] ?? null,
                    ],
                    engine: [
                        'manufacturer' => $test['engine']['manufacturer'],
                        'name' => $test['engine']['name'],
                        'version' => $test['engine']['version'],
                    ],
                    file: $filepath,
                    dateFirst: null,
                    dateLast: null,
                    raw: $test,
                    sources: [
                        $this->getName() => [
                            'date-first' => null,
                            'date-last' => null,
                        ],
                    ],
                );
            }
        }
    }
}
