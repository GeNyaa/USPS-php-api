<?php

use USPS\XML2Array;
use USPS\XMLParser;

it('converts arrays with attributes, values, booleans, repeated nodes, and CDATA to XML', function (): void {
    $document = XMLParser::createXML('Root', [
        '@attributes' => ['id' => 7, 'active' => true],
        'Name' => ['@value' => 'A & B'],
        'Note' => ['@cdata' => '<raw>'],
        'Enabled' => false,
        'Items' => [
            ['@value' => 'first'],
            ['@value' => 'second'],
        ],
    ]);

    expect($document->saveXML())->toContain('id="7"')
        ->toContain('active="true"')
        ->toContain('A &amp; B')
        ->toContain('<![CDATA[<raw>]]>')
        ->toContain('<Enabled>false</Enabled>')
        ->toContain('<Items>first</Items>')
        ->toContain('<Items>second</Items>');
});

it('supports explicit XML document settings and scalar root values', function (): void {
    XMLParser::init('1.0', 'UTF-8', false);
    $document = XMLParser::createXML('Root', 'text');

    expect($document)->toBeInstanceOf(\DOMDocument::class)
        ->and($document->formatOutput)->toBeFalse()
        ->and($document->saveXML())->toContain('<Root>text</Root>');
});

it('returns immediately for explicit values and CDATA nodes', function (): void {
    $value = XMLParser::createXML('Value', ['@value' => 'text', 'Ignored' => 'item']);
    $cdata = XMLParser::createXML('Data', ['@cdata' => 'raw']);

    expect($value->saveXML())->toContain('<Value>text</Value>')
        ->not->toContain('Ignored')
        ->and($cdata->saveXML())->toContain('<![CDATA[raw]]>');
});

it('rejects invalid XML element and attribute names', function (): void {
    XMLParser::init();
    expect(fn () => XMLParser::createXML('Root', ['1bad' => 'value']))
        ->toThrow(\Exception::class, 'Illegal character in tag name');

    XMLParser::init();
    expect(fn () => XMLParser::createXML('Root', [
        '@attributes' => ['1bad' => 'value'],
    ]))->toThrow(\Exception::class, 'Illegal character in attribute name');

    expect(fn () => XMLParser::createXML('Root', [
        '@attributes' => ['id' => []],
    ]))->toThrow(\UnexpectedValueException::class, 'XML values must be scalar or stringable');
});

it('converts XML strings and DOM documents to arrays with attributes and repeated nodes', function (): void {
    $xml = '<Root id="7"><Name> Alice </Name><Empty/><Items>first</Items><Items>second</Items><Data><![CDATA[ raw ]]></Data></Root>';
    $array = XML2Array::createArray($xml);

    expect($array)->toBe([
        'Root' => [
            'Name' => 'Alice',
            'Empty' => '',
            'Items' => ['first', 'second'],
            'Data' => ['@cdata' => 'raw'],
            '@attributes' => ['id' => '7'],
        ],
    ]);

    $document = new DOMDocument();
    $document->loadXML('<Single><Child id="1">value</Child></Single>');
    expect(XML2Array::createArray($document))->toBe([
        'Single' => ['Child' => ['@value' => 'value', '@attributes' => ['id' => '1']]],
    ]);
});

it('rejects DOM documents without a root element', function (): void {
    expect(fn () => XML2Array::createArray(new DOMDocument()))
        ->toThrow(\Exception::class, 'XML document has no root element');
});

it('converts child elements after text nodes', function (): void {
    expect(XML2Array::createArray('<Root>text<Child>value</Child></Root>'))
        ->toBe(['Root' => ['Child' => 'value']]);
});

it('rejects invalid XML input and unsupported objects', function (): void {
    $previous = libxml_use_internal_errors(true);
    expect(fn () => XML2Array::createArray('<Root>'))
        ->toThrow(\Exception::class, 'Error parsing the XML string');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    expect(fn () => XML2Array::createArray(new stdClass()))
        ->toThrow(\Exception::class, 'should be of type: DOMDocument');
});

it('ignores comments while converting document children', function (): void {
    expect(XML2Array::createArray('<Root><!-- note --></Root>'))->toBe(['Root' => '']);
});
