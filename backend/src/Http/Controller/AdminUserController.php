<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\Role;
use App\Domain\SortDirection;
use App\Domain\UserSortField;
use App\Http\Pagination;
use App\Http\Presenter\UserPresenter;
use App\Http\RequestAttributes;
use App\Http\Responder;
use App\Repository\UserSearch;
use App\Service\AdminUserService;
use App\Service\AdminUserView;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Administrator user management. The route group already enforces Auth and the admin role.
 */
final class AdminUserController
{
    private const int OPTIONS_DEFAULT_LIMIT = 100;
    private const int OPTIONS_MAX_LIMIT = 200;

    public function __construct(
        private readonly AdminUserService $service,
        private readonly UserPresenter $presenter,
        private readonly Responder $responder,
    ) {
    }

    /**
     * @param array<string, string> $args
     */
    public function index(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $query = Validator::forQuery($request->getQueryParams());
        $search = new UserSearch(
            $query->string('q', 1, 100, required: false, nullable: true),
            $query->enum('role', Role::class),
            $query->bool('is_active'),
            $query->enum('sort', UserSortField::class) ?? UserSortField::CreatedAt,
            $query->enum('order', SortDirection::class) ?? SortDirection::Desc,
        );
        $pagination = Pagination::fromQuery($query);
        $query->throwIfInvalid();

        $page = $this->service->list($search, $pagination);

        return $this->responder->data(
            array_map(fn (AdminUserView $view): array => $this->presentView($view), $page->users),
            $pagination->meta($page->total),
        );
    }

    /**
     * @param array<string, string> $args
     */
    public function options(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $query = Validator::forQuery($request->getQueryParams());
        $q = $query->string('q', 1, 100, required: false, nullable: true);
        $limit = $query->int('limit', 1, self::OPTIONS_MAX_LIMIT) ?? self::OPTIONS_DEFAULT_LIMIT;
        $query->throwIfInvalid();

        $options = $this->service->options($q, $limit);

        return $this->responder->data($options['users'], ['total' => $options['total'], 'limit' => $limit]);
    }

    /**
     * @param array<string, string> $args
     */
    public function show(ServerRequestInterface $request, array $args): ResponseInterface
    {
        return $this->responder->data($this->presentView($this->service->get((int) $args['id'])));
    }

    /**
     * @param array<string, string> $args
     */
    public function update(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = $request->getParsedBody();
        $input = Validator::forBody(is_array($body) ? $body : []);

        // Allow-list: nothing else from the body ever reaches the service (mass-assignment guard).
        $changes = [];
        if ($input->has('role')) {
            $role = $input->enum('role', Role::class, required: true);
            if ($role !== null) {
                $changes['role'] = $role;
            }
        }
        if ($input->has('is_active')) {
            $isActive = $input->bool('is_active', required: true);
            if ($isActive !== null) {
                $changes['is_active'] = $isActive;
            }
        }
        if ($input->has('name')) {
            $name = $input->string('name', 1, 100);
            if ($name !== null) {
                $changes['name'] = $name;
            }
        }
        if (!$input->has('role') && !$input->has('is_active') && !$input->has('name')) {
            $input->fail('body', 'Provide at least one of role, is_active or name.');
        }
        $input->throwIfInvalid();

        $view = $this->service->update(RequestAttributes::user($request), (int) $args['id'], $changes);

        return $this->responder->data($this->presentView($view));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentView(AdminUserView $view): array
    {
        return $this->presenter->presentAdmin($view->user, $view->taskCounts);
    }
}
