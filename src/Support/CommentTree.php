<?php

namespace Usamamuneerchaudhary\Commentify\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use PDO;
use RuntimeException;
use Usamamuneerchaudhary\Commentify\Models\Comment;

class CommentTree
{
    /**
     * Prepare a loader for one commentable thread.
     *
     * @param  null|(callable(mixed): void)  $orderChildren
     * @param  bool|null  $approvedOnly  Leaves out waiting comments. Null follows commentify.require_approval.
     */
    public function __construct(
        public Model $commentable,
        public ?string $thread = null,
        private mixed $orderChildren = null,
        private ?bool $approvedOnly = null,
    ) {}

    /**
     * Whether waiting comments and replies are left out.
     */
    private function approvedOnly(): bool
    {
        return $this->approvedOnly ?? (bool) config('commentify.require_approval', false);
    }

    /**
     * Paginate root comments and preload replies with the configured loader.
     */
    public function paginate(string $sort): LengthAwarePaginator
    {
        $loader = $this->loader();
        $query = $this->rootQuery($sort);

        if ($loader === 'cte') {
            $page = $query->paginate($this->perPage());
            $this->attachDescendants($page->getCollection());

            return $page;
        }

        return $query
            ->with($this->nestedEagerLoads($this->maxDepth()))
            ->paginate($this->perPage());
    }

    /**
     * Return the configured tree loader, eager or cte.
     */
    public function loader(): string
    {
        $loader = config('commentify.tree_loader', 'eager');

        if (! in_array($loader, ['eager', 'cte'], true)) {
            throw new RuntimeException('commentify.tree_loader must be eager or cte.');
        }

        return $loader;
    }

    /**
     * How many reply levels to preload, clamped from 0 to 50.
     */
    public function maxDepth(): int
    {
        return max(0, min(50, (int) config('commentify.max_depth', 2)));
    }

    /**
     * Top-level comments for this commentable, sorted and ready to paginate.
     *
     * @return MorphMany<Comment, Model>
     */
    private function rootQuery(string $sort): MorphMany
    {
        $query = $this->commentable
            ->comments()
            ->with(['user', 'likes'])
            ->parent()
            ->pinnedFirst()
            ->withCount('children');

        if ($this->thread !== null && $this->thread !== '') {
            $query->forThread($this->thread);
        }

        if ($this->approvedOnly()) {
            $query->approved();
        }

        if (config('commentify.deleted_comments', 'hide') === 'placeholder') {
            $this->keepDeletedWithReplies($query);
        }

        if (! config('commentify.enable_sorting', true)) {
            return $query->newest();
        }

        return match ($sort) {
            'oldest' => $query->oldest(),
            'most_liked' => $query->mostLiked(),
            'most_replied' => $query->mostReplied(),
            default => $query->newest(),
        };
    }

    /**
     * Let deleted comments through when there are replies to show under them.
     *
     * @param  MorphMany<Comment, Model>  $query
     */
    private function keepDeletedWithReplies(MorphMany $query): void
    {
        $query->withTrashed()->where(function ($query): void {
            $query->whereNull($query->qualifyColumn('deleted_at'))->orWhereHas('children', function ($replies): void {
                if ($this->approvedOnly()) {
                    $replies->approved();
                }
            });
        });
    }

    /**
     * Eager-load map for replies down to the given depth.
     *
     * @return array<string, mixed>
     */
    private function nestedEagerLoads(int $depth): array
    {
        $loads = [
            'user',
            'likes',
        ];

        if ($depth < 1) {
            return $loads;
        }

        $loads['children'] = function ($query) use ($depth): void {
            $query->with($this->nestedEagerLoads($depth - 1));

            if ($this->approvedOnly()) {
                $query->approved();
            }

            if ($this->thread !== null && $this->thread !== '') {
                $query->forThread($this->thread);
            }

            if ($this->orderChildren !== null) {
                ($this->orderChildren)($query);
            }
        };

        return $loads;
    }

    /**
     * Attach CTE descendants onto the current page of root comments.
     *
     * @param  Collection<int, Comment>  $roots
     */
    private function attachDescendants(Collection $roots): void
    {
        $maxDepth = $this->maxDepth();

        if ($roots->isEmpty() || $maxDepth < 1) {
            return;
        }

        $this->assertRecursiveCteSupported();

        $rows = $this->descendantRows($roots->modelKeys());
        $depths = [];

        foreach ($rows as $row) {
            $depths[(int) $row->id] = (int) $row->depth;
        }

        $models = $this->descendantQuery(array_keys($depths))->get()->keyBy('id');
        $childrenOf = [];

        foreach ($models as $model) {
            $childrenOf[(int) $model->parent_id][] = $model;
        }

        $this->nest($roots, $childrenOf, $depths, $maxDepth);
    }

    /**
     * Rows returned by the recursive query for these root ids.
     *
     * @param  array<int, mixed>  $rootIds
     * @return list<object>
     */
    private function descendantRows(array $rootIds): array
    {
        $comment = new Comment;
        $table = $comment->getTable();
        $relation = $this->commentable->comments();

        /* The page already decided which roots to show, deleted ones included. */
        $anchor = $this->scopedIdQuery()
            ->withTrashed()
            ->select($table.'.id', $table.'.parent_id')
            ->selectRaw('0 as depth')
            ->whereIn($table.'.id', $rootIds)
            ->reorder();

        $recursive = $this->scopedIdQuery()
            ->select($table.'.id', $table.'.parent_id')
            ->selectRaw('commentify_tree.depth + 1 as depth')
            ->join('commentify_tree', $table.'.parent_id', '=', 'commentify_tree.id')
            ->where('commentify_tree.depth', '<', $this->maxDepth())
            ->where($table.'.'.$relation->getMorphType(), $this->commentable->getMorphClass())
            ->where($table.'.'.$relation->getForeignKeyName(), $this->commentable->getKey())
            ->reorder();

        $sql = 'with recursive commentify_tree as ('
            .$anchor->toSql()
            .' union all '
            .$recursive->toSql()
            .') select id, parent_id, depth from commentify_tree where depth > 0';

        return $comment->getConnection()->select(
            $sql,
            array_merge($anchor->getBindings(), $recursive->getBindings()),
        );
    }

    /**
     * Id query that keeps global scopes and soft deletes on the recursive union.
     *
     * @return Builder<Comment>
     */
    private function scopedIdQuery(): Builder
    {
        $query = Comment::query();

        if ($this->approvedOnly()) {
            $query->approved();
        }

        return $query;
    }

    /**
     * Load the comment models for one set of descendant ids.
     *
     * @param  list<int>  $ids
     * @return Builder<Comment>
     */
    private function descendantQuery(array $ids): Builder
    {
        $query = Comment::query()
            ->whereIn((new Comment)->getTable().'.id', $ids)
            ->with(['user', 'likes']);

        if ($this->approvedOnly()) {
            $query->approved();
        }

        return $query;
    }

    /**
     * Group flat CTE rows into child relations, stopping at the max depth.
     *
     * @param  Collection<int, Comment>  $nodes
     * @param  array<int, list<Comment>>  $childrenOf
     * @param  array<int, int>  $depths
     */
    private function nest(Collection $nodes, array $childrenOf, array $depths, int $maxDepth): void
    {
        foreach ($nodes as $node) {
            $depth = $depths[(int) $node->id] ?? 0;

            if ($depth >= $maxDepth) {
                continue;
            }

            $kids = (new Collection($childrenOf[(int) $node->id] ?? []))
                ->sortBy(fn (Comment $comment) => $comment->created_at?->getTimestamp() ?? 0)
                ->values();

            $node->setRelation('children', $kids);
            $this->nest($kids, $childrenOf, $depths, $maxDepth);
        }
    }

    /**
     * Fail when this database cannot run a recursive common table expression.
     */
    private function assertRecursiveCteSupported(): void
    {
        $connection = (new Comment)->getConnection();
        $driver = $connection->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite', 'sqlsrv'], true)) {
            return;
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("The cte tree loader does not support the [{$driver}] database driver.");
        }

        $version = (string) $connection->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);
        $isMariaDb = $driver === 'mariadb' || str_contains(strtolower($version), 'mariadb');
        $minimum = $isMariaDb ? '10.2.0' : '8.0.0';

        if (preg_match('/(\d+\.\d+\.\d+)/', $version, $matches) === 1 && version_compare($matches[1], $minimum, '>=')) {
            return;
        }

        $engine = $isMariaDb ? 'MariaDB '.$minimum.'+' : 'MySQL '.$minimum.'+';

        throw new RuntimeException("The cte tree loader requires {$engine}. This connection reported [{$version}].");
    }

    /**
     * Page size from commentify.pagination_count.
     */
    private function perPage(): int
    {
        return max(1, (int) config('commentify.pagination_count', 10));
    }
}
