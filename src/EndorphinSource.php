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
use Override;
use Ramsey\Uuid\Uuid;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use UnexpectedValueException;

use function array_key_exists;
use function array_merge;
use function assert;
use function file_exists;
use function is_array;
use function is_int;
use function is_string;
use function mb_str_pad;
use function mb_strlen;
use function sprintf;
use function str_contains;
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
        $base   = [
            'client' => [
                'bits' => null,
                'isbot' => null,
                'manufacturer' => null,
                'modus' => null,
                'name' => null,
                'type' => null,
                'version' => null,
            ],
            'device' => [
                'brand' => null,
                'deviceName' => null,
                'display' => [
                    'height' => null,
                    'size' => null,
                    'touch' => null,
                    'type' => null,
                    'width' => null,
                ],
                'dualOrientation' => null,
                'ismobile' => null,
                'manufacturer' => null,
                'marketingName' => null,
                'simCount' => null,
                'type' => null,
            ],
            'engine' => [
                'manufacturer' => null,
                'name' => null,
                'version' => null,
            ],
            'platform' => [
                'bits' => null,
                'manufacturer' => null,
                'marketingName' => null,
                'name' => null,
                'version' => null,
            ],
            'file' => [],
            'headers' => ['user-agent' => null],
            'date-first' => null,
            'date-last' => null,
            'raw' => [],
        ];

        $message = $parentMessage . sprintf('- reading path %s', self::PATH);

        if (mb_strlen($message) > $messageLength) {
            $messageLength = mb_strlen($message);
        }

        $this->write(
            "\r" . '<info>' . mb_str_pad($message, $messageLength, ' ', STR_PAD_RIGHT) . '</info>',
            newline: false,
            options: OutputInterface::VERBOSITY_VERBOSE,
        );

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

            if (isset($provider['checkList']['name']) && str_contains($filepath, '/browser/')) {
                $expected = [
                    'client' => [
                        'name' => $provider['checkList']['name'],
                    ],
                    'raw' => $provider['checkList'],
                ];

                if (isset($provider['checkList']['type'])) {
                    $expected['client']['type'] = $provider['checkList']['type'];
                }
            } elseif (isset($provider['checkList']['name']) && str_contains($filepath, '/device/')) {
                $expected = [
                    'device' => [
                        'name' => $provider['checkList']['model'] ?? $provider['checkList']['name'],
                    ],
                    'raw' => $provider['checkList'],
                ];

                if (isset($provider['checkList']['type'])) {
                    $expected['device']['type'] = $provider['checkList']['type'];
                }
            } elseif (isset($provider['checkList']['name']) && str_contains($filepath, '/os/')) {
                $name = $provider['checkList']['name'] === 'Windows'
                && isset($provider['checkList']['version'])
                && (
                    is_string($provider['checkList']['version'])
                    || is_int($provider['checkList']['version'])
                )
                    ? $provider['checkList']['name'] . $provider['checkList']['version']
                    : $provider['checkList']['name'];

                $expected = [
                    'os' => ['name' => $name],
                    'raw' => $provider['checkList'],
                ];
            } elseif (isset($provider['checkList']['name']) && str_contains($filepath, '/robot/')) {
                $expected = [
                    'client' => [
                        'name' => $provider['checkList']['name'],
                        'type' => 'bot',
                    ],
                    'raw' => $provider['checkList'],
                ];
            } else {
                $expected = [];
            }

            if (empty($expected)) {
                continue;
            }

            foreach ($provider['uaList'] as $ua) {
                $agent = (string) $ua;

                $agents[$agent] = isset($agents[$agent]) ? array_merge(
                    $agents[$agent],
                    [
                        'headers' => ['user-agent' => $agent],
                    ],
                    $expected,
                ) : array_merge(
                    $base,
                    [
                        'file' => $filepath,
                        'headers' => ['user-agent' => $agent],
                    ],
                    $expected,
                );
            }
        }

        foreach ($agents as $agent) {
            $uid = Uuid::uuid4()->toString();

            $headers = ['user-agent' => $agent['headers']['user-agent']];

            yield $uid => new TestProperties(
                result: $this->createResult(
                    headers: $headers,
                    device: [
                        'architecture' => null,
                        'brand' => null,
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
                        'marketingName' => null,
                        'simCount' => null,
                        'type' => is_string(
                            $agent['device']['type'] ?? null,
                        ) ? $agent['device']['type'] : null,
                        'bits' => null,
                    ],
                    os: [
                        'bits' => null,
                        'manufacturer' => null,
                        'marketingName' => null,
                        'name' => is_string($agent['os']['name'] ?? null) ? $agent['os']['name'] : null,
                        'version' => null,
                    ],
                    client: [
                        'bits' => null,
                        'manufacturer' => null,
                        'modus' => null,
                        'name' => is_string($agent['client']['name']) ? $agent['client']['name'] : null,
                        'type' => is_string(
                            $agent['client']['type'] ?? null,
                        ) ? $agent['client']['type'] : null,
                        'version' => null,
                    ],
                    engine: [
                        'manufacturer' => $agent['engine']['manufacturer'],
                        'name' => is_string($agent['engine']['name']) ? $agent['engine']['name'] : null,
                        'version' => $agent['engine']['version'],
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
                file: $agent['file'],
                raw: $agent['raw'],
                sourceName: $this->getName(),
            );
        }
    }
}
