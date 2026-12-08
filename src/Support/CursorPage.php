<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Support;

use ArrayIterator;
use Closure;
use Countable;
use Illuminate\Support\LazyCollection;
use IteratorAggregate;
use LogicException;
use Traversable;

/**
 * One page of a v2 list response: `{ "object": "list", "data": [...], "has_more": bool }`.
 *
 * v2 lists report `has_more` instead of a total. `nextPage()` fetches the page after this
 * one with the same filters, and `autoPaging()` walks every page lazily. Both walk forward
 * with `starting_after`, the only direction DimePay documents.
 *
 * @template T
 *
 * @implements IteratorAggregate<int, T>
 */
final class CursorPage implements Countable, IteratorAggregate
{
    /**
     * @param  array<int, T>  $data
     * @param  array<string, mixed>  $params  the query this page was listed with
     * @param  (Closure(array<string, mixed>): self<T>)|null  $list  lists again with the given query
     */
    public function __construct(
        public readonly array $data,
        public readonly bool $hasMore,
        private readonly array $params = [],
        private readonly ?Closure $list = null,
    ) {}

    /**
     * @template TItem
     *
     * @param  callable(array): TItem  $map
     * @param  array<string, mixed>  $params  the query the response was listed with
     * @param  (Closure(array<string, mixed>): self<TItem>)|null  $list  lists again with the given query
     * @return self<TItem>
     */
    public static function fromResponse(array $response, callable $map, array $params = [], ?Closure $list = null): self
    {
        $items = is_array($response['data'] ?? null) ? $response['data'] : [];

        return new self(
            array_values(array_map($map, $items)),
            (bool) ($response['has_more'] ?? false),
            $params,
            $list,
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

    /**
     * The page after this one, listed with the same filters, or null on the last page.
     *
     * @return self<T>|null
     *
     * @throws LogicException when there is a next page but this page cannot fetch it
     */
    public function nextPage(): ?self
    {
        $cursor = $this->lastToken();

        if (!$this->hasMore || $cursor === null) {
            return null;
        }

        if (isset($this->params['ending_before'])) {
            throw new LogicException(
                'This page was listed with ending_before. nextPage() and autoPaging() only walk forward '
                .'(starting_after), so list again without ending_before to page through the results.',
            );
        }

        if ($this->list === null) {
            throw new LogicException('This page cannot fetch the next one: it was not returned by a list call.');
        }

        return ($this->list)([...$this->params, 'starting_after' => $cursor]);
    }

    /**
     * Every item from this page onward. Each later page is fetched only when iteration
     * reaches it, so stop early (`first()`, `take()`, `takeUntil()`) to avoid fetching the rest.
     *
     * @return LazyCollection<int, T>
     *
     * @throws LogicException (while iterating) when this page was listed with `ending_before`
     */
    public function autoPaging(): LazyCollection
    {
        return LazyCollection::make(function () {
            $page = $this;

            while ($page !== null) {
                foreach ($page->data as $item) {
                    yield $item;
                }

                $cursor = $page->lastToken();
                $page = $page->nextPage();

                // A page that ends on the same record as the last one would repeat forever.
                if ($page !== null && $page->lastToken() === $cursor) {
                    return;
                }
            }
        });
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
