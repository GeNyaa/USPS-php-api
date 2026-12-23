<?php

namespace USPS;

/*
 * XML2Array: A class to convert XML to array in PHP
 * It returns the array which can be converted back to XML using the Array2XML script
 * It takes an XML string or a DOMDocument object as an input.
 *
 * See Array2XML: http://www.lalit.org/lab/convert-php-array-to-xml-with-attributes
 *
 * Author : Lalit Patel
 * Website: http://www.lalit.org/lab/convert-xml-to-array-in-php-xml2array
 * License: Apache License 2.0
 *          http://www.apache.org/licenses/LICENSE-2.0
 * Version: 0.1 (07 Dec 2011)
 * Version: 0.2 (04 Mar 2012)
 *          Fixed typo 'DomDocument' to 'DOMDocument'
 *
 * Usage:
 *       $array = XML2Array::createArray($xml);
 */

use DOMDocument;
use DOMElement;
use DOMNode;
use Exception;

class XML2Array
{
    private static ?DOMDocument $xml = null;

    /** Initialize the root XML node [optional]. */
    public static function init(string $version = '1.0', string $encoding = 'UTF-8', bool $format_output = true): void
    {
        self::$xml = new DOMDocument($version, $encoding);
        self::$xml->formatOutput = $format_output;
    }

    /**
     * Convert an XML string or DOMDocument to an Array.
     *
     * @param mixed $input_xml XML string or DOMDocument
     *
     * @throws Exception
     *
     * @return array<string, mixed>
     */
    public static function &createArray(mixed $input_xml): array
    {
        $xml = self::getXMLRoot();

        if (is_string($input_xml)) {
            $parsed = $xml->loadXML($input_xml);
            if (!$parsed) {
                throw new Exception('[XML2Array] Error parsing the XML string.');
            }
        } else {
            if (!$input_xml instanceof DOMDocument) {
                throw new Exception('[XML2Array] The input XML object should be of type: DOMDocument.');
            }
            $xml = self::$xml = $input_xml;
        }

        $documentElement = $xml->documentElement;
        if ($documentElement === null) {
            throw new Exception('[XML2Array] The XML document has no root element.');
        }

        $array = [];
        $array[$documentElement->tagName] = self::convert($documentElement);

        self::$xml = null;    // clear the xml node in the class for 2nd time use.

        return $array;
    }

    /** Convert a DOM node to the corresponding PHP array or scalar value. */
    private static function &convert(DOMNode $node): mixed
    {
        $output = [];

        switch ($node->nodeType) {
            case XML_CDATA_SECTION_NODE:
                $output['@cdata'] = trim($node->textContent);
                break;

            case XML_TEXT_NODE:
                $output = trim($node->textContent);
                break;

            case XML_ELEMENT_NODE:
                // for each child node, call the covert function recursively
                foreach ($node->childNodes as $child) {
                    $v = self::convert($child);
                    if ($child instanceof DOMElement) {
                        $t = $child->tagName;

                        if (!is_array($output)) {
                            $output = [];
                        }

                        // assume more nodes of same kind are coming
                        if (!isset($output[$t]) || !is_array($output[$t])) {
                            $output[$t] = [];
                        }

                        $output[$t][] = $v;
                    } else {
                        //check if it is not an empty text node
                        if ($v !== '') {
                            $output = $v;
                        }
                    }
                }

                if (is_array($output)) {
                    // if only one node of its kind, assign it directly instead if array($value);
                    foreach ($output as $t => $v) {
                        if (is_array($v) && count($v) == 1) {
                            $output[$t] = $v[0];
                        }
                    }
                    if (empty($output)) {
                        //for empty nodes
                        $output = '';
                    }
                }

                // loop through the attributes and collect them
                if ($node instanceof DOMElement && $node->hasAttributes()) {
                    $a = [];
                    foreach ($node->attributes as $attrNode) {
                        $a[$attrNode->nodeName] = $attrNode->nodeValue;
                    }
                    // if its an leaf node, store the value in @value instead of directly storing it.
                    if (!is_array($output)) {
                        $output = ['@value' => $output];
                    }
                    /** @var array<array-key, mixed> $output */
                    $output['@attributes'] = $a;
                }
                break;
        }

        return $output;
    }

    /**
     * Get the root XML node, if there isn't one, create it.
     *
     * @return DOMDocument
     */
    private static function getXMLRoot(): DOMDocument
    {
        if (self::$xml === null) {
            self::init();
        }

        return self::$xml ?? throw new Exception('[XML2Array] Unable to initialize the XML document.');
    }
}
