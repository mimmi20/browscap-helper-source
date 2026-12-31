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
use UaArchitecture\Architecture;
use UaBrowserType\Type as ClientType;
use UaDeviceType\Type as DeviceType;
use UaResult\Bits\Bits;
use UnexpectedValueException;

use function assert;
use function file;
use function file_exists;
use function in_array;
use function is_string;
use function mb_str_pad;
use function mb_strlen;
use function sprintf;
use function str_getcsv;
use function str_replace;

use const STR_PAD_RIGHT;

final class CbschuldSource implements OutputAwareInterface, SourceInterface
{
    use CreateResultTrait;
    use GetNameTrait;
    use GetUserAgentsTrait;
    use OutputAwareTrait;

    private const string NAME = 'cbschuld/browser.php';

    private const string PATH = 'vendor/cbschuld/browser.php/tests/lists';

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

        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::PATH));
        } catch (UnexpectedValueException $e) {
            throw new SourceException($e->getMessage(), 0, $e);
        }

        $files = new FilterIterator($iterator, 'txt');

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

            $lines = file($filepath);

            if ($lines === false) {
                continue;
            }

            foreach ($lines as $line) {
                $testData = str_getcsv($line, "\t", escape: '\\');

                if (empty($testData[0])) {
                    continue;
                }

                $uid = Uuid::uuid4()->toString();

                $headers = ['user-agent' => $testData[0]];

                $platformType    = $this->getValue($testData[4] ?? null);
                $platformName    = $this->getValue($testData[5] ?? null);
                $platformVersion = $this->getValue($testData[7] ?? null);
                $isIphone        = $platformType === 'iPhone';

                // some lists contain the class of the device instead of the name of the platform
                $deviceType = $this->mapDeviceType($platformName);

                if ($deviceType instanceof DeviceType || $platformName === null) {
                    $platformName = $isIphone ? 'iOS' : $platformType;
                }

                if ($testData[1] === 'Console') {
                    $deviceType = DeviceType::Console;
                } elseif ($isIphone) {
                    $deviceType ??= DeviceType::MobilePhone;
                } elseif (!$deviceType instanceof DeviceType) {
                    $deviceType = DeviceType::Unknown;
                }

                yield $uid => new TestProperties(
                    result: $this->createResult(
                        headers: $headers,
                        device: [
                            'architecture' => Architecture::unknown,
                            'brand' => $isIphone ? 'Apple' : null,
                            'deviceName' => $isIphone ? 'iPhone' : null,
                            'display' => [
                                'height' => null,
                                'size' => null,
                                'touch' => null,
                                'type' => null,
                                'width' => null,
                            ],
                            'dualOrientation' => null,
                            'manufacturer' => null,
                            'marketingName' => null,
                            'simCount' => null,
                            'type' => $deviceType,
                            'bits' => Bits::unknown,
                            'ismobile' => null,
                        ],
                        os: [
                            'bits' => Bits::unknown,
                            'manufacturer' => null,
                            'marketingName' => null,
                            'name' => $platformName,
                            'version' => $this->createVersion(
                                $platformVersion === null
                                ? null
                                : str_replace('_', '.', $platformVersion)
                            ),
                        ],
                        client: [
                            'bits' => Bits::unknown,
                            'manufacturer' => null,
                            'modus' => null,
                            'name' => $testData[2],
                            'type' => ClientType::Browser,
                            'version' => $this->createVersion($testData[3]),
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

    /** @throws void */
    private function getValue(string | null $value): string | null
    {
        return in_array($value, [null, '', '--', 'unknown'], strict: true) ? null : $value;
    }

    /** @throws void */
    private function mapDeviceType(string | null $deviceClass): DeviceType | null
    {
        return match ($deviceClass) {
            'Mobile' => DeviceType::MobileDevice,
            'Mobile - Phone' => DeviceType::MobilePhone,
            'Mobile - Tablet' => DeviceType::Tablet,
            'Computer' => DeviceType::Desktop,
            default => null,
        };
    }
}
