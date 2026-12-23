<?php declare(strict_types=1);

namespace USPS;

/**
 * Class PriorityMailServiceStandards.
 */
class PriorityMailServiceStandards extends USPSBase
{
    /**
     * @var string - the api version used for this type of call
     */
    protected string $apiVersion = 'PriorityMail';
    /** @var array<string, string|int> */
    protected array $route = [];

    /**
     * Perform the API call.
     *
     * @return string
     */
    public function getServiceStandard(): string
    {
        return $this->doRequest();
    }

    /** @return array<string, string|int> */
    public function getPostFields(): array
    {
        return $this->route;
    }

    /**
     * Add route to the stack.
     *
     * @param string|int $origin_zip
     * @param string|int $destination_zip
     */
    public function addRoute(string|int $origin_zip, string|int $destination_zip): void
    {
        $this->route = [
            'OriginZip'      => $origin_zip,
            'DestinationZip' => $destination_zip,
        ];
    }
}
