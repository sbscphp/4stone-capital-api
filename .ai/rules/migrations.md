# Migrations — `database/migrations/**`

Check the live schema with the Boost `database-schema` tool before writing a migration.

## Running migrations (single database)

- 4Stone has one connection and no tenancy, so `php artisan migrate` is the only command needed. It applies `database/migrations/*.php`.
- `migrate` does **not** recurse into subfolders. Alaje needed `migrate:alaje` for that reason: it runs the default path plus `--path=database/migrations/landlord`, and optionally tenant paths.
- Keep migrations **flat** in `database/migrations/`. If the folder is ever split by domain (e.g. `database/migrations/wallet/`), do one of these in the same PR:
  - add a `migrate:4stone` command modelled on `MigrateAlajeCommand`: iterate the subfolders, call `migrate` with `--path` for each, pass through `--force` / `--pretend`, and return `FAILURE` on the first non-zero exit; or
  - register the folders in `AppServiceProvider::boot()` with `$this->loadMigrationsFrom(glob(database_path('migrations/*'), GLOB_ONLYDIR))`.

  Otherwise, migrations in those folders silently never run.

## Keeping files and the DB in sync

There are two phases, and the rule depends on which phase you are in.

**Before go-live (no production data): edit in place and run `migrate:sync`.**

- Add, change, or drop a column directly in the table's original `create_` migration. Then run `php artisan migrate:sync` (`App\Console\Commands\SyncMigrations`). It runs every migration into a throwaway shadow database, diffs it table by table against the real one (`App\Supports\Database\MysqlSchemaDiff`), shows the ALTER statements, and applies them after confirmation. Lines that drop columns are shown in red.
- Use `--pretend` to preview without applying. Run `php artisan migrate` first, because `migrate:sync` refuses while migrations are pending. It is MySQL/MariaDB only, and a renamed column shows up as a drop plus an add, so rename with a migration instead.
- Every teammate and staging run `migrate:sync` after pulling.

**After go-live: additive migrations only.**

- Once production holds real data, **never edit a migration that has run there**. Each change is a **new** migration that has been reviewed. In production, `migrate:sync` only previews (`--pretend`), which makes it useful for checking drift.
- Name change migrations after their intent:
  - `create_{table}_table`
  - `add_{columns}_to_{table}_table`
  - `drop_{columns}_from_{table}_table`
  - `modify_{column}_in_{table}_table` or `rename_{old}_to_{new}_in_{table}_table`
  - `backfill_{what}_on_{table}` for data-only changes
- **Make change migrations idempotent** (the Alaje pattern), so a DB that drifted, or was patched by hand, still converges:

```php
public function up(): void
{
    $missing = array_filter(
        ['matured_at', 'liquidated_at'],
        fn (string $column) => ! Schema::hasColumn('investments', $column),
    );

    if ($missing === []) {
        return;
    }

    Schema::table('investments', function (Blueprint $table) use ($missing) {
        foreach ($missing as $column) {
            $table->timestamp($column)->nullable();
        }
    });
}
```

  Guard drops with `Schema::hasColumn` / `Schema::hasTable` as well (`dropIfExists`, `dropColumn` only if present).
- **Modifying a column:** in Laravel 11+, `->change()` replaces the whole column definition. Restate every modifier you want to keep (`nullable`, `default`, `unsigned`, `comment`), or they are dropped.
- Keep schema and data changes in separate migrations. Large backfills go in a queued job or an artisan command, not a migration.

## Writing a `create_` migration

- Use one table per migration and an anonymous class (`return new class extends Migration`). The exception is a companion table owned by the same model (e.g. `admins` + `admin_password_reset_tokens`).
- Column order: `id()`, `uuid()->unique()`, foreign keys, domain columns, status/flags, `timestamps()`, then `softDeletes()` if used.
- Foreign keys: `foreignId('user_id')->constrained()->cascadeOnDelete()`. Use `nullOnDelete()` for optional parents, and `restrictOnDelete()` for financial parents such as wallets, transactions, and investments.
- Money: `unsignedBigInteger('amount')` in **kobo** (minor units), plus `string('currency', 3)->default('NGN')`. Use `bigInteger` only where a negative value is meaningful (e.g. ledger adjustments). Never use `float`/`double`. Rates and percentages use `decimal(9, 6)`. See `docs/technical-spec.md` §6.3.
- Enums: `string('status')->default(TransactionStatusEnum::PENDING->value)`, never `enum()`. See `enums.md`.
- Index every column used in `where`, `orderBy`, or joins (`status`, `reference`, `*_at` used for filtering). Put composite indexes in query order.
- Prefer `json` for flexible `metadata`, but don't hide queryable fields inside it.
- `down()` must reverse `up()` exactly. Use `Schema::dropIfExists(...)` and make sure the table name matches the one in `up()`. If a change is truly irreversible, say so in a PHPDoc comment and leave `down()` empty on purpose.
