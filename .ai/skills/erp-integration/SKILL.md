---
name: erp-integration
description: "Use when building or changing the integration between the 4Stone API and the Simplex ERP/CRM: creating clients in the ERP, syncing portfolios, holdings, valuations and statements, posting cash inflows/outflows, sending subscription or redemption instructions, ERP webhooks, the outbox/sync queue, or degraded mode when the ERP is down. Triggers on: ERP, Simplex, CRM, portfolio sync, holdings, valuation, NAV, statement, outbox, erp_sync."
---

# ERP integration (Simplex)

The background is in `docs/technical-spec.md` §7.2. The vendor's API details are **not yet known**. Until the vendor call happens, build against the interface below and a fake. When the real API is documented, update this skill with the endpoints, authentication, and limits.

## Systems of record

- **Platform:** identity, login, KYC evidence, consents, gateway-verified cash movements.
- **ERP:** client master record (client number), portfolios, holdings, valuations/NAV, statements, the execution of subscriptions and redemptions.
- Never write portfolio values computed by the platform as if they were the truth. Show ERP data with its "as at" timestamp.

## Structure

```
app/Services/External/Simplex/
├── Contracts/ErpClient.php      # createClient, getPortfolio, getStatement, postCashMovement, submitInstruction, getInstructionStatus
├── SimplexClient.php            # real HTTP adapter
├── FakeErpClient.php            # local/testing; bound when config('services.simplex.fake') is true
└── Data/                        # normalised DTOs
```

## Outbox pattern (writes to the ERP)

1. In the same DB transaction as the domain change, insert an `erp_sync_jobs` row: type, payload reference (IDs only), `status = pending`, and `idempotency_key = our reference`.
2. `afterCommit`, dispatch `PushErpSyncJob` to the `erp` queue. It retries with backoff (`[60, 300, 900, 3600]`). The ERP must receive our reference as its external ID, so a retry never creates duplicates.
3. On success, store the ERP IDs (`erp_client_id`, ERP transaction ID) and mark the row `synced`. After the final failure, mark it `failed` and alert operations. The admin dashboard lists the backlog and can retry.
4. A scheduled `erp:sync-pending` command re-queues stale `pending` rows, as a safety net.

## Reads from the ERP

- Cache the portfolio as `portfolio_snapshots`: refresh on login, every N minutes while the customer is active, and on ERP webhooks if the vendor offers them.
- **Degraded mode:** if the ERP is unreachable, serve the last snapshot with a `stale: true` flag and its `as_at`, and turn off actions that need fresh ERP data (redemptions). Never return a 500 to the customer because of the ERP.

## Logging and security

- Every request and response goes into `integration_logs` (system, endpoint, status, duration, correlation `X-Request-ID`), with personal data and secrets redacted.
- Credentials live in `config/services.php`, read from the environment. Use different credentials in staging and production.
- Validate and normalise ERP responses into DTOs, and handle unexpected shapes as errors. Don't propagate nulls.

## Tests

- Bind `FakeErpClient` in tests. Assert that an outbox row is written in the same transaction, that retries are idempotent, and that degraded mode serves the snapshot.
