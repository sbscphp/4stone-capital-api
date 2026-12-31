# Routes — `routes/**`

## Structure

This is an API-only project. `routes/api.php` (auto-prefixed `/api`) is a thin **loader**. The route definitions live in the `routes/api/` folder, one file per audience:

```
routes/
├── api.php                 # loader only: prefix v1 + require the files below
└── api/v1/
    ├── public.php          # unauthenticated website routes: products, content, calculators, onboarding entry (the bulk of public routes)
    ├── auth.php            # auth/client/* and auth/admin/* — separate login, MFA, password reset per model
    ├── client.php          # prefix client, auth:sanctum + user.type:customer
    ├── admin.php           # prefix admin,  auth:sanctum + user.type:admin
    └── webhooks.php        # prefix webhooks, signature-verified, no auth
```

```php
// routes/api.php
Route::prefix('v1')->name('v1.')->group(function () {
    require __DIR__.'/api/v1/public.php';
    require __DIR__.'/api/v1/auth.php';
    require __DIR__.'/api/v1/client.php';
    require __DIR__.'/api/v1/admin.php';
    require __DIR__.'/api/v1/webhooks.php';
});

// routes/api/v1/admin.php
Route::prefix('admin')->name('admin.')
    ->middleware(['auth:sanctum', 'user.type:admin', 'mfa.verified'])
    ->group(function () {
        Route::get('investments', [InvestmentController::class, 'index'])
            ->name('investments.index')->middleware('permission:investments.view');
        Route::post('withdrawals/{withdrawal}/approve', [WithdrawalController::class, 'approve'])
            ->name('withdrawals.approve')->middleware('permission:withdrawals.approve');
    });

// routes/api/v1/client.php
Route::prefix('client')->name('client.')
    ->middleware(['auth:sanctum', 'user.type:customer', 'mfa.verified'])
    ->group(function () {
        Route::apiResource('investments', InvestmentController::class)->only(['index', 'store', 'show']);
        Route::post('withdrawals', [WithdrawalController::class, 'store'])->middleware('step-up');
    });
```

- Inside each audience file, group routes by module: a comment with the module name, then one `Route::prefix('articles')->name('articles.')->group(...)` holding all of that module's routes, with its `permission:` groups nested inside. In `public.php`, a commented block per module is enough.
- Admin and client routes reuse the **same controllers**. A route file decides which actions each audience gets; the policy decides which records.
- Order matters where URIs overlap: register static paths (`products/featured`) before parameterised ones (`products/{product}`).

## Conventions

- URIs: plural, kebab-case nouns (`/investment-plans`, `/client-accounts/{clientAccount}/transactions`). Express a state change as a verb segment on the resource (`/withdrawals/{withdrawal}/approve`), never `/approveWithdrawal`.
- Route names mirror the URI with the audience prefix: `v1.admin.withdrawals.approve`, `v1.client.investments.index`, `v1.products.show`.
- Parameters are singular camelCase model names (`{investment}`) bound by UUID through `#[RouteKey('uuid')]`. Use `->scopeBindings()` when a child must belong to its parent.
- Prefer `apiResource()->only([...])` over listing CRUD routes by hand.
- Middleware goes on groups:
  - `auth:sanctum` + `user.type:{admin|customer}` (the `EnsureUserType` middleware) on the whole audience file,
  - `permission:{resource}.{action}` on admin routes,
  - throttling on public, auth, and webhook routes.
- Webhooks get no auth middleware, but signature verification, throttling, and an IP allow-list where the provider publishes one.
- No closures in route files. Every route points to a controller so `route:cache` works.
