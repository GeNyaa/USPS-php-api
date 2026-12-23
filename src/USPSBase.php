<?php declare(strict_types=1);

namespace USPS;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

/**
 * USPS Base class
 * used to perform the actual api calls.
 *
 * @since  1.0
 *
 * @author Vincent Gabriel
 */
abstract class USPSBase
{
    const LIVE_API_URL = 'https://secure.shippingapis.com/ShippingAPI.dll';
    const TEST_API_URL = 'https://production.shippingapis.com/ShippingAPITest.dll';

    /**
     * @var string - the usps username provided by the usps website
     */
    protected string $username = '';
    /**
     *  the error code if one exists.
     *
     * @var int
     */
    protected int $errorCode = 0;
    /**
     * the error message if one exists.
     *
     * @var string
     */
    protected string $errorMessage = '';
    /**
     *  the response message.
     *
     * @var string
     */
    protected string $response = '';
    /** @var array<string, mixed> */
    protected array $headers = [];
    /** @var array<array-key, mixed> */
    protected array $arrayResponse = [];
    /** @var array<string, mixed> */
    protected array $postFields = [];
    /**
     * HTTP client used to perform API requests.
     */
    protected ClientInterface $httpClient;
    /**
     * The api type we are about to call.
     *
     * @var string
     */
    protected string $apiVersion = '';
    /**
     * @var bool - set whether we are in a test mode or not
     */
    public static bool $testMode = false;
    /** @var array<string, string> */
    protected array $apiCodes = [
        'RateV2'                          => 'RateV2Request',
        'RateV4'                          => 'RateV4Request',
        'IntlRateV2'                      => 'IntlRateV2Request',
        'Verify'                          => 'AddressValidateRequest',
        'ZipCodeLookup'                   => 'ZipCodeLookupRequest',
        'CityStateLookup'                 => 'CityStateLookupRequest',
        'TrackV2'                         => 'TrackFieldRequest',
        'FirstClassMail'                  => 'FirstClassMailRequest',
        'SDCGetLocations'                 => 'SDCGetLocationsRequest',
        'ExpressMailLabel'                => 'ExpressMailLabelRequest',
        'PriorityMail'                    => 'PriorityMailRequest',
        'OpenDistributePriorityV2'        => 'OpenDistributePriorityV2.0Request',
        'OpenDistributePriorityV2Certify' => 'OpenDistributePriorityV2.0CertifyRequest',
        'ExpressMailIntl'                 => 'ExpressMailIntlRequest',
        'PriorityMailIntl'                => 'PriorityMailIntlRequest',
        'FirstClassMailIntl'              => 'FirstClassMailIntlRequest',
    ];
    /**
     * Constructor.
     *
     * @param string $username - the usps api username
     */
    public function __construct(string $username = '', ?ClientInterface $httpClient = null)
    {
        $this->username = $username;
        $this->httpClient = $httpClient ?? new Client([
            'connect_timeout' => 30,
            'timeout' => 60,
            'allow_redirects' => true,
            'headers' => ['User-Agent' => 'usps-php'],
            'http_errors' => false,
        ]);
    }

    /**
     * set the usps api username we are going to user.
     *
     * @param string $username - the usps api username
     */
    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    /**
     * Return the post data fields as an array.
     *
     * @return array<string, mixed>
     */
    public function getPostData(): array
    {
        return ['API' => $this->apiVersion, 'XML' => $this->getXMLString()];
    }

    /**
     * Set the api version we are going to use.
     *
     * @param string $version the new api version
     */
    public function setApiVersion(string $version): self
    {
        $this->apiVersion = $version;

        return $this;
    }

    /**
     * Set whether we are in a test mode or not.
     *
     * @return $this
     */
    public function setTestMode(bool $value): static
    {
        self::$testMode = $value;

        return $this;
    }

    /**
     * Response api name.
     */
    public function getResponseApiName(): string
    {
        $apiCode = $this->apiCodes[$this->apiVersion] ?? throw new RuntimeException(
            sprintf('Unsupported USPS API version "%s".', $this->apiVersion)
        );

        return str_replace('Request', 'Response', $apiCode);
    }

    /**
     * Makes an HTTP request.
     *
     * @return string the response text
     */
    protected function doRequest(int $timeout = 60): string
    {
        $this->setErrorCode();
        $this->setErrorMessage();
        $this->setArrayResponse([]);

        try {
            $response = $this->httpClient->request('POST', $this->getEndpoint(), [
                'form_params' => $this->getPostData(),
                'timeout' => $timeout,
                'http_errors' => false,
            ]);
            $this->setResponse((string) $response->getBody());
            $this->setHeaders([
                'http_code' => $response->getStatusCode(),
                'headers' => $response->getHeaders(),
            ]);
        } catch (GuzzleException $exception) {
            $this->setResponse();
            $this->setHeaders(['http_code' => 0]);
            $this->setErrorCode((int) $exception->getCode());
            $this->setErrorMessage($exception->getMessage());
        }

        // Convert response to array
        $this->convertResponseToArray();

        // If it failed then set error code and message
        if ($this->isError()) {
            $arrayResponse = $this->getArrayResponse();

            // Find the error number
            $errorInfo = $this->getValueByKey($arrayResponse, 'Error');

            if (is_array($errorInfo)) {
                $number = $errorInfo['Number'] ?? null;
                $description = $errorInfo['Description'] ?? null;

                if (is_numeric($number) && is_string($description)) {
                    $this->setErrorCode((int) $number);
                    $this->setErrorMessage($description);
                }
            }
        }

        return $this->getResponse();
    }

    public function getEndpoint(): string
    {
        return self::$testMode ? self::TEST_API_URL : self::LIVE_API_URL;
    }

    /** @return array<array-key, mixed> */
    abstract public function getPostFields(): array;

    /**
     * Return the xml string built that we are about to send over to the api.
     */
    protected function getXMLString(): string
    {
        // Add in the defaults
        $postFields = [
            '@attributes' => ['USERID' => $this->username],
        ];

        // Add in the sub class data
        $postFields = array_merge($postFields, $this->getPostFields());

        $apiCode = $this->apiCodes[$this->apiVersion] ?? throw new RuntimeException(
            sprintf('Unsupported USPS API version "%s".', $this->apiVersion)
        );
        $xml = XMLParser::createXML($apiCode, $postFields);

        $xmlString = $xml->saveXML();
        if ($xmlString === false) {
            throw new RuntimeException('Unable to serialize USPS API request to XML.');
        }

        return $xmlString;
    }

    /**
     * Did we encounter an error?
     */
    public function isError(): bool
    {
        $headers = $this->getHeaders();
        $response = $this->getArrayResponse();
        // First make sure we got a valid response
        if (($headers['http_code'] ?? 0) != 200) {
            return true;
        }

        // Make sure the response does not have error in it
        if (isset($response['Error'])) {
            return true;
        }

        // Check to see if we have the Error word in the response
        if (str_contains($this->getResponse(), '<Error>')) {
            return true;
        }

        // No error
        return false;
    }

    /**
     * Was the last call successful.
     */
    public function isSuccess(): bool
    {
        return !$this->isError() ? true : false;
    }

    /**
     * Return the response represented as string.
     */
    /** @return array<array-key, mixed> */
    public function convertResponseToArray(): array
    {
        if ($this->getResponse()) {
            $this->setArrayResponse(XML2Array::createArray($this->getResponse()));
        }

        return $this->getArrayResponse();
    }

    /**
     * Set the array response value.
     */
    /** @param array<array-key, mixed> $value */
    public function setArrayResponse(array $value): void
    {
        $this->arrayResponse = $value;
    }

    /** @return array<array-key, mixed> */
    public function getArrayResponse(): array
    {
        return $this->arrayResponse;
    }

    /**
     * Set the response.
     */
    public function setResponse(mixed $response = ''): self
    {
        if (is_string($response)) {
            $this->response = $response;
        } else {
            $this->response = '';
        }

        return $this;
    }

    /**
     * Get the response data.
     */
    public function getResponse(): string
    {
        return $this->response;
    }

    /** @param array<string, mixed> $headers */
    public function setHeaders(array $headers = []): self
    {
        $this->headers = $headers;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Set the error code number.
     *
     * @param int $code the error code number
     */
    public function setErrorCode(int $code = 0): self
    {
        $this->errorCode = $code;

        return $this;
    }

    /**
     * Get the error code number.
     */
    public function getErrorCode(): int
    {
        return $this->errorCode;
    }

    /**
     * Set the error message.
     *
     * @param string $message the error message
     */
    public function setErrorMessage(string $message = ''): self
    {
        $this->errorMessage = $message;

        return $this;
    }

    /**
     * Get the error code message.
     *
     * @return string error code message
     */
    public function getErrorMessage(): string
    {
        return $this->errorMessage;
    }

    /**
     * Find a key inside a multi dim. array.
     * Returns null if nothing is found.
     *
     * @param array  $array
     * @param string $key
     *
     * @return mixed
     */
    /** @param array<array-key, mixed> $array */
    protected function getValueByKey(array $array, string $key): mixed
    {
        foreach ($array as $k => $each) {
            if ($k === $key) {
                return $each;
            }

            if (is_array($each)) {
                if ($return = $this->getValueByKey($each, $key)) {
                    return $return;
                }
            }
        }

        return null;
    }
}
