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
use UaBits\Bits;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UnexpectedValueException;

use function array_key_exists;
use function assert;
use function file_exists;
use function is_array;
use function is_string;
use function mb_str_pad;
use function mb_strlen;
use function mb_trim;
use function sprintf;
use function str_replace;

use const STR_PAD_RIGHT;

final class WootheeSource implements OutputAwareInterface, SourceInterface
{
    use CreateResultTrait;
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'woothee/woothee-testset';

    private const string PATH = 'vendor/woothee/woothee-testset/testsets';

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

        $files = new FilterIterator($iterator, 'yaml');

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

            try {
                $data = Yaml::parseFile($filepath);
            } catch (ParseException $e) {
                throw new Exception\SourceException($e->getMessage(), 0, $e);
            }

            if (!is_array($data)) {
                continue;
            }

            foreach ($data as $row) {
                if (!is_array($row)) {
                    continue;
                }

                if (!array_key_exists('target', $row) || empty($row['target'])) {
                    continue;
                }

                $agent = mb_trim((string) $row['target']);

                if ($agent === '') {
                    continue;
                }

                $uid = Uuid::uuid4()->toString();

                $headers = ['user-agent' => $agent];

                // for mobile phones the version is the model of the device, but transcoders are no devices
                $isMobilePhone = ($row['category'] ?? null) === 'mobilephone';
                $deviceName    = $isMobilePhone && ($row['name'] ?? null) !== 'Mobile Transcoder'
                    ? $row['version'] ?? null
                    : null;

                yield $uid => new TestProperties(
                    result: $this->createResult(
                        headers: $headers,
                        device: [
                            'architecture' => Architecture::unknown,
                            'brand' => null,
                            'deviceName' => $deviceName === 'UNKNOWN' ? null : $deviceName,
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
                            'type' => $this->mapDeviceType(
                                $row['category'] ?? null,
                                $row['os'] ?? null,
                            ),
                            'bits' => Bits::unknown,
                            'ismobile' => null,
                        ],
                        os: [
                            'bits' => Bits::unknown,
                            'manufacturer' => null,
                            'marketingName' => null,
                            'name' => isset($row['os']) && $row['os'] !== 'UNKNOWN' ? $row['os'] : null,
                            'version' => $this->createVersion($row['os_version'] ?? null),
                        ],
                        client: [
                            'bits' => Bits::unknown,
                            'manufacturer' => null,
                            'modus' => null,
                            'name' => isset($row['name']) && $row['name'] !== 'UNKNOWN' ? $row['name'] : null,
                            'type' => ClientType::fromName($row['category'] ?? null),
                            'version' => $this->createVersion(
                                $isMobilePhone ? null : $row['version'] ?? null,
                            ),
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
                    file: $filepath,
                    raw: $row,
                    sourceName: $this->getName(),
                );
            }
        }
    }

    /** @throws void */
    private function mapDeviceType(string | null $category, string | null $os): DeviceType
    {
        return match ($category) {
            'crawler' => DeviceType::Unknown,
            // the kind of the appliance is only visible in the name of the platform
            'appliance' => match ($os) {
                'DigitalTV' => DeviceType::Tv,
                'Nintendo 3DS', 'Nintendo DSi', 'PlayStation Portable', 'PlayStation Vita' => DeviceType::MobileConsole,
                'Nintendo Wii', 'Nintendo Wii U', 'PlayStation 3', 'PlayStation 4', 'Xbox 360', 'Xbox One' => DeviceType::Console,
                default => DeviceType::Unknown,
            },
            default => DeviceType::fromName($category),
        };
    }
}
