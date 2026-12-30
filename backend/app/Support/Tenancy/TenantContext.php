<?php

namespace App\Support\Tenancy;

/**
 * M4 stage 2 (docs/scale/M4_DESIGN.md 3.2): the store the current tenant request acts for. While a store is bound,
 * every model with `BelongsToStore` reads only that store's rows (StoreScope); unbound, nothing is filtered.
 *
 * Bound only by the `tenant` route middleware (BindTenant) for the length of the request, through runAs(), which puts
 * the previous value back when the request is done, also when it throws. So nothing outlives the request that bound it:
 * not the next request a test makes in the same process, not a long-lived worker. The container holds it as a scoped
 * instance (AppServiceProvider), which the queue worker (and Octane) forget between jobs and requests on top of that.
 * Console commands, the scheduler, queued jobs and webhooks never bind it.
 *
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md (11.1), the closed mode: unbound means "every store" above, and that must not be
 * so for somebody who has no store at all (a RIZQIM courier). closed() turns it round for the length of a request: until
 * runAs() names a store, a store's models find nothing (StoreScope) and the database is asked as the tenant role with no
 * store in `app.store_id` (RevisionPostgresConnection), so a forgotten binding shows an empty answer, never another store's
 * rows.
 */
class TenantContext
{
    private ?int $storeId = null;

    private bool $closed = false;

    public function storeId(): ?int
    {
        return $this->storeId;
    }

    public function bind(int $storeId): void
    {
        $this->storeId = $storeId;
    }

    public function forget(): void
    {
        $this->storeId = null;
    }

    /** Whether "no store" means no row (closed()) and not "all stores" */
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Run the callback with every store shut: only what runAs() names is open, for as long as it runs. No way out of it
     * but the end of the callback (and TenantRls::asApp() for a statement that says why).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function closed(callable $callback): mixed
    {
        $before = [$this->storeId, $this->closed];
        [$this->storeId, $this->closed] = [null, true];

        try {
            return $callback();
        } finally {
            [$this->storeId, $this->closed] = $before;
        }
    }

    /**
     * For a queued job run inside the request that dispatched it (QueuedJobsRunUnbound): neither bound nor closed, as in the
     * worker. What it answers goes back through resume().
     *
     * @return array{0: int|null, 1: bool}
     */
    public function suspend(): array
    {
        $before = [$this->storeId, $this->closed];
        [$this->storeId, $this->closed] = [null, false];

        return $before;
    }

    /**
     * @param  array{0: int|null, 1: bool}  $before
     */
    public function resume(array $before): void
    {
        [$this->storeId, $this->closed] = $before;
    }

    /**
     * Run the callback with the store bound, then put back what was bound before (also when the callback throws).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(int $storeId, callable $callback): mixed
    {
        $previous = $this->storeId;
        $this->storeId = $storeId;

        try {
            return $callback();
        } finally {
            $this->storeId = $previous;
        }
    }
}
