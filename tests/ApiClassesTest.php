<?php

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use USPS\Address;
use USPS\AddressVerify;
use USPS\CityStateLookup;
use USPS\Enum\MailType;
use USPS\Enum\ServiceType;
use USPS\FirstClassServiceStandards;
use USPS\InternationalLabel;
use USPS\OpenDistributeLabel;
use USPS\PriorityLabel;
use USPS\PriorityMailServiceStandards;
use USPS\Rate;
use USPS\RatePackage;
use USPS\ServiceDeliveryCalculator;
use USPS\TrackConfirm;
use USPS\USPSBase;
use USPS\ZipCodeLookup;

afterEach(function (): void {
    USPSBase::$testMode = false;
});

it('builds address fields and supports aliases and custom keys', function (): void {
    $address = new Address();

    expect($address->setAddress(123))->toBe($address)
        ->and($address->setApt('Suite 4'))->toBe($address)
        ->and($address->setCity('Boston'))->toBe($address)
        ->and($address->setState('MA'))->toBe($address)
        ->and($address->setZip4('6789'))->toBe($address)
        ->and($address->setZipcode('02108'))->toBe($address)
        ->and($address->setFirmName('Example Inc.'))->toBe($address)
        ->and($address->setField('custom field', 'value'))->toBe($address)
        ->and($address->getAddressInfo())->toBe([
            'Address2' => 123,
            'Address1' => 'Suite 4',
            'City' => 'Boston',
            'State' => 'MA',
            'Zip4' => '6789',
            'Zip5' => '02108',
            'FirmName' => 'Example Inc.',
            'Custom Field' => 'value',
        ]);
});

it('builds address verification and zip lookup requests with generated and custom ids', function (): void {
    $address = (new Address())->setAddress2('1 Main St')->setCity('Boston');
    $verify = (new AddressVerify())
        ->addAddress($address)
        ->addAddress($address, 'custom')
        ->setRevision(1);
    $zipLookup = (new ZipCodeLookup())
        ->addAddress($address)
        ->addAddress($address, 'custom');

    expect($verify->getPostFields())->toBe([
        'Revision' => '1',
        'Address' => [
            ['@attributes' => ['ID' => 1], 'Address2' => '1 Main St', 'City' => 'Boston'],
            ['@attributes' => ['ID' => 'custom'], 'Address2' => '1 Main St', 'City' => 'Boston'],
        ],
    ])->and($verify->setRevision(''))->toBe($verify)
        ->and($verify->getPostFields()['Revision'] ?? null)->toBeNull()
        ->and($zipLookup->getPostFields()['Address'][1]['@attributes']['ID'])->toBe('custom');
});

it('builds city and state lookup requests with optional zip4 values', function (): void {
    $lookup = (new CityStateLookup())
        ->addZipCode('02108')
        ->addZipCode('10001', '1234', 'second');

    expect($lookup->getPostFields())->toBe([
        'ZipCode' => [
            ['@attributes' => ['ID' => 1], 'Zip5' => '02108'],
            ['@attributes' => ['ID' => 'second'], 'Zip5' => '10001', 'Zip4' => '1234'],
        ],
    ]);
});

it('builds domestic and international rate packages', function (): void {
    $package = (new RatePackage())
        ->setService(ServiceType::PRIORITY)
        ->setFirstClassMailType(MailType::PARCEL)
        ->setZipOrigination('02108')
        ->setZipDestination(10001)
        ->setPounds(2)
        ->setOunces('3')
        ->setContainer(RatePackage::CONTAINER_VARIABLE)
        ->setSize(RatePackage::SIZE_LARGE)
        ->setField('CustomField', 'value');
    $rate = (new Rate())
        ->addPackage($package)
        ->addPackage($package, 'named')
        ->addExtraOption('Insurance', '10')
        ->setInternationalCall(true);

    expect($package->getPackageInfo())->toBe([
        'Service' => 'PRIORITY',
        'FirstClassMailType' => 'PARCEL',
        'ZipOrigination' => '02108',
        'ZipDestination' => 10001,
        'Pounds' => 2,
        'Ounces' => '3',
        'Container' => RatePackage::CONTAINER_VARIABLE,
        'Size' => RatePackage::SIZE_LARGE,
        'CustomField' => 'value',
    ])->and($rate->getPostFields()['Package'][0]['@attributes']['ID'])->toBe(1)
        ->and($rate->getPostFields()['Package'][1]['@attributes']['ID'])->toBe('named')
        ->and($rate->getPostFields()['Insurance'])->toBe(['10'])
        ->and($rate->setInternationalCall(false))->toBe($rate)
        ->and($rate->getPostData()['API'])->toBe('RateV4');
});

it('builds route requests for service standards and delivery calculations', function (): void {
    $firstClass = (new FirstClassServiceStandards())->addRoute('02108', 10001);
    $priority = new PriorityMailServiceStandards();
    $priority->addRoute('02108', 10001);
    $delivery = (new ServiceDeliveryCalculator())
        ->addRoute(2, '02108', '10001')
        ->addRoute(3, '02108', '10001', '23-Dec-2026', '1230');

    expect($firstClass->getPostFields())->toBe(['OriginZip' => '02108', 'DestinationZip' => 10001])
        ->and($priority->getPostFields())->toBe(['OriginZip' => '02108', 'DestinationZip' => 10001])
        ->and($delivery->getPostFields())->toBe([
            'MailClass' => 3,
            'OriginZIP' => '02108',
            'DestinationZIP' => '10001',
            'AcceptDate' => '23-Dec-2026',
            'AcceptTime' => '1230',
        ]);
    $delivery->addRoute(2, '02108', '10001', null, '0900');
    expect($delivery->getPostFields())->toHaveKeys(['AcceptTime'])
        ->and($delivery->getPostFields())->not->toHaveKey('AcceptDate');
});

it('builds tracking requests with optional revision fields', function (): void {
    $tracking = (new TrackConfirm())->addPackage('9400111899223856928499');

    expect($tracking->getPostFields())->toBe([
        'TrackID' => [['@attributes' => ['ID' => '9400111899223856928499']]],
    ])->and($tracking->setRevision(1))->toBe($tracking)
        ->and($tracking->setClientIp('192.0.2.1'))->toBe($tracking)
        ->and($tracking->setSourceId('client'))->toBe($tracking)
        ->and($tracking->getPostFields())->toBe([
            'Revision' => '1',
            'ClientIp' => '192.0.2.1',
            'SourceId' => 'client',
            'TrackID' => [['@attributes' => ['ID' => '9400111899223856928499']]],
        ])
        ->and($tracking->setTestMode(true)->getEndpoint())->toBe('https://production.shippingapis.com/ShippingAPITest.dll');
});

it('creates priority labels and reads their response fields', function (): void {
    $label = (new PriorityLabel('', mockHttpClient(new Response(200, [], '<Result/>'))))
        ->setFromAddress('A', 'Sender', 'Company', '1 Main', 'Boston', 'MA', '02108')
        ->setToAddress('B', 'Receiver', '', '2 Main', 'Albany', 'NY', '10001')
        ->setWeightOunces('12');

    expect($label->createLabel())->toBe('<Result/>')
        ->and($label->getPostFields())->toHaveKeys([
            'Option', 'Revision', 'FromFirstName', 'ToFirstName', 'WeightInOunces', 'ImageType',
        ])
        ->and(array_key_exists('5:FromFirstName', $label->getPostFields()))->toBeFalse();

    $label->setArrayResponse(['ExpressMailLabelResponse' => [
        'EMConfirmationNumber' => 'tracking',
        'EMLabel' => 'label-data',
        'EMReceipt' => 'receipt-data',
    ]]);
    expect($label->getConfirmationNumber())->toBe('tracking')
        ->and($label->getLabelContents())->toBe('label-data')
        ->and($label->getReceiptContents())->toBe('receipt-data');
    $label->setArrayResponse(['ExpressMailLabelResponse' => []]);
    expect($label->getConfirmationNumber())->toBeFalse()
        ->and($label->getLabelContents())->toBeFalse()
        ->and($label->getReceiptContents())->toBeFalse();
    $label->setArrayResponse([]);
    expect($label->getConfirmationNumber())->toBeFalse();
});

it('creates open distribute labels and reads their response fields', function (): void {
    $label = (new OpenDistributeLabel('', mockHttpClient(new Response(200, [], '<Result/>'))))
        ->setFromAddress('A', 'Sender', 'Company', '1 Main', 'Boston', 'MA', '02108')
        ->setToAddress('Facility', '2 Main', 'Albany', 'NY', '10001')
        ->setWeightPounds(2)
        ->setWeightOunces(3)
        ->setField(3, 'CustomField', 'custom');

    expect($label->createLabel())->toBe('<Result/>')
        ->and($label->getPostFields())->toHaveKeys([
            'Revision', 'FromName', 'ToFacilityName', 'WeightInPounds', 'WeightInOunces', 'ImageType',
        ])
        ->and(array_key_exists('3:CustomField', $label->getPostFields()))->toBeFalse();

    $label->setArrayResponse(['OpenDistributePriorityV2.0Response' => [
        'OpenDistributePriorityNumber' => 'confirmation',
        'OpenDistributePriorityLabel' => 'label-data',
    ]]);
    expect($label->getConfirmationNumber())->toBe('confirmation')
        ->and($label->getLabelContents())->toBe('label-data');
    $label->setArrayResponse(['OpenDistributePriorityV2.0Response' => []]);
    expect($label->getConfirmationNumber())->toBeFalse()
        ->and($label->getLabelContents())->toBeFalse();
    $label->setArrayResponse([]);
    expect($label->getConfirmationNumber())->toBeFalse();
});

it('creates international labels for each API and reads response fields', function (): void {
    foreach (['ExpressMailIntl', 'PriorityMailIntl', 'FirstClassMailIntl'] as $apiVersion) {
        $client = new InternationalLabel('', mockHttpClient(new Response(200, [], '<Result/>')));
        $apiVersionProperty = new ReflectionProperty(InternationalLabel::class, 'apiVersion');
        $apiVersionProperty->setValue($client, $apiVersion);

        $client->addContent('Book', '12.00', '1', '2')
            ->setFromAddress('A', 'Sender', 'Company', '1 Main', 'Boston', 'MA', '02108')
            ->setToAddress('B', 'Receiver', '', '2 Main', 'London', 'Greater London', 'GB', 'SW1A')
            ->setWeightPounds(1)
            ->setWeightOunces(2);

        expect($client->createLabel())->toBe('<Result/>')
            ->and($client->getPostFields())->toHaveKeys(['ShippingContents', 'GrossPounds', 'GrossOunces', 'ContentType'])
            ->and(array_key_exists('31:ShippingContents', $client->getPostFields()))->toBeFalse();
    }

    $label = new InternationalLabel();
    $label->setArrayResponse(['ExpressMailIntlResponse' => [
        'BarcodeNumber' => 'barcode',
        'LabelImage' => 'label-data',
    ]]);
    expect($label->getConfirmationNumber())->toBe('barcode')
        ->and($label->getLabelContents())->toBe('label-data');
    $label->setArrayResponse(['ExpressMailIntlResponse' => []]);
    expect($label->getConfirmationNumber())->toBeFalse()
        ->and($label->getLabelContents())->toBeFalse();
    $label->setArrayResponse([]);
    expect($label->getConfirmationNumber())->toBeFalse();
});

it('uses USPS endpoints and sends requests through the configured client', function (): void {
    $responseXml = '<AddressValidateResponse><Address ID="1"><City>Boston</City></Address></AddressValidateResponse>';
    $client = new class('', mockHttpClient(new Response(200, [], $responseXml))) extends USPSBase {
        protected string $apiVersion = 'Verify';

        public function getPostFields(): array
        {
            return ['Address' => [['@attributes' => ['ID' => '1'], 'City' => 'Boston']]];
        }

        public function request(int $timeout = 60): string
        {
            return $this->doRequest($timeout);
        }

        public function findValue(array $array, string $key): mixed
        {
            return $this->getValueByKey($array, $key);
        }
    };

    expect($client->getEndpoint())->toBe(USPSBase::LIVE_API_URL)
        ->and($client->setTestMode(true)->getEndpoint())->toBe(USPSBase::TEST_API_URL)
        ->and($client->setTestMode(false)->setUsername('user')->setApiVersion('Verify'))->toBe($client)
        ->and($client->getPostData()['API'])->toBe('Verify')
        ->and($client->getPostData()['XML'])->toContain('USERID="user"')
        ->and($client->request(12))->toBe($responseXml)
        ->and($client->getHeaders()['http_code'])->toBe(200)
        ->and($client->getArrayResponse()['AddressValidateResponse']['Address']['City'])->toBe('Boston')
        ->and($client->isSuccess())->toBeTrue()
        ->and($client->findValue(['outer' => ['inner' => ['target' => 'found']]], 'target'))->toBe('found')
        ->and($client->findValue(['outer' => ['inner' => 0]], 'missing'))->toBeNull();
});

it('resets errors on each request and reports USPS and transport errors', function (): void {
    $errorClient = new class('', mockHttpClient(new Response(200, [], '<Error><Number>42</Number><Description>Rejected</Description></Error>'))) extends USPSBase {
        protected string $apiVersion = 'Verify';

        public function getPostFields(): array
        {
            return [];
        }

        public function request(): string
        {
            return $this->doRequest();
        }
    };
    $errorClient->setErrorCode(1)->setErrorMessage('old error');

    expect($errorClient->request())->toContain('<Error>')
        ->and($errorClient->isError())->toBeTrue()
        ->and($errorClient->getErrorCode())->toBe(42)
        ->and($errorClient->getErrorMessage())->toBe('Rejected');

    $transportClient = new class('', new \GuzzleHttp\Client([
        'handler' => \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
            new ConnectException('offline', new Request('POST', '/')),
        ])),
    ])) extends USPSBase {
        protected string $apiVersion = 'Verify';

        public function getPostFields(): array
        {
            return [];
        }

        public function request(): string
        {
            return $this->doRequest();
        }
    };

    expect($transportClient->request())->toBe('')
        ->and($transportClient->getHeaders())->toBe(['http_code' => 0])
        ->and($transportClient->getErrorMessage())->toBe('offline')
        ->and($transportClient->isError())->toBeTrue();
});

it('handles response setters, raw errors, and API response names', function (): void {
    $client = new class() extends USPSBase {
        protected string $apiVersion = 'TrackV2';

        public function getPostFields(): array
        {
            return [];
        }
    };
    expect($client->getResponseApiName())->toBe('TrackFieldResponse')
        ->and($client->setResponse(123))->toBe($client)
        ->and($client->getResponse())->toBe('')
        ->and($client->setResponse('<Error>failed</Error>'))->toBe($client)
        ->and($client->setHeaders(['http_code' => 200]))->toBe($client)
        ->and($client->isError())->toBeTrue()
        ->and($client->isSuccess())->toBeFalse()
        ->and($client->setArrayResponse(['Error' => 'failed']))->toBeNull()
        ->and($client->convertResponseToArray())->toBe(['Error' => 'failed'])
        ->and($client->setResponse(''))->toBe($client)
        ->and($client->convertResponseToArray())->toBe(['Error' => 'failed'])
        ->and($client->setErrorCode(5)->getErrorCode())->toBe(5)
        ->and($client->setErrorMessage('message')->getErrorMessage())->toBe('message');
});

it('uses the track endpoint override in both modes', function (): void {
    $tracking = new TrackConfirm();

    expect($tracking->getEndpoint())->toBe('https://production.shippingapis.com/ShippingAPI.dll')
        ->and($tracking->setTestMode(true)->getEndpoint())->toBe('https://production.shippingapis.com/ShippingAPITest.dll');
});

it('executes each API wrapper using mocked HTTP responses', function (): void {
    $xml = '<Result><Status>ok</Status></Result>';
    expect((new AddressVerify('', mockHttpClient(new Response(200, [], $xml))))->verify())->toBe($xml)
        ->and((new CityStateLookup('', mockHttpClient(new Response(200, [], $xml))))->lookup())->toBe($xml)
        ->and((new ZipCodeLookup('', mockHttpClient(new Response(200, [], $xml))))->lookup())->toBe($xml)
        ->and((new Rate('', mockHttpClient(new Response(200, [], $xml))))->getRate(5))->toBe($xml)
        ->and((new TrackConfirm('', mockHttpClient(new Response(200, [], $xml))))->getTracking())->toBe($xml)
        ->and((new FirstClassServiceStandards('', mockHttpClient(new Response(200, [], $xml))))->getServiceStandard())->toBe($xml)
        ->and((new PriorityMailServiceStandards('', mockHttpClient(new Response(200, [], $xml))))->getServiceStandard())->toBe($xml)
        ->and((new ServiceDeliveryCalculator('', mockHttpClient(new Response(200, [], $xml))))->getServiceDeliveryCalculation())->toBe($xml)
        ->and((new PriorityLabel('', mockHttpClient(new Response(200, [], $xml))))->createLabel())->toBe($xml)
        ->and((new OpenDistributeLabel('', mockHttpClient(new Response(200, [], $xml))))->createLabel())->toBe($xml)
        ->and((new InternationalLabel('', mockHttpClient(new Response(200, [], $xml))))->createLabel())->toBe($xml);
});
