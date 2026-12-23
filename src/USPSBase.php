<?php declare(strict_types=1);

namespace USPS;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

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
    /**
     *  the headers returned from the call made.
     *
     * @var array
     */
    protected array $headers = [];
    /**
     * The response represented as an array.
     *
     * @var array
     */
    protected array $arrayResponse = [];
    /**
     * All the post fields we will add to the call.
     *
     * @var array
     */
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
    /**
     * @var array - different kind of supported api calls by this wrapper
     */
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
    public function setApiVersion($version): self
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
        return str_replace('Request', 'Response', $this->apiCodes[$this->apiVersion]);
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

            if ($errorInfo) {
                $this->setErrorCode((int) $errorInfo['Number']);
                $this->setErrorMessage($errorInfo['Description']);
            }
        }

        return $this->getResponse();
    }

    public function getEndpoint(): string
    {
        return self::$testMode ? self::TEST_API_URL : self::LIVE_API_URL;
    }

    abstract public function getPostFields();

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

        $xml = XMLParser::createXML($this->apiCodes[$this->apiVersion], $postFields);

        return $xml->saveXML();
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
        if (strpos($this->getResponse(), '<Error>') !== false) {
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
    public function setArrayResponse(array $value): void
    {
        $this->arrayResponse = $value;
    }

    /**
     * Return the array representation of the last response.
     */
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

    /**
     * Set the headers.
     *
     * @param array $headers the headers array
     */
    public function setHeaders(array $headers = []): self
    {
        $this->headers = $headers;

        return $this;
    }

    /**
     * Get the headers.
     *
     * @return array the headers returned from the call
     */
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
    public function setErrorMessage($message = ''): self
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
