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
use UaArchitecture\Architecture;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UnexpectedValueException;

use function assert;
use function basename;
use function dirname;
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

    private const string PATH = 'node_modules/ua-parser-js/test/data/ua';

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

        $agents       = [];
        $mediaPlayers = [];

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

            // the tests are split by the detected property, so one user agent may be part of multiple files
            $type = basename(dirname($filepath));

            foreach ($provider as $data) {
                assert(is_array($data));
                assert(is_scalar($data['ua']));

                $agent = mb_trim((string) $data['ua']);

                if ($agent === '') {
                    continue;
                }

                $agents[$agent] ??= [];

                if (!is_array($data['expect'] ?? null)) {
                    continue;
                }

                $agents[$agent][$type] = $data['expect'];

                // the type of the media players is not part of the expected data
                if ($type === 'extension' && basename($filepath) === 'mediaplayer.json') {
                    $mediaPlayers[$agent] = true;
                }
            }
        }

        foreach ($agents as $agent => $raw) {
            $uid = Uuid::uuid4()->toString();

            // numeric keys are converted to integers by PHP
            $headers = ['user-agent' => $agent];

            // the extensions describe either a client or a device, they must not replace the default values
            $extension = $raw['extension'] ?? [];
            $browser   = ($raw['browser'] ?? []) + $extension;
            $device    = ($raw['device'] ?? []) + $extension;
            $os        = $raw['os'] ?? [];
            $engine    = $raw['engine'] ?? [];

            yield $uid => new TestProperties(
                result: $this->createResult(
                    headers: $headers,
                    device: [
                        'architecture' => $this->mapArchitecture(
                            $this->getExpected($raw['cpu'] ?? [], 'architecture'),
                        ),
                        'brand' => $this->getExpected($device, 'vendor'),
                        'deviceName' => $this->getExpected($device, 'model'),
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
                        'type' => $this->mapDeviceType($this->getExpected($device, 'type')),
                        'bits' => Bits::unknown,
                        'ismobile' => null,
                    ],
                    os: [
                        'bits' => Bits::unknown,
                        'manufacturer' => null,
                        'marketingName' => null,
                        'name' => $this->getExpected($os, 'name'),
                        'version' => $this->createVersion($this->getExpected($os, 'version')),
                    ],
                    client: [
                        'bits' => Bits::unknown,
                        'manufacturer' => null,
                        'modus' => null,
                        'name' => $this->getExpected($browser, 'name'),
                        'type' => $this->mapClientType(
                            $this->getExpected(
                                $browser,
                                'type',
                            ) ?? (isset($mediaPlayers[$agent]) ? 'mediaplayer' : null),
                        ),
                        'version' => $this->createVersion($this->getExpected($browser, 'version')),
                    ],
                    engine: [
                        'manufacturer' => null,
                        'name' => $this->getExpected($engine, 'name'),
                        'version' => $this->createVersion($this->getExpected($engine, 'version')),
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
                raw: $raw,
                sourceName: $this->getName(),
            );
        }
    }

    /**
     * @param array<mixed> $expected
     *
     * @throws void
     */
    private function getExpected(array $expected, string $property): string | null
    {
        $value = $expected[$property] ?? null;

        return is_string($value) && !in_array($value, ['', 'undefined'], strict: true) ? $value : null;
    }

    /** @throws void */
    private function mapArchitecture(string | null $architecture): Architecture
    {
        return match ($architecture) {
            'amd64' => Architecture::x64,
            'ia32' => Architecture::x86,
            'arm', 'arm64' => Architecture::arm,
            default => Architecture::unknown,
        };
    }

    /** @throws void */
    private function mapDeviceType(string | null $type): DeviceType
    {
        return match ($type) {
            'mobile' => DeviceType::MobileDevice,
            'tablet' => DeviceType::Tablet,
            'smarttv' => DeviceType::Tv,
            'console' => DeviceType::Console,
            'wearable' => DeviceType::Wearable,
            default => DeviceType::Unknown,
        };
    }

    /** @throws void */
    private function mapClientType(string | null $type): ClientType
    {
        return match ($type) {
            'inapp' => ClientType::Application,
            'crawler' => ClientType::Crawler,
            'fetcher' => ClientType::Bot,
            'email' => ClientType::EmailClient,
            'library' => ClientType::Library,
            'cli' => ClientType::Tool,
            'mediaplayer' => ClientType::MultimediaPlayer,
            default => ClientType::Unknown,
        };
    }
}
