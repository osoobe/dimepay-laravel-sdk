<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Support;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * One page of a v2 list response: `{ "object": "list", "data": [...], "has_more": bool }`.
 *
 * v2 lists report `has_more` instead of a total. To fetch the next page, pass
 * `lastToken()` as `starting_after`.
 *
 * @template T
 *
 * @implements IteratorAggregate<int, T>
 */
final class CursorPage implements Countable, IteratorAggregate
{
    /**
     * @param  array<int, T>  $data
     */
    public function __construct(
        public readonly array $data,
        public readonly bool $hasMore,
    ) {}

    /**
     * @template TItem
     *
     * @param  callable(array): TItem  $map
     * @return self<TItem>
     */
    public static function fromResponse(array $response, callable $map): self
    {
        $items = is_array($response['data'] ?? null) ? $response['data'] : [];

        return new self(
            array_values(array_map($map, $items)),
            (bool) ($response['has_more'] ?? false),
        );
    }

    /**
     * The `token` of the last item: the cursor for the next page.
     */
    public function lastToken(): ?string
    {
        if ($this->data === []) {
            return null;
        }

        $last = $this->data[array_key_last($this->data)];

        $token = is_array($last) ? ($last['token'] ?? null) : ($last->token ?? null);

        return is_string($token) ? $token : null;
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    public function count(): int
    {
        return count($this->data);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }
}
