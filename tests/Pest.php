<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;

function mockHttpClient(ResponseInterface ...$responses): Client
{
    return new Client([
        'handler' => HandlerStack::create(new MockHandler($responses)),
    ]);
}
