<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\Task;
use App\Http\Presenter\TaskPresenter;
use App\Http\Request\TaskInput;
use App\Http\Request\TaskInputMode;
use App\Http\Request\TaskQueryParser;
use App\Http\RequestAttributes;
use App\Http\Responder;
use App\Service\TaskService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Task CRUD. Thin on purpose: parse, call one service method, present. Authorization lives in TaskService. */
final class TaskController
{
    public function __construct(
        private readonly TaskService $service,
        private readonly TaskQueryParser $queryParser,
        private readonly TaskPresenter $presenter,
        private readonly Responder $responder,
    ) {
    }

    /** @param array<string, string> $args */
    public function index(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $actor = RequestAttributes::user($request);
        $query = $this->queryParser->parse($request->getQueryParams());

        $page = $this->service->list($actor, $query);
        $today = $this->service->today();

        return $this->responder->data(
            array_map(fn (Task $task): array => $this->presenter->present($task, $actor->isAdmin(), $today), $page->tasks),
            $query->pagination->meta($page->total) + ['status_counts' => $page->statusCounts],
        );
    }

    /** @param array<string, string> $args */
    public function store(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $actor = RequestAttributes::user($request);
        $input = TaskInput::fromBody($this->body($request), TaskInputMode::Create);

        $task = $this->service->create($actor, $input);

        return $this->responder->created($this->present($task, $actor->isAdmin()), '/api/tasks/' . $task->id);
    }

    /** @param array<string, string> $args */
    public function show(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $actor = RequestAttributes::user($request);

        return $this->responder->data($this->present($this->service->get($actor, (int) $args['id']), $actor->isAdmin()));
    }

    /** @param array<string, string> $args */
    public function replace(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $actor = RequestAttributes::user($request);
        $input = TaskInput::fromBody($this->body($request), TaskInputMode::Replace);

        return $this->responder->data(
            $this->present($this->service->replace($actor, (int) $args['id'], $input), $actor->isAdmin()),
        );
    }

    /** @param array<string, string> $args */
    public function update(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $actor = RequestAttributes::user($request);
        $input = TaskInput::fromBody($this->body($request), TaskInputMode::Patch);

        return $this->responder->data(
            $this->present($this->service->update($actor, (int) $args['id'], $input), $actor->isAdmin()),
        );
    }

    /** @param array<string, string> $args */
    public function destroy(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $this->service->delete(RequestAttributes::user($request), (int) $args['id']);

        return $this->responder->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Task $task, bool $viewerIsAdmin): array
    {
        return $this->presenter->present($task, $viewerIsAdmin, $this->service->today());
    }

    /** @return array<array-key, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
