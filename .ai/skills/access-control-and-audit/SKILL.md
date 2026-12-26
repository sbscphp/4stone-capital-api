---
name: access-control-and-audit
description: "Use when building authentication, authorization, or audit features in the 4Stone API: customer and admin guards, Sanctum tokens and abilities, MFA/OTP and step-up verification, sessions and devices, admin roles and permissions, policies, maker-checker approvals, joint/corporate signatory mandates, audit logging, rate limiting, or security headers. Triggers on: login, MFA, OTP, guard, token, role, permission, policy, approve, maker-checker, mandate, signatory, audit log, throttle."
---

# Access control and audit

The background is in `docs/technical-spec.md` §3 and §8.2–8.5.

## Two models: Admin and Customer

- `App\Models\Admin` (`admins`) and `App\Models\Customer` (`customers`). Both use Sanctum `HasApiTokens`; only `Admin` uses spatie `HasRoles` (guard `admin`).
- They are separate because the **same email may be both a staff member and an investor**. Each identity has its own password, MFA, reset tokens (`admin_password_reset_tokens` / `customer_password_reset_tokens`), sessions, and audit trail.
- Login endpoints are per model: `POST auth/client/login` and `POST auth/admin/login`. Never look a person up by email across both tables.
- `auth:sanctum` resolves a token to whichever model owns it. `user.type:admin|customer` (`EnsureUserType`) then checks the model class and that `status` is `AccountStatusEnum::ACTIVE`.
- Admin routes (`routes/api/v1/admin.php`) and client routes (`routes/api/v1/client.php`) call the **same model-based controllers**, separated by audience middleware, `permission:` middleware, and policies. See `.ai/rules/authorization.md` and `.ai/rules/routes.md`.
- Admins can't self-register. An admin is created by another admin with the `admins.create` permission, through an invite (`invited_by`).
- Already in place: `config/auth.php` guards and password brokers, `EnsureUserType`, the spatie middleware aliases, `Gate::before` for `super_admin`, `RoleEnum`/`PermissionEnum`, `RolesAndPermissionsSeeder`, and tests in `tests/Feature/Authorization/`.

## Authentication

- Password hashing uses the framework default. Enforce a password policy with `Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised()`.
- MFA is mandatory: TOTP, or an OTP by email/SMS. Issue the full-ability token **only after** MFA succeeds. Before that, issue a short-lived token with the single ability `mfa:verify`.
- **Step-up** (fresh OTP within the last 5 minutes) is required for withdrawals, adding or changing a bank account, changing the email/phone/password, and approving actions as a signatory. Implement it as `EnsureRecentlyVerified` middleware.
- Throttle by IP and identifier with named limiters (`throttle:auth`, `throttle:otp`). Lock the account after repeated failures, and keep error messages generic.
- OTPs are hashed at rest, single use, expire after ≤ 10 minutes, and are bound to a purpose (`OtpPurposeEnum`).
- Changing the password revokes all other tokens. Admin tokens have a short idle expiry.

## Authorization

- Follow `.ai/rules/authorization.md`: three layers (audience middleware → permission → policy), with permissions from `PermissionEnum` and one `{Model}Policy` per model.
- Customers are scoped to the client accounts they belong to (through `client_account_members`): the policy handles single records, the model's `visibleTo($actor)` scope handles lists. Use scoped bindings so `/client-accounts/{clientAccount}/transactions/{transaction}` can't cross accounts.
- Never compare role names in business code; ask `$user->can('…')`. Use `instanceof Customer` only for ownership branches.

## Maker-checker

- A generic `approval_requests` table (morph `approvable`, action, payload hash, `requested_by`, `decided_by`, status, reason).
- The service creates the request, and the action runs **only** inside `ApprovalService::approve()` after these checks:
  - `decided_by` ≠ `requested_by`,
  - the approver holds the permission,
  - the payload hash is unchanged.
- It applies to: withdrawals (over a threshold, or always, depending on configuration), PEP/high-risk KYC approval, admin edits to bank accounts, fee/limit/setting changes, and admin role grants.
- Joint and corporate mandates (`any_one`, `any_two`, `all`) are checked before a request reaches 4Stone operations.

## Audit log

- `audit_logs` is append-only, with no update or delete path in code. Columns: actor type and ID, action, subject (morph), `before`/`after` JSON (personal data masked), IP, user agent, request ID, timestamp.
- Write it from services (or a `RecordsAudit` concern or observer) for every state change on financial, KYC, permission, and setting records, and for every admin read of KYC documents.
- Attach an `X-Request-ID` header to every request (middleware) and include it in logs and in the response `meta`.

## Baseline HTTP security

Add middleware for security headers (HSTS, CSP, `X-Content-Type-Options`, `Referrer-Policy`, `Frame-Options`). Use CORS limited to known frontend origins and keep the frontend URL in config. Never echo stack traces in responses (`APP_DEBUG=false` outside local).

## Tests that must exist

- A customer token is rejected on admin routes, and the reverse (`user.type`).
- Access to another account's records is denied.
- The maker cannot approve their own request.
- Step-up is required for a withdrawal.
- Audit rows are written for approvals.
