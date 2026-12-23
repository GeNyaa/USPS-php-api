# Changelog

## [3.0.0] - 2026-12-23

- **Breaking:** Require PHP 8.3 or later and Guzzle 7.9 or later; replace the cURL transport and direct cURL extension requirement with Guzzle.
- Allow injecting a Guzzle client and update response header/error handling and method signatures. Unsupported API versions now throw `RuntimeException`.
- Add Pest tests with full coverage, PHP-version CI, Rector checks, and PHPStan level 10 analysis.
- Add a v2-to-v3 upgrade guide.

## [2.0.3] - 2023-04-18

- Require integer error codes and convert USPS error numbers to integers.

## [2.0.2] - 2023-04-11

- Ensure response values are strings; clear the response when given a non-string value.

## [2.0.1] - 2023-03-08

- Correct the return type of `Rate::setInternationalCall()`.

## [2.0.0] - 2023-02-14

- Require PHP 8.0 or later and add return type declarations.
- Fix `RatePackage::setField()` and update examples.

## [v1.2.1] - 2022-09-08

- Allow a custom cURL request timeout.
- Restore compatibility with older PHP versions.

## [v1.1.1] - 2022-04-15

- Add fields needed to return expected delivery dates.
- Update PHP 8.1 compatibility and Composer package metadata.

## [v1.1.0] - 2021-03-14

- Use HTTPS for USPS API endpoints and allow the protocol to be configured.

## [1.0.4] - 2020-10-27

- Support the `Revision` tag in address verification requests.

## [1.0.3] - 2019-05-17

- Use HTTPS by default for USPS API requests.

## [1.0.2] - 2019-05-17

- Use strict comparisons when looking up array keys in API responses.

## [1.0.1] - 2019-02-19

- Document PHP 7 support.
- Handle object responses when parsing API data.

## [1.0.0] - 2016-09-07

- Initial tagged release, covering rate calculations, address validation and lookups, shipping labels, delivery estimates, and tracking.
- Add an international rate example and update existing demos.
