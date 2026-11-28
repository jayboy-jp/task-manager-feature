<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\Request\TaskScopeQuery;
use App\Http\RequestAttributes;
use App\Http\Responder;
use App\Service\TaskStatsService;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** GET /tasks/stats: dashboard counters, same visibility rules as the task list. */
final class TaskStatsController
{
    public function __construct(
        private readonly TaskStatsService $service,
        private readonly Responder $responder,
    ) {
    }

    /** @param array<string, string> $args */
    public function show(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $query = Validator::forQuery($request->getQueryParams());
        $scope = TaskScopeQuery::read($query);
        $query->throwIfInvalid();

        return $this->responder->data(
            $this->service->stats(RequestAttributes::user($request), $scope->scope, $scope->ownerId),
        );
    }
}
