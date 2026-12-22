# API Resources — `app/Http/Resources/**`

## Location and naming

- Path: `app/Http/Resources/{Domain}/{Entity}Resource.php`. Use `Entity::collection()` instead of separate collection classes unless a collection needs its own meta.
- Generate with `php artisan make:resource {Domain}/{Entity}Resource --no-interaction`.

## Shape

- `'id' => $this->uuid`. Never expose the internal integer `id` or a raw foreign key column (`user_id`, `plan_id`).
- Keys are snake_case and match column names unless a clearer public name exists.
- Return relations only through `whenLoaded()` and nested resources: `'plan' => new InvestmentPlanResource($this->whenLoaded('plan'))`.
- Return counts and aggregates only through `whenCounted('x')` / `whenAggregated(...)`.
- Enums: return the value, plus a label if the client needs one: `'status' => $this->status->value, 'status_label' => $this->status->label()`.
- Money: return the integer kobo value plus `currency` (`'amount' => $this->amount, 'currency' => $this->currency`). Never cast it to float, and leave formatting to the client.
- Dates: return the Carbon instance (serialised as ISO-8601) or `?->toIso8601String()`. Use consistent names: `created_at`, `updated_at`, or the domain's `*_at`.
- Use `when($condition, ...)` / `mergeWhen(...)` for fields that only some viewers may see (e.g. admin-only).

## Do not

- Run queries, call services, or touch an unloaded relation inside `toArray()`. That causes N+1 queries.
- Return secrets or internal flags (`password`, tokens, `metadata` blobs) unless the endpoint exists to expose them.
