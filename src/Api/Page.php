<?php

declare(strict_types=1);

namespace WatchTower15\Api;

use WatchTower15\Http\ResponseInfo;

/**
 * One page of a list (plan WT15-SDK-00007 D11, D12). `autoPaging()` walks every item of every page, fetching the next page
 * only when the current one is used up and waiting for a spent rate limit's reset when that is close enough.
 *
 * A list pages in one of two forms (plan WT15-API-00031 D8), read from the answer: a page list answers `current_page`,
 * `per_page`, `last_page` and `total`, and the next page is asked for by `page`; a time list (log search, a service's scans and
 * runs) answers `next_cursor`, sent back as `cursor`. On a page list `nextCursor` is null; on a time list the three page
 * numbers are.
 *
 * @template-covariant T
 * @implements \IteratorAggregate<int, T>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $data
     * @param \Closure(string|int): Page<T> $fetch the next page: a cursor on a time list, a page number on a page list
     * @param \Closure(): void $pace
     * @internal built by the runtime
     */
    public function __construct(
        public readonly array $data,
        public readonly ?string $nextCursor,
        public readonly ?object $meta,
        public readonly ?int $total,
        public readonly ?ResponseInfo $response,
        private readonly \Closure $fetch,
        private readonly \Closure $pace,
        public readonly ?int $currentPage = null,
        public readonly ?int $perPage = null,
        public readonly ?int $lastPage = null,
    ) {
    }

    public function hasMore(): bool
    {
        return $this->next() !== null;
    }

    /**
     * The items of this page only.
     *
     * @return \Traversable<int, T>
     */
    public function getIterator(): \Traversable
    {
        yield from $this->data;
    }

    public function count(): int
    {
        return count($this->data);
    }

    /**
     * Every item of this page and all the pages after it, lazily: the next page is requested only when asked for.
     *
     * @return \Generator<int, T>
     */
    public function autoPaging(): \Generator
    {
        $index = 0;
        $page = $this;
        while (true) {
            foreach ($page->data as $item) {
                yield $index++ => $item;
            }
            $next = $page->next();
            if ($next === null) {
                return;
            }
            ($page->pace)();
            $page = ($page->fetch)($next);
        }
    }

    /** What asks for the next page: its cursor on a time list, its number on a page list; null on the last page. */
    private function next(): string|int|null
    {
        if ($this->nextCursor !== null) {
            return $this->nextCursor;
        }
        if ($this->currentPage !== null && $this->lastPage !== null && $this->currentPage < $this->lastPage) {
            return $this->currentPage + 1;
        }

        return null;
    }
}
