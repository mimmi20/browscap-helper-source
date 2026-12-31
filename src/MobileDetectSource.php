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
use UaArchitecture\Architecture;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UnexpectedValueException;

use function array_find;
use function assert;
use function file_exists;
use function is_int;
use function is_string;
use function mb_str_pad;
use function mb_strlen;
use function mb_trim;
use function sprintf;
use function str_replace;

use const STR_PAD_RIGHT;

final class MobileDetectSource implements OutputAwareInterface, SourceInterface
{
    use CreateResultTrait;
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'mobiledetect/mobiledetectlib';

    private const string PATH = 'vendor/mobiledetect/mobiledetectlib/tests/providers/vendors';

    private const array OS_KEYS = [
        'Windows Phone OS',
        'Windows NT',
        'Android',
        'iOS',
        'BlackBerry',
        'Symbian',
        'Sailfish',
    ];

    /** the more specific browsers have to be listed first */
    private const array BROWSER_KEYS = [
        'Opera Mini',
        'Opera',
        'Coast',
        'Iron',
        'MQQBrowser',
        'MicroMessenger',
        'Dolfin',
        'NokiaBrowser',
        'SailfishBrowser',
        'IE',
        'Chrome',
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

        $files = new FilterIterator($iterator, 'php');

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
                options: OutputInterface::VERBOSITY_VERY_VERBOSE,
            );

            $provider = include $filepath;

            foreach ($provider as $vendorData) {
                foreach ($vendorData as $ua => $testData) {
                    if (is_int($ua)) {
                        continue;
                    }

                    $agent = mb_trim((string) $ua);

                    if ($agent === '') {
                        continue;
                    }

                    $uid = Uuid::uuid4()->toString();

                    $headers = ['user-agent' => $agent];

                    $versions    = $testData['version'] ?? [];
                    $osName      = $this->findKey($versions, self::OS_KEYS);
                    $browserName = $this->findKey($versions, self::BROWSER_KEYS);

                    // other browsers on other platforms, like the Android browser, have a "Safari" version too
                    if ($browserName === null && $osName === 'iOS') {
                        $browserName = $this->findKey($versions, ['Safari']);
                    }

                    yield $uid => new TestProperties(
                        result: $this->createResult(
                            headers: $headers,
                            device: [
                                'architecture' => Architecture::unknown,
                                'brand' => null,
                                'deviceName' => $testData['model'] ?? null,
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
                                'type' => match (true) {
                                    !empty($testData['isTablet']) => DeviceType::Tablet,
                                    !empty($testData['isMobile']) => DeviceType::MobileDevice,
                                    default => DeviceType::Unknown,
                                },
                                'bits' => Bits::unknown,
                                'ismobile' => null,
                            ],
                            os: [
                                'bits' => Bits::unknown,
                                'manufacturer' => null,
                                'marketingName' => null,
                                'name' => $osName,
                                'version' => $this->createVersion(
                                    $osName === null
                                    ? null
                                    : str_replace('_', '.', (string) $versions[$osName]),
                                ),
                            ],
                            client: [
                                'bits' => Bits::unknown,
                                'manufacturer' => null,
                                'modus' => null,
                                'name' => $browserName,
                                'type' => ClientType::Unknown,
                                'version' => $this->createVersion(
                                    $browserName === null
                                    ? null
                                    : str_replace('_', '.', (string) $versions[$browserName]),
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
                        raw: $testData,
                        sourceName: $this->getName(),
                    );
                }
            }
        }
    }

    /**
     * @param array<string, mixed>   $versions
     * @param list<non-empty-string> $keys
     *
     * @return non-empty-string|null
     *
     * @throws void
     */
    private function findKey(array $versions, array $keys): string | null
    {
        return array_find($keys, static fn (string $key): bool => !empty($versions[$key]));
    }
}
