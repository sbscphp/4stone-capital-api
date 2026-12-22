# General (all of `app/`)

4Stone Capital API is a single-database Laravel 13 monolith (no tenancy) on PHP 8.4, using Sanctum auth and Pest. Every API route is JSON and versioned under `/api/v1`.

## User types

- There are two authenticatable models in separate tables: **`Admin`** (`admins`, staff) and **`Customer`** (`customers`, investors). The same email can exist in both, so a staff member who invests has two separate identities. Both authenticate with Sanctum tokens (`auth:sanctum`), which resolve to whichever model owns the token.
- Only `Admin` has roles and permissions (spatie, guard `admin`). Customers have none; ownership rules in policies decide their access.
- Admin and client each get their **own route file and URL prefix** (`/api/v1/admin/...`, `/api/v1/client/...`). Both point at the **same model-based controllers and services**.
- What each user may do is decided by **permissions, gates, and policies** (see `authorization.md`), never by separate admin and client controllers.
- Product scope and domain flows are in `docs/technical-spec.md`. Read the relevant section before building a feature.

## Layering

A request flows `Route (+ auth / user-type / permission middleware) → FormRequest → Controller (policy check) → Service → Model`, and a `Resource` shapes the reply.

The code is **modular and model-based**. Each model has one controller, one service, one policy, its requests, and its resource, all grouped under the same module folder:

```
Http/Controllers/v1/Investment/InvestmentController.php
Http/Requests/Investment/CreateInvestmentRequest.php
Http/Resources/Investment/InvestmentResource.php
Services/Investment/InvestmentService.php
Policies/InvestmentPolicy.php
Models/Investment.php
```

- **Controllers** do HTTP work only: take validated input, call one service method, return a response.
- **Services** hold the business logic, DB transactions, and side effects such as dispatching jobs, events, and notifications.
- **Models** hold relationships, casts, scopes, and small model-local helpers.
- **Jobs** handle slow or retryable work. They call services instead of copying service logic.
- Don't add Repositories, Actions, or DTO packages by default. Add one only when it removes real duplication or makes a boundary testable, and ask before adding a new top-level folder.

## Naming

| Thing                 | Convention                                    | Example                                    |
| --------------------- | --------------------------------------------- | ------------------------------------------ |
| Module folder         | Singular PascalCase, usually the model name   | `Investment`, `Wallet`, `Kyc`              |
| Policy                | `{Model}Policy`                               | `InvestmentPolicy`                         |
| Permission            | `{resource}.{action}`, snake_case plural noun  | `investments.view`, `withdrawals.approve`  |
| Controller            | `{Entity}Controller`                          | `InvestmentController`                     |
| Service               | `{Entity}Service`                             | `InvestmentService`                        |
| Form request          | `{Create\|Update\|Action}{Entity}Request`     | `CreateInvestmentRequest`                  |
| Resource              | `{Entity}Resource`                            | `InvestmentResource`                       |
| Job                   | `{Verb}{Noun}Job`                             | `ProcessPayoutJob`                         |
| Enum                  | `{Name}Enum`; UPPER_SNAKE cases, lowercase values | `TransactionStatusEnum::PENDING = 'pending'` |
| Trait / concern       | `Has…`, `Is…`, or an adjective                | `HasReference`, `Blameable`                |
| Table / column        | Plural snake_case / snake_case                | `investment_plans.maturity_date`           |
| Boolean               | `is_` / `has_` / `can_` prefix                | `is_active`, `has_matured`                 |
| Timestamp             | `_at` suffix                                  | `approved_at`, `matured_at`                |
| Method / variable     | Descriptive camelCase verb phrase             | `calculateAccruedInterest()`, `$isMatured` |

## Identifiers

- Internal primary keys are auto-increment `id` values and never leave the API.
- Every model exposed over HTTP also has a `uuid` column (see `models.md`). Route binding, request inputs (`*_id` fields), and resources all use the UUID.

## Responses and errors

- Every JSON response uses one envelope, built through the `App\Traits\ApiResponse` helpers on `BaseApiController`:
  - Success: `{ "success": true, "message": "...", "data": ..., "meta": { "request_id", "timestamp" } }`
  - Paginated success adds the paginator fields (`current_page`, `per_page`, `total`, `last_page`) to `meta`, plus `links`.
  - Error: `{ "success": false, "message": "...", "errors": { ... }, "meta": {...} }`, where `errors` is present only for validation failures.
- The envelope is built in `App\Responsers\JsonResponser`. Controllers use the `ApiResponse` helpers (`successResponse`, `createdResponse`, `paginatedResponse`, `errorResponse`). Don't build `response()->json([...])` envelopes by hand.
- **Request ID:** the global `AssignRequestId` middleware accepts a well-formed `X-Request-ID` or generates one, puts it in `Context` (so it appears in every log line and queued job), echoes it in the response header and `meta.request_id`, and forwards it to integrations. Read it with `Context::get('request_id')`, never from the request.
- For an expected business failure, throw `ApiException($message, $status)`. It is rendered centrally in `bootstrap/app.php` through `withExceptions`, next to `ValidationException`, `ModelNotFoundException` (404), `AuthenticationException` (401), and `AuthorizationException` (403).
- Unexpected exceptions render as a generic 500 unless `app.debug` is on. Never put SQL, stack traces, or provider messages in a client-facing message.
- Don't wrap controller actions in `try/catch (\Throwable)` just to return a generic error. That hides bugs and skips reporting. Catch only an exception you can actually handle.

## Code style

- Use constructor property promotion with `private readonly` or `protected` for injected dependencies. Prefer injection over facades inside services.
- Declare parameter and return types everywhere. Add array-shape PHPDoc (`@param array{name: string, amount: string} $data`) when an array crosses a layer.
- Use early returns instead of nested `if`/`else`. Keep methods short and single-purpose.
- Use PHPDoc to explain *why*. Don't restate what the code does, and don't leave the stub comments that `make:*` generates.
- Never hard-code money, rates, or limits. Put them in `config/` or a settings table.
- Use `php artisan make:* --no-interaction`, then run `vendor/bin/pint --dirty --format agent` before you finish.
