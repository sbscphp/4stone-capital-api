# Integrations — `app/Services/External/**`

Every call to a third party lives under `app/Services/External/`. Nothing else in `app/` builds an `Http::` request or uses a vendor SDK directly.

## Layout

```
app/Services/External/
├── HttpClientService.php           # base for every HTTP integration
├── Payment/
│   ├── Contracts/PaymentGatewayContract.php
│   ├── Adapters/                    # AbstractPaymentGatewayAdapter + one adapter per gateway
│   ├── Data/                        # readonly DTOs the rest of the app sees
│   └── Factory/PaymentGatewayFactory.php
└── Media/
    ├── CloudinaryService.php        # through the `cloudinary` filesystem disk
    └── Data/UploadedMediaData.php
```

A new **kind** of integration (KYC, SMS, ERP) gets its own folder with the same parts: `Contracts/`, `Adapters/`, `Data/`, and a `Factory/` once there is more than one provider. A single-provider integration can be one `{Provider}Service` class extending `HttpClientService`, until a second provider arrives.

## Rules

- **Extend `HttpClientService`.** Declare `baseUrl()`, `headers()`, and `idempotencyHeader()` if the provider has one, then call `get()`/`post()`. It sets timeouts, JSON, `X-Request-ID`, `throw()`, and logs failures without bodies.
- **Retries:** reads retry on connection errors, 429, and 5xx. A POST that writes retries **only** with an idempotency key the provider honours (`post($uri, $data, idempotencyKey: $reference)`). A POST that reads (account lookup) can pass `retryable: true`. Never retry a write without a key, because it can create a second charge or payout.
- **Normalise at the edge.** Adapters return `final readonly` DTOs from `Data/`. Amounts are always **kobo** `int` (convert with bcmath, as `toKobo()`/`toMajorUnit()` do), and statuses are our enums. Gateway field names and units never leave the adapter. Keep the raw payload in a `raw` property for storage only.
- **Errors:** turn transport and API failures into a domain exception that extends `ApiException` (`PaymentGatewayException`, 502). The client sees a generic message; the provider's message is kept as `previous`. A 2xx with `status: false` is still a failure.
- **Config:** credentials go in `config/services.php` (media in `config/filesystems.php`), read from `env()` there only. A missing credential throws a `LogicException` when it is used, not at boot. Add every new key to `.env.example` with an empty value.
- **Resolve through the container**, never `new`. A factory takes `Container` and maps an enum to the class (`PaymentGatewayEnum::adapter()`), so tests can swap any adapter with `$this->mock()`.
- **Webhooks:** the adapter verifies the signature against the **raw body** (`$request->getContent()`) with `hash_equals`, and returns a normalised event. Controllers never check signatures.
- **Never log secrets or PII.** Pass payloads through `App\Supports\Redactor::redact()` before logging or auditing.
- **Tests:** `Http::preventStrayRequests()` and `Http::fake()` per adapter, plus `Sleep::fake()` when testing retries. Cover request shape, response mapping, unit conversion, and a valid and an invalid signature. Never hit a real sandbox from the suite.

## Payment gateways

- `PaymentGatewayEnum`: ALAJEPAY, PAYSTACK, FLUTTERWAVE. The default comes from `services.payment.default` (`PAYMENT_GATEWAY`): `alajepay` outside production, `paystack` in production unless overridden.
- The gateway is **stored on every transaction**. New payments use `$factory->make()`; anything touching an existing transaction uses `$factory->forTransaction($transaction)`. That makes switching the default safe: in-flight payments still verify where they started.
- Flow (see `TransactionService`, `PaymentEventService`):
  1. Create the pending transaction and audit it, then call the gateway **outside** the DB transaction, with our reference as the idempotency key.
  2. A webhook hits `POST /api/v1/webhooks/payments/{gateway}`. The adapter verifies the signature, the delivery is stored once in `payment_events` (unique gateway + payload hash), `ProcessPaymentEventJob` is queued after commit, and the endpoint returns 200.
  3. The job calls `TransactionService::verify()`, which re-queries the gateway, locks the row, and settles only if amount **and** currency match. A mismatch is held in `processing` with an audit entry. Every status change writes an audit entry in the same DB transaction.
- Adding a gateway: add a case plus `adapter()` mapping to the enum, an adapter extending `AbstractPaymentGatewayAdapter`, a config block, `.env.example` keys, and a dataset row in `PaymentGatewayAdaptersTest`.

## Media

- Upload through `CloudinaryService::upload($fileOrBase64, 'kyc/'.$customer->uuid)` after the FormRequest has validated type and size. Store `retrieval_id` on the model and resolve the URL with `url()` when it is needed.
- KYC and other personal documents go in their own directory and are never exposed in public resources.
