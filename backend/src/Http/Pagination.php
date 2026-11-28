<?php

declare(strict_types=1);

namespace App\Http;

use App\Validation\Validator;

/** Page number and page size of a list request. */
final class Pagination
{
    public const DEFAULT_PER_PAGE = 20;
    public const MAX_PER_PAGE = 100;

    /**
     * Upper bound for `page`: far beyond any real data set, and it keeps (page - 1) * perPage well inside
     * an int so a hostile `page=9999999999999999` can never overflow into a float.
     */
    private const MAX_PAGE = 1_000_000;

    public function __construct(
        public readonly int $page = 1,
        public readonly int $perPage = self::DEFAULT_PER_PAGE,
    ) {
    }

    /** Reads `page` (default 1) and `per_page` (default 20, at most 100), recording errors on the validator. */
    public static function fromQuery(Validator $query): self
    {
        return new self(
            $query->int('page', 1, self::MAX_PAGE) ?? 1,
            $query->int('per_page', 1, self::MAX_PER_PAGE) ?? self::DEFAULT_PER_PAGE,
        );
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** @return array{page: int, per_page: int, total: int, total_pages: int} */
    public function meta(int $total): array
    {
        return [
            'page' => $this->page,
            'per_page' => $this->perPage,
            'total' => $total,
            'total_pages' => (int) ceil($total / $this->perPage),
        ];
    }
}
