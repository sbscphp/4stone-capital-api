# Models — `app/Models/**`

Follow the style already in `app/Models/User.php`, which uses Laravel 13 class attributes.

## Skeleton

```php
#[Fillable(['user_id', 'investment_plan_id', 'amount', 'status', 'matured_at'])]
#[Hidden(['id', 'user_id', 'investment_plan_id'])]
#[RouteKey('uuid')]
class Investment extends Model
{
    /** @use HasFactory<InvestmentFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** @return array<int, string> */
    public function uniqueIds(): array
    {
        return ['uuid']; // keeps `id` auto-incrementing; only `uuid` is generated
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer', // kobo
            'status' => InvestmentStatusEnum::class,
            'matured_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', InvestmentStatusEnum::ACTIVE);
    }
}
```

## Rules

- Mass assignment: use an explicit `#[Fillable([...])]`. Don't use `$guarded = []` / `#[Unguarded]`. Leave `uuid`, computed totals, and audit columns out of `fillable` unless a service genuinely sets them.
- Public ID: any model exposed over HTTP uses `HasUuids` + `uniqueIds(): ['uuid']` + `#[RouteKey('uuid')]`. Don't hand-roll a `boot()` override to generate UUIDs.
- Casts: put them in the `casts()` method. Every enum, boolean, date, JSON, and money column gets a cast. Money is stored in kobo and cast to `integer`, never `float`. Format it for display at the edge.
- Relationships: always declare the return type (`BelongsTo`, `HasMany`, `MorphTo`…). Name them after the related model: singular for one (`plan()`), plural for many (`transactions()`). Name the FK explicitly only when it isn't conventional.
- Scopes: use the `#[Scope]` attribute on a `protected` method (Laravel 12+). Don't add new `scopeX` methods.
- Accessors / mutators: use `Attribute::make(get: ..., set: ...)` in `protected function fullName(): Attribute`. Keep them pure, with no queries.
- Model events: for anything bigger than filling a column, use an observer registered with `#[ObservedBy(...)]`. A small `booted()` closure is fine for defaults.
- Reusable behaviour (audit stamping, reference generation) goes in a trait under `app/Models/Concerns/` and boots via `bootTraitName()`, never by overriding `boot()`.
- Every new model gets a factory, and a seeder when it holds reference data. Use `make:model Name -mf --no-interaction`.
- Use `SoftDeletes` for financial and user-owned records that must stay auditable.

## Do not

- Put business workflows, HTTP calls, or job dispatching in models. That belongs in a service.
- Hide queries in accessors or `$appends`. They run on every serialization.
