# 4Stone Asset Management Platform: Technical Specification

| Item | Value |
| --- | --- |
| Status | Draft v0.1, based on the December 2026 client discovery call |
| Scope | Public website, customer portal, admin back office, and the API in this repository |
| Stack | Laravel 13 / PHP 8.4 API (Sanctum, Pest), separate web frontend |
| Coding rules | `.ai/rules/` (see `index.md`); project agent skills in `.ai/skills/` |

Every statement is tagged with its source:

- **[Client]**: the client said it on the call.
- **[Proposed]**: our recommendation; the client has not yet confirmed it.
- **[Open]**: still needs an answer (all listed in §13).

---

## 1. Background

- 4Stone Asset Management is a newly licensed asset manager. It got its SEC Nigeria licence in **November 2026**. [Client]
- Its parent is 4Stone Capital, a holding company that has operated for about seven years and has its own website. [Client]
- The asset management business must run **ring-fenced from the holding company**. It has separate systems and its own money flows, but it shares customers and some services through "synergy". The parent's Bank One relationship is not this business's banking platform. [Client]
- Products (e.g. a **discretionary portfolio mandate** and **mutual funds**) are being submitted to SEC for approval. **No client may be onboarded or invested until a product is approved.** The platform needs a per-product launch switch for this. [Client]
- The target is a public launch with **200,000–500,000 clients** over time, so onboarding and reconciliation must be automated, not manual. [Client]

## 2. Goals

The website must be three things at once [Client]:

1. **Informational.** It presents products, research, newsletters, fact sheets, and financial-literacy content, and the client publishes new products on it over time.
2. **A customer point of contact.** Customers can sign up, complete onboarding and KYC, log in, view their portfolio, fund their account, and request withdrawals.
3. **A content repository.** Documents can be read on the page (HTML) and downloaded as PDF, and customers can share them, e.g. on WhatsApp.

Users should be able to do everything without leaving the website ("glued to the website"). Downloading is secondary. [Client]

### Out of scope (for now)

- Advisory chat or robo-advice. Investment advice is published content plus a relationship manager.
- Stockbroking or order execution. 4Stone is not a broker.
- Running the portfolio itself: trading, valuations, and NAV. These live in the ERP (§7.2).

## 3. User types

| Model | Who | Routes | Notes |
| --- | --- | --- | --- |
| **`Customer`** | Individual, joint, or institutional (corporate) investor | `/api/v1/client/*` | One login per natural person. An institutional account has one or more authorised signatories (see §5.2). |
| **`Admin`** | 4Stone staff: compliance, operations, relationship managers, content editors, finance, super admin | `/api/v1/admin/*` | Permissions are role-based. Sensitive actions need maker-checker approval. |

Admins and customers are **separate models and tables** (`admins`, `customers`). A staff member may also be an investor under the same email, so each needs an independent identity with its own credentials, MFA, password resets, and audit trail. This separation is also good practice for segregation of duties. Both authenticate with Sanctum tokens.

Controllers and services are **model-based and shared**: the same `WithdrawalController` serves `client/withdrawals` and `admin/withdrawals`. Access is separated in three layers:

1. **Audience middleware** (`user.type:admin|customer`) on each route file.
2. **Permissions** on admin routes: roles and permissions via spatie/laravel-permission, admins only. Customers hold no permissions.
3. **Policies** per model for record-level rules: ownership, state, maker ≠ checker.

Customers only ever see their own client accounts' records, enforced by policies and query scopes. Public website routes need no login.

### Admin roles [Proposed]

| Role | Can do |
| --- | --- |
| Super admin | Manage admins and roles, system settings |
| Compliance officer | Review and approve KYC, mark PEP/EDD, see the AML queue, freeze accounts |
| Relationship manager | See assigned customers, add notes, contact the customer; cannot approve their own customers' KYC |
| Operations / finance | Review funding exceptions, approve withdrawals as checker, run reconciliation |
| Content editor | Manage products, research, newsletters, articles; publish to the site |
| Auditor (read-only) | Read everything, including the audit log |

## 4. Functional scope

### 4.1 Public website (no login)

| Feature | Detail | Source |
| --- | --- | --- |
| Product catalogue | Each product shows an HTML-rendered page plus a 1–2 page PDF to download and a Share button (WhatsApp, copy link). Products differ in structure, so content is flexible per product (rich-text sections, key facts, documents), not one fixed template. | [Client] |
| Research hub | Newsletters, research reports, fact sheets, financial-literacy articles, and investment advice. Each can be read online or downloaded as PDF, and filtered by category. | [Client] |
| Calculators | (a) Investment growth: principal, contributions, rate, years, and compounding, shown as a 5- or 10-year projection. (b) Amortisation calculator. Both run as client-side JS or a stateless API endpoint and show a "projection, not a guarantee" disclaimer. | [Client] |
| Market ticker (optional) | Nigerian Exchange (NGX) prices from a subscribed feed, either delayed or real-time. | [Open]: client asked for advice. Our recommendation is a delayed feed at most, cached server-side, and not in phase 1. |
| Onboarding entry | "Become a client": choose Individual, Joint, or Institutional. Fill the form online (§5.1), or download the PDF form and email it to a stated address. | [Client] |
| Global access | Open worldwide (`.com` domain, diaspora and foreign investors). | [Client]: see §8.6 for geo and risk controls |

### 4.2 Customer portal (logged in)

| Feature | Detail |
| --- | --- |
| Dashboard | Portfolio summary from the ERP: uninvested cash, invested assets by holding, valuation date. [Client] |
| Products | Browse products and subscribe (subscription request → ERP). |
| Fund account | Pay through the gateway, or by bank transfer to the customer's **dedicated virtual account** (§6.2). [Client] |
| Withdraw / redeem | Customer starts a request, which goes through compliance and operations review and is then paid out to a **verified, name-matched bank account** (§6.4). [Client] |
| Transactions and statements | History, PDF statements, contract notes from the ERP. |
| Profile and KYC | View and update profile; any change to identity data or bank details triggers re-verification. |
| Documents | Uploaded KYC documents and signed mandates. |
| Notifications | Email + SMS + in-app for funding received, withdrawal status, KYC outcome, new research. |
| Security | MFA, active sessions, device and login history. |

### 4.3 Admin back office

- **Onboarding queue:** review applications, KYC results, documents, PEP flag. Approve, reject, or request more information. Approval creates the client in the ERP and issues portal credentials (§5.1).
- **Customer 360:** profile, KYC history, virtual account, portfolio (from the ERP), transactions, notes, assigned relationship manager.
- **Funding exceptions:** inflows that couldn't be matched automatically (§6.3).
- **Withdrawal approvals:** maker-checker; above-threshold amounts need a second approver.
- **Products and content management:** products, documents, research, newsletters, articles; draft → review → publish, with scheduled publishing.
- **Reconciliation dashboard:** gateway vs. ledger vs. ERP, daily.
- **Audit log viewer**, admin and role management, system settings (limits, fees, email templates).
- **Reports:** onboarding funnel, AUM inflows/outflows, KYC turnaround, PEP/EDD register, regulatory exports.

## 5. Key flows

### 5.1 Onboarding and KYC

KYC is **not tiered** as it is in banking. Every customer of a given type fills the same form. What matters is the **account type** (individual, joint, institutional) and whether the customer is a **politically exposed person (PEP)**, which triggers enhanced due diligence. [Client]

```
Visitor → choose account type → create login (email + phone OTP)
       → online form (multi-step, resumable draft)
           Individual: identity, BVN, NIN, address, employment, source of funds/wealth,
                       next of kin, bank account, PEP declaration, risk questionnaire
           Joint:      the above for each holder + operating mandate (either/both to sign)
           Institutional: company details, RC number (CAC), directors, beneficial owners (≥ threshold),
                       authorised signatories (each KYC'd), board resolution, documents
       → document upload (ID, proof of address, selfie/liveness, CAC docs)
       → automated checks: BVN / NIN match, CAC lookup, sanctions and PEP screening, bank account name match
       → status: submitted → in_review (case assigned to compliance + relationship manager contacted within 24h)
       → approve / reject / needs_more_info (customer notified, can resubmit)
       → on approval: create client in ERP → issue client number + virtual account
                      → welcome email with portal access and funding instructions
```

- The PDF-and-email path stays as a fallback [Client]. An admin keys or uploads that application into the same pipeline, so every client ends up with one record.
- [Proposed] The online form is built **in this platform**, not by redirecting to the ERP's CRM portal. This keeps the user on the website, makes automated KYC possible, and keeps one source of identity data. The ERP receives the approved client through the API (§7.2). [Open]: confirm this with the client and the ERP vendor.
- Until a product is SEC-approved, sign-up can open as **waitlist / pre-registration only**, with no funding allowed. This is a launch switch per product.

### 5.2 Institutional and joint accounts

- An institutional account has many signatories, and each is a `customer` login linked through a membership with a role (`viewer`, `initiator`, `approver`).
- Withdrawals follow the account's **mandate rule** (e.g. any one / any two / all). The platform enforces it before a request reaches 4Stone ops, as in Rhodium's corporate maker-checker.

### 5.3 Funding (pay-in)

```
Customer → "Fund account"
   ├─ Card / bank / USSD via gateway checkout → webhook → verify with gateway API → credit ledger
   └─ Bank transfer to dedicated virtual account (NUBAN) → gateway webhook → verify → credit ledger
→ ledger entry (customer cash) → push "cash received" to ERP → ERP shows uninvested cash
→ notify customer
```

- Every inflow is matched **automatically** to the customer through the virtual account number or the gateway reference. The client explicitly wants no manual reconciliation. [Client]
- Inflows that can't be matched (wrong amount, third-party name mismatch, payment to a closed account) go to an exception queue. They are never auto-credited.
- [Open]: third-party payments (sender name ≠ customer name). AML standard is to hold them for compliance review.

### 5.4 Withdrawal / redemption (pay-out)

```
Customer request (amount, verified bank account) → mandate check (joint/corporate)
→ balance / liquidity check (uninvested cash in ERP, or redemption of units)
→ maker (ops) → checker (finance; plus compliance if flagged) → payout via gateway transfer API
→ payout webhook + status poll → ledger debit finalised → ERP posted → customer notified
```

- Payouts go **only** to a bank account in the customer's own name, verified by name enquiry. A newly added bank account has a cooling-off period before first use [Proposed].
- If redemption needs assets sold, the ERP and fund-operations flow decides the settlement date. The portal shows status `pending_settlement`.

## 6. Payments

### 6.1 Gateway choice [Open → Proposed]

The client hasn't chosen a gateway. Their ERP vendor reportedly has Flutterwave or Paystack connectors. [Client]

| Need | Requirement |
| --- | --- |
| Dedicated virtual accounts per customer | Required, for automatic matching |
| Inbound webhooks with signature verification + verify API | Required |
| Transfers/payouts API with name enquiry | Required |
| Card, bank transfer, USSD checkout | Required |
| Settlement into a **4Stone AM–owned** collection account (ring-fenced from the holding company) | Required; [Open]: ask whether this should be the **custodian** account, since SEC rules generally require client assets to sit with a custodian |
| International pay-in (diaspora: USD/GBP cards, FX) | Phase 2 |

[Decided] Build against a `PaymentGatewayContract` with one adapter per gateway, brought together by a `PaymentGatewayFactory`:

| Gateway | Environments | Notes |
| --- | --- | --- |
| **AlajePay** | Default for local and staging | Kobo amounts, `Idempotency-Key` support, HMAC-SHA256 webhooks |
| **Paystack** | Production default (proposed) | Kobo amounts, HMAC-SHA512 webhooks |
| **Flutterwave** | Production alternative | Naira amounts, converted to kobo in the adapter; `verif-hash` webhooks |

The default is set by `PAYMENT_GATEWAY`. Every transaction records the gateway that created it, so verification, refunds and reconciliation always go back to that gateway, and the default can be switched without stranding in-flight payments. Every gateway action and status change is written to the append-only audit log.

### 6.2 Dedicated virtual accounts

- One permanent virtual NUBAN per customer account, created at KYC approval and named "4Stone AM / {Customer Name}".
- Stored as `virtual_accounts` (provider, bank, account number, status), with exactly one active account per customer account.

### 6.3 Payment processing rules (industry standard)

1. **Never trust the client or the webhook alone.** Verify the webhook signature (HMAC), then re-query the gateway's verify endpoint before crediting.
2. **Idempotency.** Every external event is stored once in `payment_events`, keyed by `(gateway, payload_hash)` with a unique index. Replays are ignored. Outgoing transfers carry a unique, stable `reference` as the gateway idempotency key.
3. **Exactly-once credit.** Crediting runs in a DB transaction with a row lock on the account, and checks state first: `pending → completed` happens once.
4. **Amounts.** Stored in **kobo** (`unsignedBigInteger`) with a `currency` column (ISO 4217), and never floats. The amount received is compared with the amount expected; any mismatch goes to the exception queue.
5. **Webhook endpoint.** Public, rate-limited, IP-allow-listed where the provider publishes IPs. Answer 200 fast and process on a queue.
6. **Polling fallback.** For pending transactions, query the gateway with backoff (e.g. every 20s for 20 minutes, as Rhodium's `VerifyTransactionJob` does).
7. **Daily reconciliation.** A gateway settlement report, the platform ledger, and the ERP cash postings must agree. Any break raises an alert and an exception record.
8. **PCI DSS.** No card data ever touches our servers. Use hosted checkout or inline JS only, which keeps us in SAQ-A scope.

### 6.4 Internal ledger [Proposed]

The ERP is the book of record for **investments**. The platform still keeps a small **double-entry cash ledger** for money that is in transit between the gateway and the ERP:

- `ledger_accounts` (customer cash, gateway clearing, payouts clearing, fees)
- `ledger_entries` (debit/credit legs that always balance, immutable; reversals are new entries)
- `transactions` (business view: type, status, amount, reference, links to entries, ERP posting status)

This allows reconciliation and proves where every naira is, even when the ERP is unavailable.

## 7. Integrations

### 7.1 Overview

| System | Purpose | Notes |
| --- | --- | --- |
| **Payment gateway** (AlajePay / Paystack / Flutterwave) | Checkout, virtual accounts, payouts, name enquiry | §6. All integrations live in `app/Services/External/` |
| **KYC / identity provider** [Proposed: Dojah, Youverify, Smile ID, Prembly, or similar] | BVN & NIN lookup (NIBSS / NIMC), face match/liveness, CAC lookup, PEP & sanctions screening, bank account name enquiry | Behind a `KycProvider` interface so the provider can change |
| **Simplex ERP / CRM** | Client master, portfolio holdings, valuations, statements, cash postings, subscriptions/redemptions | §7.2. Vendor call pending. [Client] |
| Email (SES / Postmark / Mailgun) and SMS (Termii or similar) | OTP, notifications, newsletters | Queued; templates managed in admin |
| Media storage (**Cloudinary**) | KYC documents, public content images and PDFs | `cloudinary` filesystem disk through `CloudinaryService`; KYC documents in their own folder, never in public resources |
| NGX market data (optional) | Ticker | [Open], phase 3 at the earliest |

### 7.2 ERP integration (Simplex)

[Client] The website and ERP must be "synchronised". The client will arrange a call with the vendor for API documentation and keys.

Responsibilities [Proposed, to confirm with the vendor]:

| Data | System of record | Direction |
| --- | --- | --- |
| Login, profile, KYC evidence, consent | Platform | Platform → ERP on approval |
| Client number, account/portfolio IDs | ERP | ERP → Platform |
| Holdings, valuations, NAV, statements | ERP | ERP → Platform (pull + cache, or ERP webhook) |
| Cash inflows/outflows | Platform (gateway-verified) | Platform → ERP posting |
| Subscription and redemption instructions | Platform captures, ERP executes | Both directions with status updates |

Integration rules:

- Use an **outbox pattern**: write the domain change and an `erp_sync_jobs` row in the same DB transaction, then a queued worker pushes it to the ERP. Retries are idempotent, using our reference as the ERP's external ID.
- Portfolio reads are cached with an "as at" timestamp. The portal still works, read-only, when the ERP is down.
- Keep every request and response in `integration_logs`, with personal data and secrets redacted.
- Wrap the vendor API in `Services/External/Simplex/SimplexClient` behind an interface, so tests and local development use a fake.

## 8. Security and compliance

### 8.1 Regulatory frame (Nigeria) [Proposed checklist, to be validated by 4Stone compliance]

- **SEC Nigeria** rules for fund/portfolio managers: client onboarding, custody of client assets, reporting, record keeping, digital sub-broker/fintech guidance where it applies.
- **Money Laundering (Prevention and Prohibition) Act 2022** and SEC AML/CFT/CPF regulations: CDD, EDD for PEPs and high-risk customers, sanctions screening, transaction monitoring, STR/CTR reporting to the **NFIU** (thresholds configurable, not hard-coded).
- **Nigeria Data Protection Act 2023 (NDPA)** / NDPC regulations: lawful basis and consent, privacy notice, data-subject rights (access, correction, deletion subject to retention law), breach notification within 72 hours, DPO, cross-border transfer rules (relevant to hosting choice, §10).
- **PCI DSS:** out of scope by design (hosted checkout, §6.3).
- **Record retention:** KYC and transaction records kept for the statutory period after the relationship ends (commonly 5+ years; compliance to confirm). Soft delete only; no hard deletion of financial records.

### 8.2 Authentication

- Customers: email + password (Argon2id/bcrypt), **mandatory MFA** (TOTP app or SMS/email OTP), device recognition, and step-up OTP for withdrawals and bank-account or profile changes.
- Admins: MFA mandatory, IP allow-list or VPN optional, short session idle timeout (15 min), no self-registration.
- Sanctum tokens with abilities, short expiry, and refresh; revoke all sessions on password change.
- Account lockout and throttling on login, OTP, and password reset; generic error messages (no user enumeration).

### 8.3 Authorization

- Policies on every model; admin permissions by role.
- **Maker-checker** on withdrawals, KYC approval of PEP/high-risk customers, bank-account changes made by admins, fee/limit changes, and admin role changes. The maker can never be the checker.
- Customers can only reach their own records; route model binding is scoped to the authenticated customer.

### 8.4 Data protection

- TLS 1.2+ everywhere, HSTS.
- Field-level encryption (Laravel `encrypted` cast) for BVN, NIN, ID numbers, date of birth, bank account numbers. Store a keyed hash next to each searchable value for lookups.
- KYC files in a private bucket, encrypted at rest, served through signed URLs that expire within minutes, with each access logged.
- Masked display, e.g. `BVN ******1234`.
- No personal data in logs, error trackers, or URLs.

### 8.5 Audit and monitoring

- An append-only `audit_logs` table records actor (admin/customer/system), action, subject, before/after diff, IP, user agent, and request ID. It is written for every state change on financial and KYC records and every admin action.
- Every response carries an `X-Request-ID` header for correlation.
- Alerts on failed webhooks, reconciliation breaks, ERP sync backlog, unusual login patterns, and large or rapid withdrawals.

### 8.6 Global access and geo-risk [Client asked for advice]

[Proposed] Keep the public site open worldwide. Apply risk controls to **transactions**, not page views:

- WAF/CDN (Cloudflare or similar) with bot protection, rate limiting, and an OWASP rule set.
- Block or extra-verify sign-up and funding from **FATF high-risk / sanctioned jurisdictions**, with the list kept in configuration.
- Device and IP signals sent to the compliance risk score; step-up checks when a login comes from a new country.
- The admin back office can be restricted by IP/VPN regardless of where customers are.

### 8.7 Application security baseline

- OWASP ASVS Level 2 as the target. Run dependency scanning (`composer audit`) and static analysis in CI.
- Strict CSP and security headers; CSRF protection for any cookie-based SPA authentication.
- File uploads: allow only listed MIME types, check content (magic bytes), size limits, and virus scanning.
- Penetration test before go-live and annually; vulnerability disclosure contact.

## 9. Data model (core entities, first cut)

| Entity | Key fields | Notes |
| --- | --- | --- |
| `admins` | uuid, invited_by, first_name, last_name, email (unique), phone, password, status (`AccountStatusEnum`), two_factor_* (encrypted), last_login_at/ip | Staff; spatie roles (guard `admin`) |
| `customers` | uuid, first_name, middle_name, last_name, email (unique), phone (unique), country, password, status, email/phone_verified_at, two_factor_* (encrypted), last_login_at/ip | One per natural person; same email may also exist in `admins` |
| `roles`, `permissions` (+ pivots) | name, guard_name | spatie/laravel-permission; seeded from `RoleEnum` / `PermissionEnum` |
| `client_accounts` | uuid, type (`ClientAccountTypeEnum`: individual/joint/institutional), erp_client_id, status, risk_rating, is_pep, relationship_manager_id, approved_at | The investing entity |
| `client_account_members` | client_account_id, customer_id, role, can_approve | Joint holders and corporate signatories |
| `kyc_applications` | uuid, client_account_id, status (`KycStatusEnum`), submitted_at, reviewed_by, decision_reason | Versioned on resubmission |
| `kyc_checks` | application_id, type (bvn/nin/cac/liveness/pep/sanctions/bank), provider, result, raw_response (encrypted) | Evidence trail |
| `kyc_documents` | application_id, type, path, mime, checksum, verified_at | Private storage |
| `bank_accounts` | client_account_id, bank_code, account_number (encrypted), account_name, verified_at, is_default | Payouts only here |
| `virtual_accounts` | client_account_id, provider, bank_name, account_number, status | One active per account |
| `transactions` | uuid, client_account_id, type (`TransactionTypeEnum`), status (`TransactionStatusEnum`), amount (kobo), currency, reference (unique), provider_reference, erp_sync_status, metadata | Business view |
| `ledger_accounts`, `ledger_entries` | double-entry legs, amount (kobo), direction | Immutable |
| `payment_events` | provider, event, provider_reference (unique with provider), payload, processed_at | Webhook idempotency |
| `withdrawal_requests` | uuid, client_account_id, bank_account_id, amount, status, maker_id, checker_id, approvals | Maker-checker |
| `approval_requests` | approvable (morph), action, status, requested_by, decided_by, reason | Generic maker-checker |
| `products` | uuid, slug, name, category, summary, body (rich content), key_facts (json), risk_level, min_investment, status (draft/approved/live/closed), sec_approval_ref, is_open_for_subscription | Flexible content per product |
| `content_items` | uuid, type (`ContentTypeEnum`: research/newsletter/fact_sheet/article/advice), title, slug, excerpt, body, pdf_path, published_at, author_id, status | Research hub |
| `portfolio_snapshots` | client_account_id, as_at, cash, total_value, holdings (json) | Cached from ERP |
| `erp_sync_jobs`, `integration_logs` | outbox + logs | §7.2 |
| `audit_logs`, `notifications`, `settings` | | |

## 10. Non-functional requirements

| Area | Target |
| --- | --- |
| Scale | Design for 500k customers. All lists paginated, indexed by query pattern; heavy work queued. |
| Availability | 99.9% for the portal. Degraded read-only mode when the ERP is down. |
| Performance | API p95 under 300 ms for reads (excluding ERP calls); public pages served through a CDN. |
| Queues | Redis-backed queues; separate queues for `payments`, `erp`, `kyc`, `notifications`, `default`. |
| Backups | Daily full + point-in-time recovery; RPO 15 min, RTO 4 h; restore tested quarterly. |
| Observability | Structured logs, error tracking, uptime checks, queue and webhook dashboards. |
| Environments | local → staging (gateway and KYC sandboxes, ERP test) → production; separate credentials per environment. |
| Accessibility | WCAG 2.1 AA on the public site and portal. |

### Hosting [Client asked for advice → Proposed]

- The domain is registered at **Namecheap** and the client will hand it over. Namecheap's shared hosting is **not suitable** for a regulated financial platform. Keep Namecheap for the domain registration only, and point DNS to Cloudflare.
- Recommend managed cloud hosting with managed MySQL/Postgres, Redis, queues, and object storage, for example **Laravel Cloud** (already configured in this project's Boost setup) or **AWS** (`af-south-1` Cape Town for latency).
- [Open]: **data residency.** Confirm with 4Stone compliance whether SEC or NDPA obligations require customer data to be hosted in Nigeria (e.g. a Lagos data centre / local cloud). This decides the hosting provider and must be settled before production.

## 11. API conventions (summary)

- REST, JSON, base `/api/v1`. `routes/api.php` loads `routes/api/v1/{public,auth,client,admin,webhooks}.php`. Customer routes are under `/api/v1/client`, admin routes under `/api/v1/admin`, and webhooks under `/api/v1/webhooks/{provider}`. Public website routes have no prefix.
- Envelope: `{ success, message, data, meta? }`; errors: `{ success: false, message, errors? }`. Requests carry an `X-Request-ID` header.
- Public IDs are UUIDs; internal IDs are never exposed.
- Money crosses the API as integer kobo plus `currency`. The frontend formats it for display.
- Code conventions: see `.ai/rules/` (model-based controllers → services → models, policies and permissions, `{Name}Enum` enums with `UPPER_CASE` cases and lowercase values, idempotent migrations).

Indicative endpoint groups:

| Group | Examples |
| --- | --- |
| Auth | `POST auth/client/register`, `auth/client/login`, `auth/admin/login`, `auth/{client\|admin}/mfa/verify`, `auth/{client\|admin}/password/forgot`, `auth/{client\|admin}/password/reset` |
| Client | `client/kyc-applications`, `client/kyc-applications/{kycApplication}/documents`, `client/portfolio`, `client/statements`, `client/fundings`, `client/virtual-account`, `client/transactions`, `client/withdrawals` |
| Content (public) | `GET products`, `GET products/{slug}`, `GET content?type=research`, `GET content/{slug}/download` |
| Calculators | `POST tools/investment-projection`, `POST tools/amortization` (stateless) |
| Admin (same controllers, permission-gated) | `admin/kyc-applications/{kycApplication}/approve`, `admin/users`, `admin/client-accounts`, `admin/transactions`, `admin/withdrawals/{withdrawal}/approve`, `admin/products`, `admin/content`, `admin/reconciliation`, `admin/audit-logs`, `admin/roles` |
| Webhooks | `POST webhooks/paystack`, `POST webhooks/flutterwave`, `POST webhooks/simplex` |

## 12. Delivery phases [Proposed]

| Phase | Scope |
| --- | --- |
| **0. Foundations** | Repo conventions, environments, CI, hosting decision, brand assets, design prototypes, gateway and KYC provider chosen, ERP API documentation obtained |
| **1. Public site + content (can launch before SEC product approval)** | CMS for products and research, HTML + PDF + share, calculators, waitlist/pre-registration, admin content roles |
| **2. Onboarding & KYC** | Customer auth + MFA, individual/joint/institutional forms, automated checks, admin review queue, audit log, ERP client creation |
| **3. Money movement** | Virtual accounts, gateway checkout, webhooks, ledger, withdrawals with maker-checker, reconciliation, notifications |
| **4. Portfolio & ERP sync** | Portfolio dashboard, statements, subscriptions/redemptions via ERP, degraded mode |
| **5. Enhancements** | Diaspora FX payments, NGX ticker, advanced reports, mobile app |

Go-live gates: SEC product approval, penetration test passed, DPIA (NDPA) completed, reconciliation proven in staging, compliance sign-off on KYC and AML rules.

## 13. Open questions

| # | Question | Owner |
| --- | --- | --- |
| 1 | Production gateway: Paystack or Flutterwave (AlajePay is used for local/staging)? Is the collection account the custodian's account or a 4Stone AM account? | Client + us |
| 2 | Will the online form live in our platform (recommended) or the Simplex CRM portal? | Client + ERP vendor |
| 3 | Simplex API: authentication, endpoints, webhooks, sandbox, rate limits, client-ID mapping | ERP vendor |
| 4 | Which KYC/identity provider, and which checks are mandatory per account type? | Client compliance |
| 5 | Data-residency requirement (Nigeria-only hosting?) | Client compliance |
| 6 | Withdrawal approval thresholds, cut-off times, and settlement timelines per product | Client ops |
| 7 | Policy on third-party payments and foreign investors (FX, extra KYC documents for non-residents) | Client compliance |
| 8 | Product list, product fields, and minimum investment per product; SEC approval timeline | Client |
| 9 | Is the NGX ticker wanted, and real-time or delayed? Licensing cost? | Client |
| 10 | Brand assets, reference websites, final domain | Client (promised on call) |

## 14. Glossary

- **AUM:** assets under management.
- **BVN / NIN:** Bank Verification Number (NIBSS) / National Identification Number (NIMC).
- **CDD / EDD:** customer / enhanced due diligence.
- **Discretionary mandate:** the manager invests on the client's behalf within an agreed risk and liquidity profile.
- **Maker-checker:** one person initiates an action, a different person approves it.
- **NUBAN:** Nigerian 10-digit bank account number format.
- **PEP:** politically exposed person.
- **Virtual account:** a dedicated NUBAN issued by the gateway's bank that routes deposits to the collection account while identifying the payer.
