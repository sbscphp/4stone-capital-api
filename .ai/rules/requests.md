# Form Requests — `app/Http/Requests/**`

## Location and naming

- Path: `app/Http/Requests/{Domain}/{Create|Update|Action}{Entity}Request.php`, e.g. `Investment/CreateInvestmentRequest`, `Withdrawal/ApproveWithdrawalRequest`.
- When create and update share almost every rule, one request may serve both. Use the `$required = $this->isMethod('post') ? 'required' : 'sometimes';` pattern. Split the request once the rules diverge.

## Rules

- Write rules as arrays, never pipe strings: `'amount' => ['required', 'integer', 'min:100000']`.
- Use rule objects instead of string literals:
  - enums: `Rule::enum(InvestmentStatusEnum::class)`
  - foreign references by UUID: `Rule::exists('investment_plans', 'uuid')`
  - uniqueness on update: `Rule::unique('users', 'email')->ignore($this->route('user'))`
- Inputs that point at another record are named `{relation}_id` and carry that record's **UUID**. The service resolves the UUID to the internal id.
- Money arrives as an **integer in kobo** (`['required', 'integer', 'min:1']`) with a `currency` field where more than NGN is possible. Never accept negative amounts. Validate dates with `date` plus `after:`/`before:` where it applies.
- Return type: `@return array<string, ValidationRule|array<mixed>|string>`.

## List requests

- Every list endpoint uses `List{Entity}Request extends App\Http\Requests\BaseListRequest`, which already validates `search`, `sort`, `from`, `to`, and `per_page`. Add only the resource's own filters, in `filters()`.
- The service applies the shared parameters with the `BaseService` helpers: `applySearch()`, `applyDateRange()`, `applySort()`, and `paginateQuery()`.

## Authorization

- `authorize()` returns `true` when a route middleware or policy already covers the request. Otherwise call the policy here: `return $this->user()->can('update', $this->route('investment'));`.

## Optional hooks (only when needed)

- `prepareForValidation()`: normalise input, such as trimming, lower-casing an email, or casting `"true"` to a bool.
- `messages()` / `attributes()`: only for messages a client will actually see and the defaults read poorly.
- `after()`: cross-field or DB-dependent checks that a rule can't express.

## Do not

- Put business logic or writes here.
- Read `$this->all()` downstream. Controllers pass `$request->validated()` (or `safe()->only([...])`).
