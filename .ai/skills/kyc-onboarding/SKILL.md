---
name: kyc-onboarding
description: "Use when building customer onboarding, KYC or AML features in the 4Stone API: individual/joint/institutional applications, document uploads, BVN/NIN/CAC verification, liveness, PEP and sanctions screening, admin KYC review and approval, re-verification on profile or bank changes, risk rating, or handling sensitive personal data (PII). Triggers on: onboarding, KYC, BVN, NIN, CAC, PEP, sanctions, EDD, ID document, liveness, compliance review, PII, NDPA."
---

# KYC and onboarding

The background is in `docs/technical-spec.md` §5.1–5.2 and §8. Asset-management KYC is **not tiered**. Every customer fills the same form for their account type (`ClientAccountTypeEnum`: `INDIVIDUAL`, `JOINT`, `INSTITUTIONAL`). A PEP flag or a high-risk signal triggers **enhanced due diligence**.

## Flow and states

`KycStatusEnum`: `DRAFT → SUBMITTED → IN_REVIEW → (NEEDS_MORE_INFO → SUBMITTED) → APPROVED | REJECTED`.

- Only the allowed transitions are possible. Put them on the enum (`canTransitionTo()`).
- Resubmission creates a new application version; the old one is kept for the audit trail.
- **Approval** happens in one service method, `KycApplicationService::approve(Admin $reviewer, KycApplication $application)`, authorised by `KycApplicationPolicy::approve` (permission `kyc_applications.approve`), which:
  - checks that the reviewer is not the relationship manager who submitted on the customer's behalf,
  - requires a second approver (maker-checker) when the customer is a PEP or high-risk,
  - sets the client account to active, and
  - `afterCommit` dispatches `CreateErpClientJob` and `CreateVirtualAccountJob` and sends the welcome notification.
- While a product isn't SEC-approved, an approved customer may not fund. Check `products.is_open_for_subscription`.

## Verification checks

- Each check (`bvn`, `nin`, `cac`, `liveness`, `pep`, `sanctions`, `bank_account`) is a `kyc_checks` row with the provider, its result, the matched fields, and the raw response (encrypted).
- Providers sit behind `Services/External/Kyc/Contracts/KycProvider` with normalised DTOs, so the vendor can change (Dojah, Youverify, Smile ID…).
- Run checks as queued jobs (`kyc` queue) after submission. Never block the HTTP request on the provider.
- Name matching is fuzzy with a configured threshold. A mismatch goes to manual review; it is never an automatic rejection.
- Institutional accounts: run a CAC lookup, then a KYC check for **every director, beneficial owner above the threshold, and authorised signatory**.
- Sanctions and PEP screening runs at onboarding and again on a schedule (`kyc:rescreen`).

## Personal data rules (NDPA 2023)

- Use the `encrypted` cast for BVN, NIN, ID number, date of birth, and bank account number. Add a `*_hash` column (HMAC with an app key) when a value must be searchable or unique.
- Resources return masked values only (`******1234`), unless the endpoint is admin-only and permission-checked.
- Documents go in a **private** disk, under a non-guessable path. Validate their MIME type by magic bytes, cap their size, and scan them for viruses. Serve them only through `temporaryUrl()` (≤ 5 min), and audit-log every access.
- Never put personal data in logs, exception messages, queue payloads (pass IDs, not data), or URLs.
- Record consent: `consents` holds the privacy notice version, timestamp, and IP.
- Retention: soft delete only. Purging follows the retention policy command, never an ad-hoc delete.

## Re-verification triggers

Changing the name, date of birth, BVN, or NIN, or adding a bank account, sets the relevant check back to pending. It also blocks withdrawals until the change is re-verified or an admin approves it, with a step-up OTP required from the customer.

## Tests that must exist

- Each status transition, including illegal ones being rejected.
- PEP approval requires two different admins.
- A customer cannot read another customer's documents; signed URLs expire.
- Personal data is masked in customer and RM-level resources.
