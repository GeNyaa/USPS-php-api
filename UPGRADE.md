# Upgrading from v2.x to v3.x

Version 3 introduces breaking changes to the runtime requirements and HTTP
transport. Review the changes below before updating.

## Requirements

- PHP **8.3 or newer in the 8.x series** is required (`^8.3` in Composer).
- Guzzle HTTP client **7.9 or later** is now a required dependency and is
  installed by Composer. The package no longer requires the PHP cURL extension
  directly.

Update the package with Composer:

```sh
composer require genyaa/usps-php-api:^3.0
```

## HTTP transport and configuration

Requests now use Guzzle instead of cURL. `USPSBase::$CURL_OPTS` has been
removed, so code that customized that static property must move its settings
to a Guzzle client. Each API class accepts an optional `GuzzleHttp\ClientInterface`
as its second constructor argument; the first argument remains the USPS
username:

```php
use GuzzleHttp\Client;
use USPS\AddressVerify;

$verify = new AddressVerify($username, new Client([
    'timeout' => 60,
]));
```

The protected `USPSBase::doRequest()` hook has also changed from
`doRequest($ch = null, int $timeout = 60)` to
`doRequest(int $timeout = 60)`. Update custom subclasses that override it.

## Response headers and transport errors

`getHeaders()` now returns Guzzle response information rather than the flat
array returned by `curl_getinfo()`. On a successful HTTP request its shape is:

```php
[
    'http_code' => 200,
    'headers' => [
        'Content-Type' => ['text/xml'],
        // Other response headers...
    ],
]
```

The `headers` values are lists of strings, as returned by Guzzle. Code that
reads cURL-specific fields such as `total_time` or `content_type` should instead
use the HTTP status under `http_code` and response header values under
`headers`. On a Guzzle transport exception, `http_code` is `0`; the error code
and message are set from the Guzzle exception and should no longer be treated
as cURL error details.

## Custom subclasses and method signatures

`USPSBase::getPostFields()` now declares an `array` return type. Custom
subclasses must add the compatible signature to their override:

```php
public function getPostFields(): array
{
    return [];
}
```

Several previously untyped parameters are now explicitly typed, including
`setApiVersion(string $version)` and `setErrorMessage(string $message = '')`.
Update overrides and callers that pass values of other types. Invalid API
version names now throw `RuntimeException` when the request or response API
name is resolved, instead of causing an undefined-index access.
