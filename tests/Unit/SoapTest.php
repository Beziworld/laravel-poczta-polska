<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Support\Soap;
use Carbon\CarbonImmutable;

it('serialises nested arrays, lists, booleans, floats and enums with unqualified children', function (): void {
    $xml = Soap::envelope('urn:test', 'op', [
        'a' => ['b' => 'x & y', 'flag' => false, 'skip' => null, 'amount' => 10.5, 'whole' => 3.0, 'format' => PocztexFormat::XXL],
        'guid' => ['1', '2'],
        'empty' => [],
    ]);

    expect($xml)->toContain('<ns1:op xmlns:ns1="urn:test"><a><b>x &amp; y</b><flag>false</flag><amount>10.5</amount><whole>3</whole><format>2XL</format></a><guid>1</guid><guid>2</guid><empty/></ns1:op>');
});

it('writes "@" keys as attributes and resolves xsi:type against the operation namespace', function (): void {
    $xml = Soap::envelope('urn:test', 'addShipment', [
        'przesylki' => [['@xsi:type' => 'pocztex2021KurierType', '@guid' => 'G1', '@skip' => null, 'adres' => ['@nazwa' => 'Jan', '@miasto' => 'Łódź'], 'ostroznie' => true]],
    ]);

    expect($xml)->toContain('<przesylki xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="ns1:pocztex2021KurierType" guid="G1"><adres nazwa="Jan" miasto="Łódź"/><ostroznie>true</ostroznie></przesylki>')
        ->not->toContain('skip');
});

it('qualifies children with the namespace when requested', function (): void {
    expect(Soap::envelope('urn:test', 'op', ['a' => '1'], qualified: true))->toContain('<ns1:op xmlns:ns1="urn:test"><ns1:a>1</ns1:a></ns1:op>');
});

it('adds a WS-Security UsernameToken header and supports an empty body', function (): void {
    $xml = Soap::envelope('urn:test', null, [], usernameToken: ['username' => 'user', 'password' => 'p<ss', 'created' => CarbonImmutable::parse('2026-11-04 18:00:00', 'Europe/Warsaw')]);

    expect($xml)->toContain('<soapenv:Header><wsse:Security xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd" soapenv:mustUnderstand="1">')
        ->toContain('<wsse:Username>user</wsse:Username>')
        ->toContain('<wsse:Password Type="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText">p&lt;ss</wsse:Password>')
        ->toContain('>2026-11-04T17:00:00.000Z</wsu:Created>')
        ->toContain('<soapenv:Body/>');
});

it('parses attributes, text with attributes, nil values and repeated elements', function (): void {
    $parsed = Soap::parse('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><s:Body><r>'
        . '<retval guid="A" numerNadania="PX1"><error errorNumber="0" errorDesc="info"/></retval><retval guid="B"/>'
        . '<x xsi:type="t:X">1</x><y xsi:nil="true"/><z code="7">text</z></r></s:Body></s:Envelope>');

    expect($parsed['fault'])->toBeNull()
        ->and($parsed['body']['retval'])->toBe([
            ['@guid' => 'A', '@numerNadania' => 'PX1', 'error' => ['@errorNumber' => '0', '@errorDesc' => 'info']],
            ['@guid' => 'B'],
        ])
        ->and($parsed['body']['x'])->toBe('1')
        ->and($parsed['body']['y'])->toBeNull()
        ->and($parsed['body']['z'])->toBe(['@code' => '7', '#text' => 'text'])
        ->and(Soap::string($parsed['body'], 'z'))->toBe('text');
});

it('normalises single and repeated elements into lists and reads typed values', function (): void {
    expect(Soap::items(['item' => ['k' => 'v']], 'item'))->toBe([['k' => 'v']])
        ->and(Soap::items(['item' => [['k' => 1], ['k' => 2]]], 'item'))->toBe([['k' => 1], ['k' => 2]])
        ->and(Soap::items('text'))->toBe([])
        ->and(Soap::items(['item' => 'scalar'], 'item'))->toBe([])
        ->and(Soap::strings('a'))->toBe(['a'])
        ->and(Soap::strings(['a', 'b']))->toBe(['a', 'b'])
        ->and(Soap::int(['n' => ' 12 '], 'n'))->toBe(12)
        ->and(Soap::int(['n' => 'x'], 'n'))->toBeNull()
        ->and(Soap::float(['n' => '1.5'], 'n'))->toBe(1.5)
        ->and(Soap::bool(['b' => 'true'], 'b'))->toBeTrue()
        ->and(Soap::bool(['b' => 'false'], 'b'))->toBeFalse()
        ->and(Soap::bool([], 'b'))->toBeNull()
        ->and(Soap::string(['s' => '  '], 's'))->toBeNull();
});

it('reports faults, empty bodies and invalid XML', function (): void {
    expect(Soap::parse('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body/></s:Envelope>')['fault']['message'] ?? null)->toBe('The response has no SOAP body.')
        ->and(Soap::parse('')['fault']['message'] ?? null)->toBe('The response is not valid XML.')
        ->and(Soap::parse('<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><s:Fault><faultcode>s:Client</faultcode><faultstring> Boom </faultstring></s:Fault></s:Body></s:Envelope>')['fault'])
        ->toBe(['code' => 's:Client', 'message' => 'Boom', 'detail' => null]);
});
