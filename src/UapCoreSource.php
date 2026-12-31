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

use AppendIterator;
use BrowscapHelper\Source\Entity\TestData;
use BrowscapHelper\Source\Entity\TestProperties;
use BrowscapHelper\Source\Exception\SourceException;
use BrowserDetector\Iterator\FilterIterator;
use BrowserDetector\Version\NullVersion;
use Override;
use Ramsey\Uuid\Uuid;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use UaArchitecture\Architecture;
use UaBits\Bits;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UnexpectedValueException;

use function addcslashes;
use function array_change_key_case;
use function array_key_exists;
use function assert;
use function file_exists;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_iterable;
use function is_scalar;
use function is_string;
use function mb_str_pad;
use function mb_strlen;
use function preg_match;
use function sprintf;
use function str_replace;

use const CASE_LOWER;
use const PHP_EOL;
use const STR_PAD_RIGHT;

final class UapCoreSource implements OutputAwareInterface, SourceInterface
{
    use CreateResultTrait;
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'ua-parser/uap-core';

    private const array PATHS = [
        'vendor/ua-parser/uap-php/uap-core/tests',
        'vendor/ua-parser/uap-php/uap-core/test_resources',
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
        $notFound = [];
        $anyFound = false;

        foreach (self::PATHS as $path) {
            if (!file_exists($path)) {
                $notFound[] = $path;

                continue;
            }

            $anyFound = true;
        }

        foreach ($notFound as $path) {
            $this->writeln(
                "\r" . '<error>' . $parentMessage . sprintf('- path %s not found', $path) . '</error>',
            );
        }

        return $anyFound;
    }

    /**
     * @return iterable<non-empty-string, TestProperties>
     *
     * @throws SourceException
     */
    #[Override]
    public function getProperties(string $parentMessage, int &$messageLength = 0): iterable
    {
        $agents = [];
        $base   = [
            'client' => [
                'bits' => Bits::unknown,
                'isbot' => null,
                'manufacturer' => null,
                'modus' => null,
                'name' => null,
                'type' => ClientType::Unknown,
                'version' => new NullVersion(),
            ],
            'device' => [
                'architecture' => Architecture::unknown,
                'brand' => null,
                'deviceName' => null,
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
                'type' => DeviceType::Unknown,
                'bits' => Bits::unknown,
                'ismobile' => null,
            ],
            'engine' => [
                'manufacturer' => null,
                'name' => null,
                'version' => new NullVersion(),
            ],
            'platform' => [
                'bits' => Bits::unknown,
                'manufacturer' => null,
                'marketingName' => null,
                'name' => null,
                'version' => new NullVersion(),
            ],
            'file' => [],
            'headers' => ['user-agent' => null],
            'date-first' => null,
            'date-last' => null,
            'raw' => [],
        ];

        $appendIter = new AppendIterator();

        foreach (self::PATHS as $path) {
            if (!file_exists($path)) {
                continue;
            }

            $message = $parentMessage . sprintf('- reading path %s', $path);

            if (mb_strlen($message) > $messageLength) {
                $messageLength = mb_strlen($message);
            }

            $this->write(
                "\r" . '<info>' . mb_str_pad($message, $messageLength, ' ', STR_PAD_RIGHT) . '</info>',
                options: OutputInterface::VERBOSITY_VERBOSE,
            );

            try {
                $appendIter->append(
                    new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)),
                );
            } catch (UnexpectedValueException $e) {
                throw new SourceException($e->getMessage(), 0, $e);
            }
        }

        $files = new FilterIterator($appendIter, 'yaml');

        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }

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

            $content = file_get_contents($filepath);

            if (in_array($content, [false, '', PHP_EOL], strict: true)) {
                continue;
            }

            try {
                $provider = Yaml::parse($content);
            } catch (ParseException $e) {
                throw new SourceException($e->getMessage(), 0, $e);
            }

            if (
                !is_array($provider)
                || !array_key_exists('test_cases', $provider)
                || !is_iterable($provider['test_cases'])
            ) {
                continue;
            }

            $providerName = $file->getFilename();

            foreach ($provider['test_cases'] as $data) {
                if (!is_array($data)) {
                    continue;
                }

                assert(is_scalar($data['user_agent_string']));

                $agent = addcslashes((string) $data['user_agent_string'], "\n");

                if ($agent === '') {
                    continue;
                }

                if (!isset($agents[$agent])) {
                    $agents[$agent] = $base;

                    $agents[$agent]['headers']['user-agent'] = $agent;
                }

                switch ($providerName) {
                    case 'test_device.yaml':
                        $agents[$agent]['device']['name']  = $data['model'] ?? null;
                        $agents[$agent]['device']['brand'] = $data['brand'] ?? null;

                        $agents[$agent]['device']['marketingName'] = $this->getFamily($data);

                        $agents[$agent]['raw'][$providerName]  = $data;
                        $agents[$agent]['file'][$providerName] = $filepath;

                        break;
                    case 'test_os.yaml':
                    case 'additional_os_tests.yaml':
                        $agents[$agent]['platform']['name'] = $this->getFamily($data);

                        $agents[$agent]['platform']['version'] = $this->createVersion(
                            $this->createVersionString($data),
                        );

                        $agents[$agent]['raw'][$providerName]  = $data;
                        $agents[$agent]['file'][$providerName] = $filepath;

                        break;
                    case 'test_ua.yaml':
                    case 'firefox_user_agent_strings.yaml':
                    case 'opera_mini_user_agent_strings.yaml':
                    case 'pgts_browser_list.yaml':
                    case 'podcasting_user_agent_strings.yaml':
                        $agents[$agent]['client']['name'] = $this->getFamily($data);

                        $agents[$agent]['client']['version'] = $this->createVersion(
                            $this->createVersionString($data),
                        );

                        $agents[$agent]['raw'][$providerName]  = $data;
                        $agents[$agent]['file'][$providerName] = $filepath;

                        break;
                }
            }
        }

        foreach ($agents as $agent) {
            $uid = Uuid::uuid4()->toString();

            $headers = array_change_key_case($agent['headers'], CASE_LOWER);

            yield $uid => new TestProperties(
                result: $this->createResult(
                    headers: $headers,
                    device: [
                        'architecture' => null,
                        'brand' => is_string(
                            $agent['device']['brand'],
                        ) ? $agent['device']['brand'] : null,
                        'deviceName' => is_string(
                            $agent['device']['name'] ?? null,
                        ) ? $agent['device']['name'] : null,
                        'display' => [
                            'height' => null,
                            'size' => null,
                            'touch' => null,
                            'width' => null,
                        ],
                        'dualOrientation' => null,
                        'manufacturer' => null,
                        'marketingName' => is_string(
                            $agent['device']['marketingName'],
                        ) ? $agent['device']['marketingName'] : null,
                        'simCount' => null,
                        'type' => null,
                        'bits' => null,
                    ],
                    os: [
                        'bits' => null,
                        'manufacturer' => null,
                        'marketingName' => null,
                        'name' => is_string(
                            $agent['platform']['name'],
                        ) ? $agent['platform']['name'] : null,
                        'version' => $this->createVersion($agent['platform']['version']),
                    ],
                    client: [
                        'bits' => null,
                        'manufacturer' => null,
                        'modus' => null,
                        'name' => is_string($agent['client']['name']) ? $agent['client']['name'] : null,
                        'type' => null,
                        'version' => $this->createVersion($agent['client']['version']),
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
                file: null,
                raw: $agent['raw'],
                sourceName: $this->getName(),
            );
        }
    }

    /**
     * @param array<mixed> $data
     *
     * @throws void
     */
    private function getFamily(array $data): string | null
    {
        $family = $data['family'] ?? null;

        // "Other" means that nothing was detected
        return is_string($family) && $family !== 'Other' ? $family : null;
    }

    /**
     * @param array<mixed> $data
     *
     * @throws void
     */
    private function createVersionString(array $data): string | null
    {
        $version = null;

        foreach (['major', 'minor', 'patch', 'patch_minor'] as $key) {
            $part = $data[$key] ?? null;

            if (!is_string($part) || $part === '') {
                break;
            }

            if ($version === null) {
                $version = $part;

                continue;
            }

            // alpha and beta versions like "4.0b4" are split into "4", "0" and "b4"
            $version .= preg_match('/^[ab]\d/', $part) === 1 ? $part : '.' . $part;
        }

        return $version;
    }
}
