<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Support;

use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Minimal SOAP 1.1 document/literal serializer and parser.
 *
 * Requests are built from plain arrays: a list under a key becomes repeated
 * elements with that name, booleans become "true"/"false" and nulls are
 * skipped. Keys starting with "@" become attributes of the enclosing
 * element, and the special key "@xsi:type" sets the schema type of an
 * element derived from an abstract type (the value is resolved against the
 * operation namespace). Responses are converted back into arrays keyed by
 * local element names, with attributes under "@"-prefixed keys; repeated
 * siblings become lists. ext-soap is not required, and the transport is the
 * Laravel HTTP client, which keeps calls fakeable.
 */
final class Soap
{
    public const string ENVELOPE_NS = 'http://schemas.xmlsoap.org/soap/envelope/';

    public const string XSI_NS = 'http://www.w3.org/2001/XMLSchema-instance';

    public const string WSSE_NS = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

    public const string WSU_NS = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd';

    public const string PASSWORD_TEXT = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText';

    private const string PREFIX = 'ns1';

    /**
     * Builds a SOAP 1.1 envelope.
     *
     * @param string|null $operation Name of the body element; null produces an empty body.
     * @param array<array-key, mixed> $parameters
     * @param bool $qualified Whether child elements belong to the operation namespace.
     * @param array{username: string, password: string, created?: DateTimeInterface|null}|null $usernameToken WS-Security UsernameToken with a plain text password.
     */
    public static function envelope(string $namespace, ?string $operation, array $parameters = [], bool $qualified = false, ?array $usernameToken = null): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $envelope = $document->createElementNS(self::ENVELOPE_NS, 'soapenv:Envelope');
        $document->appendChild($envelope);

        if ($usernameToken !== null) {
            self::securityHeader($document, $envelope, $usernameToken);
        }

        $body = $document->createElementNS(self::ENVELOPE_NS, 'soapenv:Body');
        $envelope->appendChild($body);

        if ($operation !== null) {
            $root = $document->createElementNS($namespace, self::PREFIX . ':' . $operation);
            $body->appendChild($root);
            self::append($document, $root, $parameters, $qualified ? $namespace : null);
        }

        return (string) $document->saveXML();
    }

    /**
     * Parses a SOAP response and returns the content of its first body element.
     *
     * @return array{fault: array{code: string, message: string, detail: mixed}|null, body: array<array-key, mixed>}
     */
    public static function parse(string $xml): array
    {
        $document = new DOMDocument();

        if ($xml === '' || ! @$document->loadXML($xml, LIBXML_NONET)) {
            return ['fault' => ['code' => 'Client', 'message' => 'The response is not valid XML.', 'detail' => null], 'body' => []];
        }

        $body = null;

        foreach ($document->getElementsByTagNameNS(self::ENVELOPE_NS, 'Body') as $candidate) {
            $body = $candidate;

            break;
        }

        $content = $body !== null ? self::firstElement($body) : null;

        if ($content === null) {
            return ['fault' => ['code' => 'Client', 'message' => 'The response has no SOAP body.', 'detail' => null], 'body' => []];
        }

        if ($content->localName === 'Fault') {
            $fault = self::toArray($content);
            $fault = is_array($fault) ? $fault : [];

            return [
                'fault' => [
                    'code' => is_string($fault['faultcode'] ?? null) ? $fault['faultcode'] : 'Server',
                    'message' => is_string($fault['faultstring'] ?? null) ? trim($fault['faultstring']) : 'SOAP fault',
                    'detail' => $fault['detail'] ?? null,
                ],
                'body' => [],
            ];
        }

        $value = self::toArray($content);

        return ['fault' => null, 'body' => is_array($value) ? $value : ['value' => $value]];
    }

    /**
     * Normalises a node that may hold one element or a list of repeated elements into a list.
     *
     * @param string|null $child Key of the repeated element inside the node; null when the node itself is the value.
     * @return list<array<array-key, mixed>>
     */
    public static function items(mixed $node, ?string $child = null): array
    {
        if ($child !== null) {
            $node = is_array($node) ? ($node[$child] ?? null) : null;
        }

        if (! is_array($node)) {
            return [];
        }

        $list = array_is_list($node) ? $node : [$node];

        return array_values(array_filter($list, is_array(...)));
    }

    /**
     * Normalises a value that may hold one scalar or a list of scalars into a list of strings.
     *
     * @return list<string>
     */
    public static function strings(mixed $values): array
    {
        $values = is_array($values) ? $values : [$values];

        return array_values(array_map(strval(...), array_filter($values, is_scalar(...))));
    }

    /**
     * Reads a trimmed, non-empty string from a parsed node.
     *
     * @param array<array-key, mixed> $node
     */
    public static function string(array $node, string $key): ?string
    {
        $value = $node[$key] ?? null;

        if (is_array($value) && is_scalar($value['#text'] ?? null)) {
            $value = $value['#text'];
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /**
     * @param array<array-key, mixed> $node
     */
    public static function int(array $node, string $key): ?int
    {
        $value = self::string($node, $key);

        return $value !== null && is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param array<array-key, mixed> $node
     */
    public static function float(array $node, string $key): ?float
    {
        $value = self::string($node, $key);

        return $value !== null && is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param array<array-key, mixed> $node
     */
    public static function bool(array $node, string $key): ?bool
    {
        $value = self::string($node, $key);

        return $value === null ? null : in_array(strtolower($value), ['true', '1'], true);
    }

    /**
     * Appends a WS-Security header; every node is attached before its children are created so that namespaces are declared once.
     *
     * @param array{username: string, password: string, created?: DateTimeInterface|null} $token
     */
    private static function securityHeader(DOMDocument $document, DOMElement $envelope, array $token): void
    {
        $header = $envelope->appendChild($document->createElementNS(self::ENVELOPE_NS, 'soapenv:Header'));
        $security = $header->appendChild($document->createElementNS(self::WSSE_NS, 'wsse:Security'));
        $security->setAttributeNS(self::ENVELOPE_NS, 'soapenv:mustUnderstand', '1');
        $usernameToken = $security->appendChild($document->createElementNS(self::WSSE_NS, 'wsse:UsernameToken'));
        $usernameToken->appendChild($document->createElementNS(self::WSSE_NS, 'wsse:Username'))->appendChild($document->createTextNode($token['username']));

        $password = $usernameToken->appendChild($document->createElementNS(self::WSSE_NS, 'wsse:Password'));
        $password->setAttribute('Type', self::PASSWORD_TEXT);
        $password->appendChild($document->createTextNode($token['password']));

        $created = $token['created'] ?? null;

        if ($created !== null) {
            $timestamp = \DateTimeImmutable::createFromInterface($created)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
            $usernameToken->appendChild($document->createElementNS(self::WSU_NS, 'wsu:Created'))->appendChild($document->createTextNode($timestamp));
        }
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function append(DOMDocument $document, DOMElement $parent, array $values, ?string $namespace): void
    {
        foreach ($values as $name => $value) {
            $name = (string) $name;

            if ($value === null) {
                continue;
            }

            if (str_starts_with($name, '@')) {
                self::attribute($parent, substr($name, 1), $value);

                continue;
            }

            if (is_array($value) && $value !== [] && array_is_list($value)) {
                foreach ($value as $item) {
                    self::appendOne($document, $parent, $name, $item, $namespace);
                }

                continue;
            }

            self::appendOne($document, $parent, $name, $value, $namespace);
        }
    }

    private static function appendOne(DOMDocument $document, DOMElement $parent, string $name, mixed $value, ?string $namespace): void
    {
        if ($value === null) {
            return;
        }

        $element = $namespace !== null ? $document->createElementNS($namespace, self::PREFIX . ':' . $name) : $document->createElement($name);
        $parent->appendChild($element);

        if (is_array($value)) {
            self::append($document, $element, $value, $namespace);

            return;
        }

        $element->appendChild($document->createTextNode(self::text($value)));
    }

    private static function attribute(DOMElement $element, string $name, mixed $value): void
    {
        if ($name === 'xsi:type') {
            $element->setAttributeNS(self::XSI_NS, 'xsi:type', self::PREFIX . ':' . self::text($value));

            return;
        }

        $element->setAttribute($name, self::text($value));
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
            is_scalar($value) => (string) $value,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }

    private static function firstElement(DOMNode $node): ?DOMElement
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @return array<array-key, mixed>|string|null
     */
    private static function toArray(DOMElement $element): array|string|null
    {
        $attributes = [];

        foreach ($element->attributes as $attribute) {
            if ($attribute->namespaceURI === self::XSI_NS) {
                continue;
            }

            $attributes['@' . $attribute->localName] = $attribute->value;
        }

        $children = [];

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = $child;
            }
        }

        if ($children === []) {
            if ($element->getAttributeNS(self::XSI_NS, 'nil') === 'true') {
                return $attributes === [] ? null : $attributes;
            }

            if ($attributes === []) {
                return $element->textContent;
            }

            if (trim($element->textContent) !== '') {
                $attributes['#text'] = $element->textContent;
            }

            return $attributes;
        }

        $grouped = [];

        foreach ($children as $child) {
            $grouped[(string) $child->localName][] = self::toArray($child);
        }

        return $attributes + array_map(static fn(array $values): mixed => count($values) > 1 ? $values : $values[0], $grouped);
    }
}
