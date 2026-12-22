# Controllers — `app/Http/Controllers/**`

## Location and base

- Controllers are **model-based and modular**: `app/Http/Controllers/v1/{Module}/{Model}Controller.php`, with the namespace `App\Http\Controllers\v1\{Module}`. Usually the module is the model name, e.g. `v1/Investment/InvestmentController`, `v1/Kyc/KycApplicationController`.
- **One controller per model serves every audience.** Admin, client, and public routes all point at the same controller. Don't create `Admin/` or `Client/` controller folders. Differences in access go through permissions, gates, and policies (`authorization.md`). Differences in data go through the service's actor scoping (`services.md`).
- Webhook receivers go in `app/Http/Controllers/v1/Webhook/`. Payment gateways share one invokable `PaymentWebhookController` bound to `{gateway}` (`PaymentGatewayEnum`). Other providers get a `{Provider}WebhookController`. The controller only hands the request to a service: the adapter verifies the signature, the service stores the event once and queues processing, and the controller returns 200.
- Extend `App\Http\Controllers\BaseApiController`, which uses the `ApiResponse` trait and, when listing, `HasPagination`.
- Generate with `php artisan make:controller v1/{Module}/{Model}Controller --api --model={Model} --no-interaction`, then delete any actions you don't use. Don't leave stubbed `//` methods behind.

## Shape

- Use the resource actions `index`, `store`, `show`, `update`, and `destroy` first. Add a named action for a state change on the model (`approve`, `reject`, `liquidate`). If a controller grows past roughly 7 actions, split the state changes into `{Model}{Action}Controller` (e.g. `WithdrawalApprovalController`) in the same module.
- Inject the model's service through the constructor: `public function __construct(private readonly InvestmentService $investmentService) {}`.
- Each action should do the following, in this order:
  1. **Authorize** with the model's policy: `Gate::authorize('view', $investment)` / `Gate::authorize('viewAny', Investment::class)`, or in the FormRequest's `authorize()`. Route `permission:` middleware is the first gate; the policy is the per-record gate.
  2. Take a `FormRequest`. Use inline `$request->validate()` only for one or two query filters.
  3. Call **one** service method, passing the actor (`$request->user()`), `$request->validated()`, and/or the bound model.
  4. Return a response helper that wraps a Resource.
- Use route model binding by UUID (`show(Investment $investment)`). Don't look models up by hand.
- Declare a `JsonResponse` return type on every action.

## Do not

- Branch on user type in a controller (`if ($user->isAdmin())`). Put access decisions in the policy and data visibility in the service's actor scope.
- Put queries, business rules, `DB::transaction`, or job dispatches here. They belong in the service.
- Use `try/catch` to turn exceptions into responses. The exception handler does that.
- Return a model or array directly. Always go through a Resource and the envelope helpers.

## Example

```php
class InvestmentController extends BaseApiController
{
    public function __construct(private readonly InvestmentService $investmentService) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Investment::class);

        $investments = $this->investmentService->paginate($request->user(), $request->query());

        return $this->paginatedResponse(InvestmentResource::collection($investments), 'Investments retrieved');
    }

    public function store(CreateInvestmentRequest $request): JsonResponse
    {
        $investment = $this->investmentService->create($request->user(), $request->validated());

        return $this->createdResponse(new InvestmentResource($investment), 'Investment created');
    }

    public function show(Investment $investment): JsonResponse
    {
        Gate::authorize('view', $investment);

        return $this->successResponse(new InvestmentResource($investment->load('plan')), 'Investment retrieved');
    }
}
```

The same `InvestmentController@index` is mounted at `GET /api/v1/admin/investments` (all investments, permission `investments.view`) and `GET /api/v1/client/investments` (the customer's own). The policy and the service's `visibleTo($actor)` scope produce the difference.

Messages are short and sentence-case, in the form "{Entity} {past-tense verb}" (e.g. `Investment created`).
