---
name: money-and-ledger
description: "Use whenever code stores, calculates, moves, or reports money in the 4Stone API: amounts, balances, the double-entry cash ledger, transactions, fees, interest or projection maths, withdrawals, reconciliation, or any migration/model/service with an amount or currency column. Triggers on: amount, kobo, naira, balance, ledger, debit, credit, transaction status, fee, interest, payout, reconcile. Do not use for display-only formatting on the frontend."
---

# Money and ledger

The background is in `docs/technical-spec.md` §6.3–6.4 and §9. Code conventions are in `.ai/rules/`.

## Representation

- Store money as an **integer in kobo** (`unsignedBigInteger`), always with a `currency` (ISO 4217, default `NGN`). This rule has no exceptions.
- Convert at the edges only: requests and resources carry kobo integers, and the frontend formats them.
- Rates and percentages use `decimal(9, 6)`. For interest and projection maths, use `bcmath` (`bcmul`, `bcdiv`, with explicit scale) and round once, at the end, with a named rounding mode (half-even by default unless the product terms say otherwise).
- Never use `float`, `round($float)`, or `number_format` in domain logic.

## Ledger model

- `ledger_accounts` hold one balance per (owner, purpose, currency): customer cash, gateway clearing, payout clearing, fees income.
- `ledger_entries` are **immutable** debit/credit legs. Each posting writes ≥ 2 legs in one DB transaction whose debits equal its credits. Reject an unbalanced posting with an exception.
- To correct a mistake, post a reversing entry. Never `UPDATE` or `DELETE` an entry.
- A balance is derived from its entries. A cached `balance` column is allowed for speed, but it is updated in the same transaction as the entries, and the nightly reconciliation job checks it against them.
- `transactions` give the business view (type, status, reference, provider reference, ERP sync status) and link to their entries.

## Write path checklist

1. `DB::transaction(...)`, then `lockForUpdate()` the affected ledger account rows **in a consistent order** (by id) to avoid deadlocks.
2. Re-check state inside the lock (status still `pending`, balance still sufficient).
3. Post the balanced entries, then update the transaction status (`TransactionStatusEnum`), with each transition allowed exactly once (`canTransitionTo()`).
4. Dispatch the ERP sync, notifications, and so on `afterCommit()`.
5. Record an audit log entry (actor, before/after).

## Idempotency

- Every transaction has a unique `reference` (prefix + ULID, e.g. `FND_01J...`, `WDR_01J...`), and a unique DB index enforces it.
- External events are deduplicated on `(provider, provider_reference)` with a unique index. Insert first and catch the duplicate. Don't do check-then-insert.
- Jobs that move money: `$tries = 1`, or pass the provider an idempotency key so a retry is safe.

## Status enum (baseline)

`TransactionStatusEnum`: `PENDING`, `PROCESSING`, `COMPLETED`, `FAILED`, `REVERSED`, plus `isTerminal()`. Use `PENDING_SETTLEMENT` only for redemptions that wait on fund operations.

## Tests (Pest) that must exist for any money feature

- Debits equal credits after every posting.
- A replayed webhook or event doesn't double-credit.
- Concurrent withdrawals can't overdraw the account (simulate two requests, or assert the lock is taken).
- A reversal restores the original balance exactly.
- Kobo rounding cases (1 kobo remainders, large amounts near the integer limit).
