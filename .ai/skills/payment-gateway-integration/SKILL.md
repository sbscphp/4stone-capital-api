---
name: payment-gateway-integration
description: "Use when building or changing anything that talks to a payment gateway (AlajePay, Paystack, Flutterwave) in the 4Stone API: checkout initialisation, dedicated virtual accounts, webhooks, transaction verification or polling, payouts/transfers, bank name enquiry, settlement reports, or gateway reconciliation. Triggers on: gateway, AlajePay, Paystack, Flutterwave, webhook, virtual account, NUBAN, checkout, transfer, payout, verify transaction, settlement."
---

# Payment gateway integration

The background is in `docs/technical-spec.md` §5.3–5.4 and §6. Read the `money-and-ledger` skill as well. Every gateway flow ends with a ledger posting.

## Structure

The conventions are in `.ai/rules/integrations.md`. What is built today:

```
app/Services/External/
├── HttpClientService.php                         # timeouts, X-Request-ID, safe retries, redacted logs
└── Payment/
    ├── Contracts/PaymentGatewayContract.php      # initialize, verify, parseWebhook, banks, resolveAccount
    ├── Adapters/{AbstractPaymentGatewayAdapter, AlajePayAdapter, PaystackAdapter, FlutterwaveAdapter}.php
    ├── Data/{InitializePaymentData, InitializedPaymentData, VerifiedPaymentData, WebhookEventData, BankData, ResolvedAccountData}.php
    └── Factory/PaymentGatewayFactory.php         # make(?PaymentGatewayEnum), forTransaction(), default()
app/Services/Transaction/{TransactionService, PaymentEventService}.php
app/Jobs/ProcessPaymentEventJob.php               # queue: payments
app/Http/Controllers/v1/Webhook/PaymentWebhookController.php   # POST /api/v1/webhooks/payments/{gateway}
```

- **Default gateway:** `PAYMENT_GATEWAY`; AlajePay for local and staging, Paystack (or Flutterwave) in production. The gateway is stored on each transaction (`transactions.gateway`), and `forTransaction()` always routes back to it, so switching the default never strands in-flight payments.
- **Gateway facts:**
  - AlajePay: Bearer `sk_*`, kobo, `Idempotency-Key` header. It issues its own reference, so ours goes in metadata and theirs is stored as `gateway_reference`. Webhook header `X-Alaje-Signature: sha256=<hmac_sha256(raw, webhook_secret)>`. Events `payment.successful` / `payment.failed`.
  - Paystack: kobo, our reference is the gateway reference. Webhook `x-paystack-signature` = `hmac_sha512(raw, secret_key)`. Event `charge.success`.
  - Flutterwave v3: **naira**, so convert with `toKobo()` / `toMajorUnit()`. `tx_ref` = our reference. Webhook `verif-hash` = configured hash. Event `charge.completed` + `data.status`.
- Adapters return normalised DTOs (kobo, `TransactionStatusEnum`). Provider shapes never leak into services.
- Audit: `payment.initialized`, `payment.initialization_failed`, `payment.completed`, `payment.failed`, `payment.amount_mismatch`, `payment.webhook_received`, `payment.webhook_rejected`, each written in the same DB transaction as the change.
- Tests: `tests/Feature/Payment/*` use `Http::preventStrayRequests()` + `Http::fake()`. Never call real sandboxes from the suite.

## Pay-in rules

1. **Initialize:** `TransactionService::initializeDeposit()` creates a `pending` transaction on the default gateway, then calls `initialize()` outside the DB transaction with our reference as the idempotency key. If that fails, the transaction is marked `failed` and audited.
2. **Webhook:** the adapter verifies the signature over the raw body. `PaymentEventService::receive()` stores the delivery once in `payment_events` (unique `gateway` + `payload_hash`), queues `ProcessPaymentEventJob` after commit for actionable events, and the endpoint returns 200.
3. **Settle:** the job calls `TransactionService::verify()`. It re-queries the gateway (never trust the webhook body), locks the row, and completes only when amount **and** currency match. A mismatch is held in `processing` and audited for review. Terminal transactions are never touched again.
4. **Still to build:** the ledger posting on completion (see `money-and-ledger`), dedicated virtual accounts, `VerifyPendingTransactionJob` polling with backoff, and the daily reconciliation below.

## Payout rules

- Pay out only to a `bank_accounts` row that has been verified through `resolveAccount()`, whose name matches the client account (fuzzy match with a threshold, logged), and that is past its cooling-off period.
- The withdrawal must be `approved` by a maker and a different checker before `initiateTransfer()`.
- Send our `reference` as the provider idempotency key (`post(..., idempotencyKey: $reference)`; AlajePay `POST /payouts` honours `Idempotency-Key`). Treat timeouts as **unknown**, not failed, and resolve them with `verifyTransfer()`. Never re-send blindly.
- A transfer that finally fails reverses the ledger hold with a reversing entry.

## Security

- No card data on our servers. Use hosted or inline checkout only (PCI SAQ-A).
- Webhook routes: no auth middleware, but signature verification, throttling, an IP allow-list where the provider publishes IPs, and the raw body kept for HMAC.
- Gateway secrets live in config/secret storage only. Redact them with `App\Supports\Redactor` before anything is logged or audited.

## Reconciliation

A daily scheduled command, `payments:reconcile {--date=}`, pulls the gateway's settled transactions for the day and compares them with `transactions` and the ledger. It records each break in `reconciliation_breaks` and alerts operations. It must be idempotent per date.
