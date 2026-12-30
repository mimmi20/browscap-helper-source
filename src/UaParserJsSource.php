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
use Exception;
use JsonException;
use Override;
use Ramsey\Uuid\Uuid;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

use function array_change_key_case;
use function assert;
use function file_exists;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function mb_str_pad;
use function mb_strlen;
use function mb_trim;
use function sprintf;
use function str_replace;

use const CASE_LOWER;
use const JSON_THROW_ON_ERROR;
use const PHP_EOL;
use const STR_PAD_RIGHT;

final class UaParserJsSource implements OutputAwareInterface, SourceInterface
{
    use CreateResultTrait;
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'ua-parser-js';

    private const string PATH = 'node_modules/ua-parser-js/test';

    /** @throws void */
    public function __construct()
    {
        // do nothing
    }

    /** @throws void */
    #[Override]
    public function isReady(string $parentMessage): bool
    {
        // disabled on purpose, even if the path exists: getProperties() only knows the old file names
        // (like browser-test.json), so with current versions of ua-parser-js all results would be empty
        if (file_exists(self::PATH)) {
            return false;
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

        $files = new FilterIterator($iterator, 'json');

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

            $content = file_get_contents($filepath);

            if (in_array($content, [false, '', PHP_EOL], strict: true)) {
                continue;
            }

            try {
                $provider = json_decode(
                    $content,
                    associative: true,
                    depth: 512,
                    flags: JSON_THROW_ON_ERROR,
                );
            } catch (JsonException $e) {
                $this->writeln('', OutputInterface::VERBOSITY_VERBOSE);
                $this->writeln(
                    '<error>' . (new Exception(
                        sprintf('file %s contains invalid json.', $filepath),
                        0,
                        $e,
                    )) . '</error>',
                );

                continue;
            }

            if (!is_array($provider)) {
                continue;
            }

            $providerName = $file->getFilename();

            foreach ($provider as $data) {
                assert(is_array($data));
                assert(is_scalar($data['ua']));

                $agent = mb_trim((string) $data['ua']);

                if ($agent === '') {
                    continue;
                }

                if (!isset($agents[$agent])) {
                    $agents[$agent] = $base;

                    $agents[$agent]['headers']['user-agent'] = $agent;
                }

                switch ($providerName) {
                    case 'browser-test.json':
                        $agents[$agent]['client']['name']    = is_string($data['expect']['name'])
                        && $data['expect']['name'] !== 'undefined'
                            ? $data['expect']['name']
                            : null;
                        $agents[$agent]['client']['version'] = is_string($data['expect']['version'])
                        && $data['expect']['version'] !== 'undefined'
                            ? $data['expect']['version']
                            : null;

                        $agents[$agent]['raw'][$providerName]  = $data['expect'];
                        $agents[$agent]['file'][$providerName] = $filepath;

                        break;
                    case 'device-test.json':
                        $agents[$agent]['device']['name']  = is_string($data['expect']['model'])
                        && $data['expect']['model'] !== 'undefined'
                            ? $data['expect']['model']
                            : null;
                        $agents[$agent]['device']['brand'] = is_string($data['expect']['vendor'])
                        && $data['expect']['vendor'] !== 'undefined'
                            ? $data['expect']['vendor']
                            : null;
                        $agents[$agent]['device']['type']  = is_string($data['expect']['type'])
                        && $data['expect']['type'] !== 'undefined'
                            ? $data['expect']['type']
                            : null;

                        $agents[$agent]['raw'][$providerName]  = $data['expect'];
                        $agents[$agent]['file'][$providerName] = $filepath;

                        break;
                    case 'os-test.json':
                        $agents[$agent]['platform']['name']    = is_string($data['expect']['name'])
                        && $data['expect']['name'] !== 'undefined'
                            ? $data['expect']['name']
                            : null;
                        $agents[$agent]['platform']['version'] = is_string($data['expect']['version'])
                        && $data['expect']['version'] !== 'undefined'
                            ? $data['expect']['version']
                            : null;

                        $agents[$agent]['raw'][$providerName]  = $data['expect'];
                        $agents[$agent]['file'][$providerName] = $filepath;

                        break;
                    case 'engine-test.json':
                        $agents[$agent]['engine']['name']    = is_string($data['expect']['name'])
                        && $data['expect']['name'] !== 'undefined'
                            ? $data['expect']['name']
                            : null;
                        $agents[$agent]['engine']['version'] = is_string($data['expect']['version'])
                        && $data['expect']['version'] !== 'undefined'
                            ? $data['expect']['version']
                            : null;

                        $agents[$agent]['raw'][$providerName]  = $data['expect'];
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
                            $agent['device']['brand'] ?? null,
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
                        'name' => is_string(
                            $agent['platform']['name'] ?? null,
                        ) ? $agent['platform']['name'] : null,
                        'version' => is_string(
                            $agent['platform']['version'] ?? null,
                        ) ? $agent['platform']['version'] : null,
                    ],
                    client: [
                        'bits' => null,
                        'manufacturer' => null,
                        'modus' => null,
                        'name' => is_string(
                            $agent['client']['name'] ?? null,
                        ) ? $agent['client']['name'] : null,
                        'type' => null,
                        'version' => is_string(
                            $agent['client']['version'] ?? null,
                        ) ? $agent['client']['version'] : null,
                    ],
                    engine: [
                        'manufacturer' => null,
                        'name' => is_string(
                            $agent['engine']['name'] ?? null,
                        ) ? $agent['engine']['name'] : null,
                        'version' => is_string(
                            $agent['engine']['version'] ?? null,
                        ) ? $agent['engine']['version'] : null,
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
}
