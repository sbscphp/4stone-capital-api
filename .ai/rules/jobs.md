# Jobs — `app/Jobs/**`

## Location and naming

- Path: `app/Jobs/{Verb}{Noun}Job.php`, e.g. `ProcessPayoutJob`, `AccrueDailyInterestJob`, `SendStatementJob`. Group into `app/Jobs/{Domain}/` once a domain has more than a few jobs.
- Generate with `php artisan make:job {Name}Job --no-interaction`. This produces `implements ShouldQueue` + `use Queueable` (`Illuminate\Foundation\Queue\Queueable`). Keep that trait set instead of the old four-trait combo.

## Skeleton

```php
/**
 * Pays out a matured investment to the investor's wallet. Safe to retry:
 * exits early once the payout is in a terminal state.
 */
class ProcessPayoutJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public readonly Payout $payout)
    {
        $this->onQueue('payments');
    }

    public function handle(PayoutService $payoutService): void
    {
        $payout = $this->payout->fresh();

        if ($payout->status->isTerminal()) {
            return;
        }

        $payoutService->process($payout);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Payout permanently failed', ['payout' => $this->payout->uuid, 'error' => $e->getMessage()]);
    }
}
```

## Rules

- **Thin:** `handle()` resolves its dependencies through method injection and delegates to a service. Don't duplicate business logic in the job.
- **Idempotent:** re-fetch state (`fresh()`) and return early if the work is already done. Every job may run more than once.
- **Retries:** always set `$tries`, and set `$backoff` for anything that touches the network. A job that moves money or charges a card runs **at most once** (`$tries = 1`), or relies on a provider idempotency key.
- **`failed()`:** implement it whenever a failure must leave a visible record, such as marking a transaction failed or alerting someone.
- **Payload:** pass models (serialised by id) or scalar ids. Never pass closures, requests, or large arrays.
- **Queues:** use a named queue per concern (`payments`, `notifications`, `default`), set in the constructor.
- **Concurrency:** use `ShouldBeUnique` (with `uniqueId()`) or the `WithoutOverlapping` middleware when two copies running at once would double-process.
- **Dispatching:** dispatch from services, with `->afterCommit()` when inside a transaction, and `->delay()` for scheduled work.
- Write logs with context arrays (`Log::info('…', ['payout' => $uuid])`) and the job name in the message.
