<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Search;

use Meilisearch\Client;
use Modules\MeiliFacets\Contracts\EngineUnavailable;
use Modules\MeiliFacets\Contracts\SearchEngine;
use Modules\MeiliFacets\Support\NamedEntries;
use Throwable;

final readonly class MeilisearchEngine implements SearchEngine
{
    public function __construct(private ?Client $client, private string $index) {}

    public function multiSearch(array $queries): array
    {
        if ($queries === []) {
            return [];
        }

        $asked = count($queries);
        $responses = $this->send(array_values($queries));

        if (count($responses) < $asked) {
            throw EngineUnavailable::incomplete($asked, count($responses));
        }

        return array_combine(array_keys($queries), array_slice($responses, 0, $asked));
    }

    /**
     * @param  list<array<string, mixed>>  $queries
     * @return list<array<string, mixed>>
     */
    private function send(array $queries): array
    {
        $client = $this->client ?? throw EngineUnavailable::unconfigured();
        $searches = array_map(new MeilisearchQuery($this->index)->from(...), $queries);

        try {
            $response = $client->multiSearch($searches);
        } catch (Throwable $failure) {
            throw EngineUnavailable::unreachable($failure);
        }

        $results = is_array($response) ? ($response['results'] ?? null) : null;

        return is_array($results) ? array_values(array_map(NamedEntries::of(...), array_filter($results, is_array(...)))) : [];
    }
}
