<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Responder;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tests\Support\IntegrationTestCase;

/**
 * The always-on middleware of docs/architecture.md section 5.3, observed through the real application.
 * Two probe routes are added to the app: one that echoes the parsed body, one that throws.
 */
final class MiddlewarePipelineTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->addProbeRoutes();
    }

    private function addProbeRoutes(): void
    {
        // Slim binds route closures to the container, so they must not be static and capture what they need.
        $container = $this->container;
        $this->app->post('/api/_probe/echo', function (ServerRequestInterface $request) use ($container): ResponseInterface {
            return self::responder($container)->data($request->getParsedBody());
        });
        $this->app->get('/api/_probe/boom', function (): never {
            throw new RuntimeException("SELECT secret FROM users; at /srv/app/src/Hidden.php");
        });
    }

    private static function responder(ContainerInterface $container): Responder
    {
        $responder = $container->get(Responder::class);
        assert($responder instanceof Responder);

        return $responder;
    }

    // --- request id -------------------------------------------------------------------------------------------

    public function testAClientRequestIdIsEchoedAndUsedInTheErrorBody(): void
    {
        $response = $this->request('GET', '/api/nope', ['X-Request-Id' => 'client-req.123']);

        self::assertSame('client-req.123', $response->getHeaderLine('X-Request-Id'));
        $this->assertError($response, 404, 'not_found');
    }

    /** @return iterable<string, array{string}> */
    public static function unacceptableRequestIds(): iterable
    {
        yield 'too short' => ['abc'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'forbidden characters' => ['abc def<script>'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unacceptableRequestIds')]
    public function testAnUnacceptableRequestIdIsReplaced(string $supplied): void
    {
        $response = $this->request('GET', '/api/health', ['X-Request-Id' => $supplied]);

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $response->getHeaderLine('X-Request-Id'));
    }

    public function testEachRequestWithoutAnIdGetsADifferentOne(): void
    {
        $first = $this->request('GET', '/api/health')->getHeaderLine('X-Request-Id');
        $second = $this->request('GET', '/api/health')->getHeaderLine('X-Request-Id');

        self::assertNotSame($first, $second);
    }

    // --- access log ----------------------------------------------------------------------------------------------

    public function testOneAccessLogRecordWithoutQueryStringOrHeaders(): void
    {
        $this->boot(['LOG_LEVEL' => 'info']);
        $this->request('GET', '/api/health?token=secret-value', ['Authorization' => 'Bearer top-secret', 'X-Request-Id' => 'log-test-0001']);

        $records = array_values(array_filter($this->logs->getRecords(), static fn ($r): bool => $r->message === 'http.request'));
        self::assertCount(1, $records);
        $context = $records[0]->context;
        self::assertSame('GET', $context['method']);
        self::assertSame('/api/health', $context['path']);
        self::assertSame(200, $context['status']);
        self::assertSame('log-test-0001', $context['request_id']);
        self::assertSame('203.0.113.7', $context['ip']);
        self::assertIsInt($context['duration_ms']);
        self::assertStringNotContainsString('secret', json_encode($records[0]->context, JSON_THROW_ON_ERROR));
    }

    // --- security headers ----------------------------------------------------------------------------------------

    private const SECURITY_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'Cache-Control' => 'no-store',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    ];

    public function testSecurityHeadersAreOnSuccessAndOnEveryKindOfError(): void
    {
        $responses = [
            $this->request('GET', '/api/health'),
            $this->request('GET', '/api/nope'),
            $this->request('DELETE', '/api/health'),
            $this->request('POST', '/api/_probe/echo', ['Content-Type' => 'text/plain'], 'x'),
            $this->request('GET', '/api/_probe/boom'),
        ];

        foreach ($responses as $response) {
            foreach (self::SECURITY_HEADERS as $name => $value) {
                self::assertSame($value, $response->getHeaderLine($name), $name . ' on ' . $response->getStatusCode());
            }
            self::assertFalse($response->hasHeader('Strict-Transport-Security'));
        }
    }

    public function testHstsOnlyWhenTheSiteIsServedOverHttps(): void
    {
        $this->boot(['APP_URL' => 'https://tasks.example.com']);
        $this->addProbeRoutes();

        $response = $this->request('GET', '/api/nope');

        self::assertSame('max-age=31536000; includeSubDomains', $response->getHeaderLine('Strict-Transport-Security'));
    }

    // --- CORS -------------------------------------------------------------------------------------------------------

    public function testPreflightFromAnAllowedOriginIsAnswered(): void
    {
        $response = $this->request('OPTIONS', '/api/health', [
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
        ]);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('http://localhost:5173', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertSame('true', $response->getHeaderLine('Access-Control-Allow-Credentials'));
        self::assertSame('GET, POST, PUT, PATCH, DELETE, OPTIONS', $response->getHeaderLine('Access-Control-Allow-Methods'));
        self::assertSame('Authorization, Content-Type, X-Requested-With, X-Timezone, X-Request-Id', $response->getHeaderLine('Access-Control-Allow-Headers'));
        self::assertSame('600', $response->getHeaderLine('Access-Control-Max-Age'));
        self::assertSame('Origin', $response->getHeaderLine('Vary'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertNotSame('', $response->getHeaderLine('X-Request-Id'));
    }

    public function testPreflightFromAnUnknownOriginGetsNoCorsHeaders(): void
    {
        $response = $this->request('OPTIONS', '/api/health', [
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'GET',
        ]);

        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
        self::assertFalse($response->hasHeader('Access-Control-Allow-Credentials'));
        $this->assertError($response, 405, 'method_not_allowed');
    }

    public function testActualRequestsAndErrorsFromAnAllowedOriginCarryTheOriginAndExposedHeaders(): void
    {
        foreach (['/api/health', '/api/nope'] as $path) {
            $response = $this->request('GET', $path, ['Origin' => 'http://localhost:5173']);

            self::assertSame('http://localhost:5173', $response->getHeaderLine('Access-Control-Allow-Origin'), $path);
            self::assertSame('true', $response->getHeaderLine('Access-Control-Allow-Credentials'), $path);
            self::assertSame('Location, Retry-After, X-Request-Id', $response->getHeaderLine('Access-Control-Expose-Headers'), $path);
            self::assertSame('Origin', $response->getHeaderLine('Vary'), $path);
        }
    }

    public function testAnOriginThatOnlyResemblesAnAllowedOneIsNotAllowed(): void
    {
        foreach (['http://localhost:5173.evil.example', 'http://localhost:5174', 'HTTP://LOCALHOST:5173', 'null'] as $origin) {
            $response = $this->request('GET', '/api/health', ['Origin' => $origin]);

            self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'), $origin);
        }
    }

    public function testNoOriginHeaderMeansNoCorsHeaders(): void
    {
        self::assertFalse($this->request('GET', '/api/health')->hasHeader('Access-Control-Allow-Origin'));
    }

    // --- body limit ---------------------------------------------------------------------------------------------------

    public function testABodyOverTheLimitIsRejectedEvenWithoutAContentLengthHeader(): void
    {
        $this->boot(['REQUEST_MAX_BODY_BYTES' => '1024']);
        $this->addProbeRoutes();

        $over = json_encode(['pad' => str_repeat('a', 1100)], JSON_THROW_ON_ERROR);
        $response = $this->request('POST', '/api/_probe/echo', ['Content-Type' => 'application/json'], $over);

        $this->assertError($response, 413, 'payload_too_large');
    }

    public function testADeclaredContentLengthOverTheLimitIsRejectedBeforeReading(): void
    {
        $response = $this->request('POST', '/api/_probe/echo', ['Content-Type' => 'application/json', 'Content-Length' => '65537'], '{}');

        $this->assertError($response, 413, 'payload_too_large');
    }

    public function testABodyExactlyAtTheLimitIsAccepted(): void
    {
        $this->boot(['REQUEST_MAX_BODY_BYTES' => '1024']);
        $this->addProbeRoutes();

        $exact = '{"pad":"' . str_repeat('a', 1024 - strlen('{"pad":""}')) . '"}';
        self::assertSame(1024, strlen($exact));

        $response = $this->request('POST', '/api/_probe/echo', ['Content-Type' => 'application/json'], $exact);

        self::assertSame(200, $response->getStatusCode());
    }

    // --- JSON body ------------------------------------------------------------------------------------------------------

    public function testAJsonObjectIsParsedAndCharsetParametersAreAllowed(): void
    {
        $response = $this->request('POST', '/api/_probe/echo', ['Content-Type' => 'Application/JSON; charset=utf-8'], '{"title":"Zażółć","n":1}');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['data' => ['title' => 'Zażółć', 'n' => 1]], $this->json($response));
    }

    public function testAnEmptyBodyBecomesAnEmptyArrayWithoutAContentType(): void
    {
        $response = $this->request('POST', '/api/_probe/echo');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['data' => []], $this->json($response));
    }

    public function testAnEmptyJsonObjectIsAnObject(): void
    {
        $response = $this->request('POST', '/api/_probe/echo', ['Content-Type' => 'application/json'], '{}');

        self::assertSame(200, $response->getStatusCode());
    }

    public function testANonEmptyBodyWithAnotherContentTypeIs415(): void
    {
        foreach (['text/plain', 'application/x-www-form-urlencoded', ''] as $type) {
            $headers = $type === '' ? [] : ['Content-Type' => $type];

            $this->assertError($this->request('POST', '/api/_probe/echo', $headers, '{"a":1}'), 415, 'unsupported_media_type');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function malformedBodies(): iterable
    {
        yield 'truncated' => ['{"a":'];
        yield 'not json' => ['hello'];
        yield 'trailing comma' => ['{"a":1,}'];
        yield 'a list' => ['[1,2]'];
        yield 'an empty list' => ['[]'];
        yield 'a string' => ['"text"'];
        yield 'a number' => ['42'];
        yield 'null' => ['null'];
        yield 'nested too deeply' => [str_repeat('{"a":', 40) . '1' . str_repeat('}', 40)];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedBodies')]
    public function testMalformedJsonIs400(string $body): void
    {
        $this->assertError($this->request('POST', '/api/_probe/echo', ['Content-Type' => 'application/json'], $body), 400, 'malformed_json');
    }

    // --- client context ---------------------------------------------------------------------------------------------------

    public function testTheClientContextIsReadFromTheRequest(): void
    {
        $this->request('GET', '/api/health', ['X-Timezone' => 'Asia/Kolkata', 'User-Agent' => str_repeat('u', 300)], null, ['REMOTE_ADDR' => '198.51.100.9']);

        $context = $this->container->get(\App\Support\RequestContext::class);
        assert($context instanceof \App\Support\RequestContext);
        self::assertSame('Asia/Kolkata', $context->timezone->getName());
        self::assertSame('198.51.100.9', $context->ip);
        self::assertSame(255, strlen((string) $context->userAgent));
    }

    public function testForwardedForHeadersAreIgnored(): void
    {
        $this->request('GET', '/api/health', ['X-Forwarded-For' => '10.9.9.9']);

        $context = $this->container->get(\App\Support\RequestContext::class);
        assert($context instanceof \App\Support\RequestContext);
        self::assertSame('203.0.113.7', $context->ip);
    }

    /** @return iterable<string, array{string}> */
    public static function unusableTimezones(): iterable
    {
        yield 'unknown' => ['Mars/Olympus'];
        yield 'offset' => ['+05:30'];
        yield 'abbreviation' => ['EST'];
        yield 'garbage' => ["../../etc/passwd"];
        yield 'empty' => [''];
    }

    public function testABackwardCompatibleZoneNameIsAccepted(): void
    {
        $this->request('GET', '/api/health', ['X-Timezone' => 'Asia/Calcutta']);

        $context = $this->container->get(\App\Support\RequestContext::class);
        assert($context instanceof \App\Support\RequestContext);
        // The name may come back as Asia/Kolkata on a PHP build whose tz database dropped the legacy one. What matters
        // is that the visitor is not demoted to UTC and keeps India's rules (UTC+05:30, no daylight saving).
        self::assertNotSame('UTC', $context->timezone->getName());
        self::assertSame(19_800, $context->timezone->getOffset(new \DateTimeImmutable('2026-07-01 12:00:00 UTC')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusableTimezones')]
    public function testAnUnusableTimezoneMeansUtc(string $zone): void
    {
        $this->request('GET', '/api/health', ['X-Timezone' => $zone]);

        $context = $this->container->get(\App\Support\RequestContext::class);
        assert($context instanceof \App\Support\RequestContext);
        self::assertSame('UTC', $context->timezone->getName());
    }

    // --- error handling end to end ----------------------------------------------------------------------------------------------

    public function testAnUnknownRouteIsA404Envelope(): void
    {
        $this->assertError($this->request('GET', '/api/does-not-exist'), 404, 'not_found');
        $this->assertError($this->request('GET', '/elsewhere'), 404, 'not_found');
    }

    public function testAnUnexpectedExceptionIsOpaqueAndLoggedWithTheRequestId(): void
    {
        $response = $this->request('GET', '/api/_probe/boom', ['X-Request-Id' => 'boom-request-1']);

        $this->assertError($response, 500, 'internal_error');
        $body = (string) $response->getBody();
        self::assertStringNotContainsString('SELECT', $body);
        self::assertStringNotContainsString('Hidden.php', $body);
        self::assertStringNotContainsString('RuntimeException', $body);
        self::assertStringNotContainsString('trace', strtolower($body));

        $records = array_values(array_filter($this->logs->getRecords(), static fn ($r): bool => $r->message === 'http.unhandled'));
        self::assertCount(1, $records);
        self::assertSame('boom-request-1', $records[0]->extra['request_id']);
        self::assertInstanceOf(RuntimeException::class, $records[0]->context['exception']);
    }
}
