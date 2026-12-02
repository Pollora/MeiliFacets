<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Tests\Unit\Doubles;

use Illuminate\Support\Arr;

/** What `request()` hands back: the parsed query and the raw server variables. */
final readonly class FakeRequest
{
    /**
     * @param  array<mixed>|string|null  $query
     * @param  array<mixed>|string|null  $queryString
     */
    public function __construct(private array|string|null $query = [], private array|string|null $queryString = '') {}

    /**
     * @return array<mixed>|string|null
     */
    public function query(): array|string|null
    {
        return $this->query;
    }

    /**
     * @return array<mixed>|string|null
     */
    public function server(string $key): array|string|null
    {
        return Arr::get(['QUERY_STRING' => $this->queryString], $key);
    }
}
