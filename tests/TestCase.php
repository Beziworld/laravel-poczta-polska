<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Tests;

use Beziworld\PocztaPolska\PocztaPolskaServiceProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string SANDBOX = 'https://int-e-nadawca.api.poczta-polska.pl/websrv/';

    public const string PRODUCTION = 'https://e-nadawca.api.poczta-polska.pl/websrv/';

    public const string TRACKING = 'https://tt.poczta-polska.pl/Sledzenie/services/Sledzenie';

    public const string EN_NS = 'http://e-nadawca.poczta-polska.pl';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [PocztaPolskaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('poczta-polska.username', 'sklep');
        $app['config']->set('poczta-polska.password', 'Haslo123');
        $app['config']->set('poczta-polska.sandbox', true);
        $app['config']->set('poczta-polska.posting_office', '260578');
    }

    /**
     * Wraps the content of an e-Nadawca response element in a SOAP envelope.
     */
    public static function en(string $operation, string $content = ''): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="'
            . self::EN_NS . '"><SOAP-ENV:Body><ns1:' . $operation . 'Response>' . $content . '</ns1:' . $operation . 'Response></SOAP-ENV:Body></SOAP-ENV:Envelope>';
    }

    /**
     * Wraps the content of a tracking response element in a SOAP envelope, as returned by the Axis2 service.
     */
    public static function tt(string $operation, string $content): string
    {
        return '<?xml version=\'1.0\' encoding=\'utf-8\'?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><ns:'
            . $operation . 'Response xmlns:ns="http://sledzenie.pocztapolska.pl"><ns:return xmlns:ax21="http://ws.sledzenie.pocztapolska.pl/xsd" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . $content . '</ns:return></ns:' . $operation . 'Response></soapenv:Body></soapenv:Envelope>';
    }

    public static function fault(string $message, string $code = 'soapenv:Server'): string
    {
        return '<?xml version="1.0"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><soapenv:Fault><faultcode>'
            . $code . '</faultcode><faultstring>' . $message . '</faultstring></soapenv:Fault></soapenv:Body></soapenv:Envelope>';
    }

    /**
     * Fakes e-Nadawca responses per operation, selected by the SOAPAction header.
     *
     * @param array<string, string> $responses Operation name to response body.
     */
    public static function fakeEn(array $responses): void
    {
        Http::fake(static function (Request $request) use ($responses) {
            $action = $request->header('SOAPAction')[0] ?? '';
            $operation = substr($action, strlen(self::EN_NS) + 1);

            return isset($responses[$operation])
                ? Http::response($responses[$operation], 200, ['Content-Type' => 'text/xml'])
                : Http::response(self::fault('Unexpected operation ' . $operation), 500);
        });
    }

    /**
     * Loads the request body as DOM for XPath assertions.
     */
    public static function xpath(Request $request): \DOMXPath
    {
        $document = new \DOMDocument();
        $document->loadXML($request->body());
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('soapenv', 'http://schemas.xmlsoap.org/soap/envelope/');
        $xpath->registerNamespace('ns1', self::EN_NS);
        $xpath->registerNamespace('sle', 'http://sledzenie.pocztapolska.pl');
        $xpath->registerNamespace('xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $xpath->registerNamespace('wsse', 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd');
        $xpath->registerNamespace('wsu', 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd');

        return $xpath;
    }

    /**
     * String value of the first node matching an XPath expression in the request body.
     */
    public static function at(Request $request, string $expression): string
    {
        return (string) self::xpath($request)->evaluate('string(' . $expression . ')');
    }
}
