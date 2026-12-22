# Services — `app/Services/**`

## Location and naming

- Path: `app/Services/{Module}/{Model}Service.php`, e.g. `Services/Investment/InvestmentService.php`. **One service per model**, shared by admin, client, jobs, and commands. There are no `AdminXService` / `ClientXService` variants. Module-wide helpers may use a role name (`InterestCalculator`, `PayoutProcessor`) in the same module folder.
- Model services extend `App\Services\BaseService`, which provides `transaction()`, `perPage()`, `applySort($query, $filters, $sortable)`, and `paginateQuery($query, $filters)`. Don't re-implement paging or sorting.
- Integrations with third parties live under `app/Services/External/`. See `integrations.md`.
- Audited actions call `AuditLogService::record()` **inside** the same `transaction()` as the change. The audit log is append-only.
- Shared service traits live in `app/Services/Concerns/`.
- Generate with `php artisan make:class Services/{Domain}/{Entity}Service --no-interaction`.

## Shape

- Use constructor injection with `private readonly` promoted properties. Services are resolved by the container, so never `new` one up.
- Public methods take **typed models and validated arrays (or small DTOs)** and return a **model, collection, paginator, or void**.
  - Use standard verbs: `paginate(Admin|Customer $actor, array $filters)`, `create(Admin|Customer $actor, array $data)`, `update(Admin|Customer $actor, Model $model, array $data)`, `delete(Admin|Customer $actor, Model $model)`. Narrow the type to `Admin` or `Customer` when only one audience can call the method.
  - Name domain actions after what they do: `approveWithdrawal()`, `liquidate()`, `accrueDailyInterest()`.
- Pass the acting user as a parameter (`create(Admin|Customer $actor, array $data)`) instead of calling `auth()` deep inside a service. This keeps services usable from jobs and commands.
- Wrap multi-write operations in `$this->transaction(fn () => ...)`. Never call an external API inside it, because a retried deadlock would call it twice. Call the API before or after, and keep the state change plus its audit entry inside. Dispatch jobs, events, and notifications that depend on committed data `afterCommit()`.
- For money operations, lock the rows you read and then write (`lockForUpdate()`), and do integer arithmetic in kobo (`bcmath` for rates/interest), and never use float arithmetic.
- When a business rule fails, throw `ApiException('Insufficient wallet balance', 422)` or a domain exception. Never return error arrays or `JsonResponse`.

## Actor scoping (what each user can see)

- Every list or query a customer can reach starts from the model's `visibleTo(Admin|Customer $actor)` scope. Admins with the `{resource}.view` permission see everything; customers see only records of client accounts they belong to.

```php
#[Scope]
protected function visibleTo(Builder $query, Admin|Customer $actor): void
{
    if ($actor->can(PermissionEnum::INVESTMENTS_VIEW->value)) { // only admins can hold permissions
        return;
    }

    $query->whereHas('clientAccount.members', fn (Builder $q) => $q->where('customer_id', $actor->id));
}
```

- Behaviour that differs by role (e.g. an admin may set `status` on create, a customer may not) is decided by a permission check (`$actor->can(...)`) inside the service. Use `instanceof Customer` only to apply ownership filters.
- Policies guard **single-record** access (`view`, `update`, `approve`). `visibleTo()` guards **lists**. Keep the two consistent: a record that appears in a list must pass `view`.

## Listing

- `paginate(Admin|Customer $actor, array $filters)` builds a single query: `visibleTo($actor)`, eager loads, `when()` filters, whitelisted sorting, then `->paginate($perPage)` with `per_page` clamped to 1–100.
- When several services repeat the same search/filter/sort code, extract a shared `Services/Concerns/ListsResources` trait instead of copy-pasting it.

## Do not

- Accept `Illuminate\Http\Request`, or return HTTP responses or Resources.
- Call another controller, or make a service a facade wrapper over a single Eloquent call.
- Swallow exceptions. Log and rethrow, or let them bubble up.
