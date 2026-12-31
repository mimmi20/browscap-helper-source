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

use BrowscapHelper\Source\Entity\TestData;
use BrowscapHelper\Source\Entity\TestProperties;
use BrowscapHelper\Source\Exception\SourceException;
use BrowserDetector\Iterator\FilterIterator;
use BrowserDetector\Version\NullVersion;
use Override;
use Ramsey\Uuid\Uuid;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use UaArchitecture\Architecture;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UnexpectedValueException;

use function array_key_exists;
use function assert;
use function basename;
use function dirname;
use function file_exists;
use function in_array;
use function is_array;
use function is_string;
use function mb_str_pad;
use function mb_strlen;
use function sprintf;
use function str_replace;

use const STR_PAD_RIGHT;

final class EndorphinSource implements OutputAwareInterface, SourceInterface
{
    use CreateResultTrait;
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'endorphin-studio/browser-detector';

    private const string PATH = 'vendor/endorphin-studio/browser-detector-tests-data/data';

    /** the devices are named after the product or after the manufacturer, these names are manufacturers */
    private const array MANUFACTURERS = [
        'AOPEN',
        'Asus',
        'Huawei',
        'MegaFon',
        'Oppo',
        'Rikomagic',
        'Roku',
        'Samsung',
        'Sony',
        'Sony Ericsson',
        'Toshiba',
        'Vivo',
        'Xiaomi',
        'ZTE',
    ];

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
     * @return iterable<non-empty-string, TestProperties>
     *
     * @throws SourceException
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

        $agents = [];
        $paths  = [];

        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::PATH));
        } catch (UnexpectedValueException $e) {
            throw new SourceException($e->getMessage(), 0, $e);
        }

        $files = new FilterIterator($iterator, 'yaml');

        foreach ($files as $file) {
            $filepath = $file->getPathname();
            $filepath = str_replace('\\', '/', $filepath);
            assert(is_string($filepath));

            $message = $parentMessage . sprintf('- reading file %s', $filepath);

            if (mb_strlen($message) > $messageLength) {
                $messageLength = mb_strlen($message);
            }

            $this->write(
                "\r" . '<info>' . mb_str_pad($message, $messageLength, ' ', STR_PAD_RIGHT) . '</info>',
                newline: false,
                options: OutputInterface::VERBOSITY_VERY_VERBOSE,
            );

            try {
                $provider = Yaml::parseFile($filepath);
            } catch (ParseException $e) {
                throw new SourceException($e->getMessage(), 0, $e);
            }

            if (
                !is_array($provider)
                || !array_key_exists('checkList', $provider)
                || !is_array($provider['checkList'])
            ) {
                continue;
            }

            $type      = basename(dirname($filepath));
            $checkList = $provider['checkList'];

            $isUsable = match ($type) {
                'browser', 'device', 'os' => isset($checkList['name']),
                'robot' => isset($checkList['name']) || isset($checkList['owner']),
                'model' => isset($checkList['model']),
                default => false,
            };

            if (!$isUsable) {
                continue;
            }

            foreach ($provider['uaList'] as $ua) {
                $agent = (string) $ua;

                $agents[$agent][$type] = $checkList;
                $paths[$agent]       ??= $filepath;
            }
        }

        foreach ($agents as $agent => $raw) {
            $uid = Uuid::uuid4()->toString();

            // numeric keys are converted to integers by PHP
            $headers = ['user-agent' => $agent];

            $device = $raw['device'] ?? [];
            $os     = $raw['os'] ?? [];
            $robot  = $raw['robot'] ?? null;
            $client = $robot ?? $raw['browser'] ?? [];

            $deviceName = $device['name'] ?? null;
            $brand      = null;

            if (in_array($deviceName, self::MANUFACTURERS, strict: true)) {
                $brand      = $deviceName;
                $deviceName = null;
            }

            yield $uid => new TestProperties(
                result: $this->createResult(
                    headers: $headers,
                    device: [
                        'architecture' => Architecture::unknown,
                        'brand' => $brand,
                        'deviceName' => $raw['model']['model'] ?? $device['model'] ?? $deviceName,
                        'display' => [
                            'height' => null,
                            'size' => null,
                            'touch' => null,
                            'width' => null,
                        ],
                        'dualOrientation' => null,
                        'manufacturer' => null,
                        'marketingName' => null,
                        'simCount' => null,
                        'type' => $this->mapDeviceType($device['type'] ?? null),
                        'bits' => Bits::unknown,
                        'ismobile' => null,
                    ],
                    os: [
                        'bits' => Bits::unknown,
                        'manufacturer' => null,
                        'marketingName' => null,
                        'name' => $os['name'] ?? null,
                        'version' => $this->createVersion($os['version'] ?? null),
                    ],
                    client: [
                        'bits' => Bits::unknown,
                        'manufacturer' => $robot['owner'] ?? null,
                        'modus' => null,
                        'name' => $client['name'] ?? null,
                        'type' => match (true) {
                            $robot !== null => $this->mapRobotType($robot['type'] ?? null),
                            isset($raw['browser']) => ClientType::Browser,
                            default => ClientType::Unknown,
                        },
                        'version' => new NullVersion(),
                    ],
                    engine: [
                        'manufacturer' => null,
                        'name' => null,
                        'version' => new NullVersion(),
                    ],
                ),
                testData: new TestData(
                    headers: $headers,
                    sources: [
                        $this->getName() => [
                            'date-first' => null,
                            'date-last' => null,
                        ],
                    ],
                ),
                file: $paths[$agent] ?? null,
                raw: $raw,
                sourceName: $this->getName(),
            );
        }
    }

    /** @throws void */
    private function mapDeviceType(string | null $type): DeviceType
    {
        return match ($type) {
            'mobile' => DeviceType::MobileDevice,
            'e-reader' => DeviceType::EbookReader,
            'player' => DeviceType::MediaPlayer,
            default => DeviceType::Unknown,
        };
    }

    /** @throws void */
    private function mapRobotType(string | null $type): ClientType
    {
        return match ($type) {
            'Search Engine' => ClientType::SearchEngine,
            'Site Monitor' => ClientType::SiteMonitor,
            'RSS Reader' => ClientType::FeedReader,
            default => ClientType::Bot,
        };
    }
}
