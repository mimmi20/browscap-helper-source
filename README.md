# browscap-helper-source

[![Latest Stable Version](https://poser.pugx.org/mimmi20/browscap-helper-source/v/stable?format=flat-square)](https://packagist.org/packages/mimmi20/browscap-helper-source)
[![Latest Unstable Version](https://poser.pugx.org/mimmi20/browscap-helper-source/v/unstable?format=flat-square)](https://packagist.org/packages/mimmi20/browscap-helper-source)
[![License](https://poser.pugx.org/mimmi20/browscap-helper-source/license?format=flat-square)](https://packagist.org/packages/mimmi20/browscap-helper-source)

## Code Status

[![Average time to resolve an issue](https://isitmaintained.com/badge/resolution/mimmi20/browscap-helper-source.svg)](https://isitmaintained.com/project/mimmi20/browscap-helper-source "Average time to resolve an issue")
[![Percentage of issues still open](https://isitmaintained.com/badge/open/mimmi20/browscap-helper-source.svg)](https://isitmaintained.com/project/mimmi20/browscap-helper-source "Percentage of issues still open")
[![Maintainability](https://api.codeclimate.com/v1/badges/7231da8072b5270ed577/maintainability)](https://codeclimate.com/github/mimmi20/browser-detector-version/maintainability)

## Installation

```shell
composer require mimmi20/browscap-helper-source
```

The useragents are read from other packages, which have to be installed separately. They are listed in the `suggest`
section of the `composer.json`. The paths are relative to the current working directory, so run your script from the root
directory of your project.

### ua-parser/uap-core

The data for the `UapCoreSource` is a git submodule of `ua-parser/uap-php`, which Composer does not fetch. Install the
package from source and fetch the submodule afterwards. Repeat the second command after the package was updated or
reinstalled.

```shell
composer require --dev --prefer-source ua-parser/uap-php
git -C vendor/ua-parser/uap-php submodule update --init
```

Inside of this repository, use `composer fetch-uap-core` for the second step.

### ua-parser-js

The npm package does not contain the test files which are needed for the `UaParserJsSource`. Clone the repository instead,
and replace the version with the one you need.

```shell
git clone --depth 1 --branch 2.0.11 https://github.com/faisalman/ua-parser-js.git node_modules/ua-parser-js
```

## Usage

```php
use BrowscapHelper\Source\UapCoreSource;
use Symfony\Component\Console\Output\ConsoleOutput;

$source = new UapCoreSource();
$source->setOutput(new ConsoleOutput());

if ($source->isReady('')) {
    foreach ($source->getProperties('') as $uuid => $properties) {
        $result   = $properties->getResult();
        $testData = $properties->getTestData();

        $testData->getHeaders();              // ['user-agent' => '...']
        $testData->getDateFirst();            // lowest "date-first" of all sources, or null
        $testData->getDateLast();             // highest "date-last" of all sources, or null
        $testData->getSources();              // details per source, the source name is the key

        $result->getBrowser()->getName();
        $result->getOs()->getName();
        $result->getDevice()->getDeviceName();
        $result->getEngine()->getName();

        $properties->getSourceName();         // 'ua-parser/uap-core'
        $properties->getFile();               // the file the data was read from, or null
        $properties->getRaw();                // the unchanged data of the source
    }
}
```

## Upgrade from version 11

The public methods of `BrowscapHelper\Source\Entity\TestProperties` have changed:

| Version 11 | Now |
|---|---|
| `getHeaders()`, `getSources()` | `getTestData()->getHeaders()`, `getTestData()->getSources()` |
| `getDateFirst()`, `getDateLast()` (string or null) | `getTestData()->getDateFirst()`, `getTestData()->getDateLast()` (`DateTimeImmutable` or null) |
| `getDevice()`, `getOs()`, `getClient()`, `getEngine()` (arrays) | `getResult()->getDevice()`, `getOs()`, `getBrowser()`, `getEngine()` (objects of `mimmi20/ua-result`) |
| `withDateFirst()`, `withDateLast()` | removed, the dates are calculated from the sources |
| `withSources($sources)` | `withTestData($properties->getTestData()->withSources($sources))` |

`getFile()` and `getRaw()` are still available, `getSourceName()` is new. For the `EndorphinSource` and the
`UaParserJsSource`, the raw data is grouped by the type of the test file now, for example `browser`, `device` or `os`.
For the `DonatjSource`, `getRaw()` returns the original data as an array now, it was only the useragent string before.

Some values in the result have changed too:

- `EndorphinSource`: the version is no longer part of the platform name, `Windows10` is now `Windows` with the version `10.0.0`.
  Manufacturers like `Xiaomi` are now the brand of the device, they were the device name before.
- `MatomoSource`: the device name is now `null` if the model is empty.
- `UapCoreSource`: the browser name and the platform name `Other` are now `null`.
- `WootheeSource`: the model of a mobile phone is now the device name, it was the version of the browser before. The browser
  name `UNKNOWN` is now `null`.
