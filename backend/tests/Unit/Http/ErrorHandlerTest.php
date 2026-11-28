<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Exception\BadRequestException;
use App\Exception\ConflictException;
use App\Exception\ForbiddenException;
use App\Exception\HttpException;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;
use App\Exception\PayloadTooLargeException;
use App\Exception\ServiceUnavailableException;
use App\Exception\TooManyRequestsException;
use App\Exception\UnauthorizedException;
use App\Exception\UnsupportedMediaTypeException;
use App\Exception\ValidationException;
use App\Http\ErrorHandler;
use App\Http\Responder;
use App\Support\RequestContext;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Throwable;

final class ErrorHandlerTest extends TestCase
{
    private TestHandler $logs;
    private ErrorHandler $handler;

    protected function setUp(): void
    {
        $context = new RequestContext();
        $context->requestId = 'req-1234abcd';
        $this->logs = new TestHandler();
        $this->handler = new ErrorHandler(new Responder(new ResponseFactory(), $context), new Logger('test', [$this->logs]));
    }

    /** @return array{int, array<string, mixed>, array<string, string>} */
    private function handle(Throwable $e): array
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/x');
        $response = ($this->handler)($request, $e, false, false, false);
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        /** @var array<string, mixed> $body */
        return [$response->getStatusCode(), $body, $headers];
    }

    /** @return iterable<string, array{HttpException, int, string}> */
    public static function httpExceptions(): iterable
    {
        yield 'malformed json' => [new BadRequestException('malformed_json', 'x'), 400, 'malformed_json'];
        yield 'unauthorized' => [new UnauthorizedException('token_missing', 'x'), 401, 'token_missing'];
        yield 'forbidden' => [new ForbiddenException('x'), 403, 'forbidden'];
        yield 'csrf' => [new ForbiddenException('x', 'csrf_failed'), 403, 'csrf_failed'];
        yield 'not found' => [new NotFoundException(), 404, 'not_found'];
        yield 'method not allowed' => [new MethodNotAllowedException(['GET']), 405, 'method_not_allowed'];
        yield 'conflict' => [new ConflictException('last_admin_protected', 'x'), 409, 'last_admin_protected'];
        yield 'too large' => [new PayloadTooLargeException(10), 413, 'payload_too_large'];
        yield 'media type' => [new UnsupportedMediaTypeException(), 415, 'unsupported_media_type'];
        yield 'validation' => [new ValidationException(['title' => ['Title is required.']]), 422, 'validation_failed'];
        yield 'rate limited' => [new TooManyRequestsException(30), 429, 'too_many_requests'];
        yield 'unavailable' => [new ServiceUnavailableException(), 503, 'service_unavailable'];
        yield 'ai unavailable' => [new ServiceUnavailableException('x', 'ai_unavailable'), 503, 'ai_unavailable'];
    }

    #[DataProvider('httpExceptions')]
    public function testHttpExceptionsKeepTheirStatusAndCode(HttpException $e, int $status, string $code): void
    {
        [$actualStatus, $body, $headers] = $this->handle($e);

        self::assertSame($status, $actualStatus);
        self::assertSame($code, $body['error']['code']);
        self::assertSame('req-1234abcd', $body['error']['request_id']);
        self::assertSame('application/json; charset=utf-8', $headers['Content-Type']);
    }

    public function testClientErrorsAreNotLogged(): void
    {
        $this->handle(new NotFoundException());
        $this->handle(new ValidationException(['a' => ['b']]));

        self::assertCount(0, $this->logs->getRecords());
    }

    public function testFieldsAndHeadersOfTheExceptionReachTheResponse(): void
    {
        [, $validation] = $this->handle(new ValidationException(['title' => ['Title is required.']]));
        [, , $limited] = $this->handle(new TooManyRequestsException(42));
        [, , $unauthorized] = $this->handle(new UnauthorizedException('token_expired', 'x'));

        self::assertSame(['title' => ['Title is required.']], $validation['error']['fields']);
        self::assertSame('42', $limited['Retry-After']);
        self::assertSame('Bearer realm="task-manager-api", error="invalid_token"', $unauthorized['WWW-Authenticate']);
    }

    public function testFieldsAreOmittedWhenThereAreNone(): void
    {
        [, $body] = $this->handle(new NotFoundException());

        self::assertArrayNotHasKey('fields', $body['error']);
    }

    public function testSlimRoutingExceptionsBecomeTheJsonEnvelope(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/x');

        [$notFoundStatus, $notFound] = $this->handle(new HttpNotFoundException($request));
        $methodNotAllowed = new HttpMethodNotAllowedException($request);
        $methodNotAllowed->setAllowedMethods(['GET', 'POST']);
        [$methodStatus, $method, $headers] = $this->handle($methodNotAllowed);

        self::assertSame(404, $notFoundStatus);
        self::assertSame('not_found', $notFound['error']['code']);
        self::assertSame(405, $methodStatus);
        self::assertSame('method_not_allowed', $method['error']['code']);
        self::assertSame('GET, POST', $headers['Allow']);
    }

    /** @return iterable<string, array{string}> */
    public static function connectionFailures(): iterable
    {
        yield 'refused' => ['SQLSTATE[HY000] [2002] Connection refused'];
        yield 'gone away' => ['SQLSTATE[HY000] [2006] MySQL server has gone away'];
        yield 'lost' => ['SQLSTATE[HY000] [2013] Lost connection to MySQL server during query'];
    }

    #[DataProvider('connectionFailures')]
    public function testDatabaseConnectionFailuresAreA503AndLogged(string $message): void
    {
        [$status, $body] = $this->handle(new PDOException($message));

        self::assertSame(503, $status);
        self::assertSame('service_unavailable', $body['error']['code']);
        self::assertTrue($this->logs->hasErrorThatContains('database.unreachable'));
    }

    public function testOtherDatabaseErrorsAreA500(): void
    {
        [$status, $body] = $this->handle(new PDOException('SQLSTATE[42S02]: Base table or view not found'));

        self::assertSame(500, $status);
        self::assertSame('internal_error', $body['error']['code']);
    }

    public function testUnexpectedExceptionsAreOpaqueInTheResponseAndFullyLogged(): void
    {
        $e = new RuntimeException("SELECT * FROM users WHERE email = 'a@b.c' failed in /srv/app/src/Secret.php");

        [$status, $body] = $this->handle($e);

        self::assertSame(500, $status);
        self::assertSame('internal_error', $body['error']['code']);
        $encoded = json_encode($body, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('SELECT', $encoded);
        self::assertStringNotContainsString('Secret.php', $encoded);
        self::assertStringNotContainsString('RuntimeException', $encoded);
        self::assertTrue($this->logs->hasErrorThatContains('http.unhandled'));
        $records = $this->logs->getRecords();
        self::assertSame($e, $records[0]->context['exception']);
    }

    public function testServerSideHttpExceptionsAreLogged(): void
    {
        $this->handle(new ServiceUnavailableException());

        self::assertTrue($this->logs->hasErrorThatContains('http.error'));
    }
}
