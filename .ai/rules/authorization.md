# Authorization — `app/Policies/**`, gates, permissions, `app/Http/Middleware/**`

Admins and customers share controllers and services. **Authorization is the only thing that separates them**, so every route and every record access must pass through it.

## Layers (all three apply)

| Layer | Where | Decides |
| --- | --- | --- |
| 1. Audience | Route group middleware `auth:sanctum` + `user.type:admin\|customer` (`EnsureUserType`) | Who may call this route file at all |
| 2. Permission | Route middleware `permission:{resource}.{action}` (admin routes), or `$user->can('…')` | Whether this role may perform the action |
| 3. Policy | `Gate::authorize('ability', $model)` in the controller, or `authorize()` in the FormRequest | Whether this user may act on **this record** (ownership, state, maker ≠ checker) |

## Users, roles, permissions

- `Admin` and `Customer` are separate models and tables. `EnsureUserType` (`user.type:admin|customer`) checks which model the Sanctum token resolved to, and that its `status` is active.
- Roles and permissions use **spatie/laravel-permission** (installed), on `Admin` only, guard `admin` (`protected $guard_name = 'admin'`). `Customer` doesn't use `HasRoles`, so `$customer->can('{permission}')` is always `false`.
- Admin roles (from `docs/technical-spec.md` §3): `super_admin`, `compliance_officer`, `relationship_manager`, `operations`, `content_editor`, `auditor`. Customers have no role; their access comes from ownership checks in policies.
- Permission names are `{resource}.{action}`: snake_case plural resource, verb action. Standard actions are `view`, `create`, `update`, `delete`, plus domain verbs `approve`, `reject`, `export`, `publish`. Examples: `investments.view`, `withdrawals.approve`, `kyc_applications.review`, `content.publish`.
- Define every permission once in `PermissionEnum` (`case WITHDRAWALS_APPROVE = 'withdrawals.approve';`) and give each role its permissions in `RoleEnum::permissions()`. `RolesAndPermissionsSeeder` creates both and is safe to re-run on every deploy: staff can edit roles in the back office, so it never resets an existing role's permissions, only adds newly created ones. Never type a permission string anywhere else.
- `super_admin` is granted everything through `Gate::before()` in `AppServiceProvider` (already in place). It returns `null`, not `false`, for everyone else, so policies still run.
- Policy methods type the user as `Admin|Customer`. Use `instanceof Customer` only for an **ownership** branch. Admin capability always comes from `can()`.

## Policies

- One `{Model}Policy` per model in `app/Policies/`, auto-discovered (or `#[UsePolicy]` on the model). Generate with `php artisan make:policy {Model}Policy --model={Model} --no-interaction`.
- Each method combines a **permission** and a **record rule**:

```php
public function view(Admin|Customer $user, Investment $investment): bool
{
    return $user->can(PermissionEnum::INVESTMENTS_VIEW->value)        // admins with permission
        || ($user instanceof Customer && $investment->clientAccount->hasMember($user)); // owners
}

public function approve(Admin|Customer $user, Withdrawal $withdrawal): Response
{
    if (! $user->can(PermissionEnum::WITHDRAWALS_APPROVE->value)) {
        return Response::deny('You cannot approve withdrawals.');
    }

    return $withdrawal->requested_by === $user->id // maker ≠ checker
        ? Response::deny('The initiator cannot approve their own request.')
        : Response::allow();
}
```

- Return `Response::deny('reason')` when the client needs to know why. Use `Response::denyAsNotFound()` when merely revealing that a record exists would leak data (another customer's record).
- Keep policies free of side effects and of queries beyond loaded relations. Eager-load what they need in the controller or the service.
- Use a standalone **Gate** (`Gate::define` in `AppServiceProvider`) only for checks that aren't about a model, e.g. `view-reports`, `access-admin-dashboard`.

## Middleware

- `EnsureUserType` (alias `user.type`) returns 403 if the authenticated user's type doesn't match the route file.
- `EnsureMfaVerified` (`mfa.verified`) and `EnsureRecentlyVerified` (`step-up`) are covered in the `access-control-and-audit` skill.
- Register aliases in `bootstrap/app.php` → `withMiddleware()->alias([...])`.

## Tests that must exist for every policy

- A customer can't see another customer's record. Assert a 404 or 403, as the policy chooses.
- An admin without the permission gets 403; with it, 200.
- A customer token on an admin route gets 403 (`user.type`).
- For maker-checker policies, the maker can't approve.
