# Console Commands — `app/Console/Commands/**`

## Naming

- Class: `{Verb}{Noun}Command`, e.g. `AccrueDailyInterestCommand`, `MigrateFourStoneCommand`.
- Signature: `{domain}:{action}` in kebab-case, e.g. `investments:accrue-interest`, `payouts:sync-statuses`. Give every option a description.
- Generate with `php artisan make:command {Name}Command --no-interaction`. Laravel auto-discovers commands; schedule them in `routes/console.php`.

## Shape

- Inject services through `handle()` or the constructor. A command is a thin CLI front for a service or job, just like a controller.
- Return `self::SUCCESS` or `self::FAILURE`. Never `exit()`.
- Support `--pretend` / `--dry-run` for anything that writes in bulk, and `--force` for anything destructive that runs in production.
- Process large sets with `chunkById()` / `lazyById()`, show a progress bar for long loops, and print a one-line summary at the end ("Processed 120, skipped 4").
- Make commands **idempotent**: re-running must not double-credit, double-send, or duplicate rows.
- When a command wraps other artisan calls (as `MigrateAlajeCommand` does), check every exit code, write `Artisan::output()` to the console, and stop at the first failure.
- For scheduled commands, add `->withoutOverlapping()` and `->onOneServer()`. Use `->runInBackground()` when a command is long.
