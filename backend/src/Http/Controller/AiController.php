<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Ai\AiService;
use App\Http\Responder;
use App\Support\Time;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** The AI endpoints. They only produce suggestions: nothing here writes to the database. */
final class AiController
{
    public function __construct(
        private readonly AiService $service,
        private readonly Responder $responder,
    ) {
    }

    /** @param array<string, string> $args */
    public function status(ServerRequestInterface $request, array $args): ResponseInterface
    {
        return $this->responder->data($this->service->status());
    }

    /** @param array<string, string> $args */
    public function parseTask(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $v = Validator::forBody($this->body($request));
        $text = $v->string('text', 1, 2000);
        $today = $v->date('today');
        $timezoneName = $v->string('timezone', 1, 64, required: false, nullable: true);
        $timezone = null;
        if ($timezoneName !== null) {
            $timezone = Time::clientZone($timezoneName);
            if ($timezone === null) {
                $v->fail('timezone', 'Must be an IANA time zone such as Asia/Kolkata.');
            }
        }
        $v->throwIfInvalid();

        $result = $this->service->parseTask((string) $text, $today, $timezone);

        $data = ['suggestion' => $result->suggestion(), 'source' => $result->source];
        if ($result->model !== null) {
            $data['model'] = $result->model;
        }
        if ($result->warnings !== []) {
            $data['warnings'] = $result->warnings;
        }

        return $this->responder->data($data);
    }

    /** @param array<string, string> $args */
    public function suggest(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $v = Validator::forBody($this->body($request));
        $title = $v->string('title', 1, 200);
        $description = $v->string('description', 1, 5000, required: false, nullable: true);
        $v->throwIfInvalid();

        $result = $this->service->suggest((string) $title, $description);

        $data = [
            'priority' => $result->priority->value,
            'category' => $result->category?->value,
            'rationale' => $result->rationale,
            'source' => $result->source,
        ];
        if ($result->model !== null) {
            $data['model'] = $result->model;
        }

        return $this->responder->data($data);
    }

    /** @return array<array-key, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
