# Enums — `app/Enums/**`

## Naming

- File and class: `{Name}Enum` — a singular PascalCase noun naming the concept, suffixed with `Enum` (no `e` prefix): `TransactionStatusEnum`, `InvestmentTypeEnum`, `PayoutFrequencyEnum`. File name matches the class: `app/Enums/TransactionStatusEnum.php`.
- Cases: **UPPER_SNAKE_CASE** (`case PENDING = 'pending';`, `case PENDING_APPROVAL = 'pending_approval';`). This project rule **overrides** the Boost guideline in `CLAUDE.md` that asks for TitleCase enum keys.
- Backing values: string-backed, **lowercase** snake_case values. These values are what the DB stores and the API returns, so **never change a value once it's in use**. Add a new case and migrate the data instead.

## Skeleton

```php
enum TransactionStatusEnum: string
{
    use HasEnumHelpers; // values(), options()

    case PENDING = 'pending';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case REVERSED = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::COMPLETED => 'Completed',
            self::FAILED => 'Failed',
            self::REVERSED => 'Reversed',
        };
    }

    public function isTerminal(): bool
    {
        return $this !== self::PENDING;
    }
}
```

## Rules

- Put shared helpers (`values(): array`, `options(): array{value,label}[]`) in one trait at `app/Enums/Concerns/HasEnumHelpers.php`. Create it the first time it's needed, then reuse it.
- Put state questions on the enum (`isTerminal()`, `canTransitionTo(self $to)`) instead of scattering `in_array($status, [...])` checks.
- Use enums everywhere the value appears:
  - in model `casts()`,
  - in validation with `Rule::enum(...)`,
  - in migration defaults with `->default(TransactionStatusEnum::PENDING->value)`,
  - in comparisons (`$model->status === TransactionStatusEnum::COMPLETED`).
- Store enums in `string` columns, not DB `enum` columns, so adding a case needs no schema change.
- Use plain constants instead of an enum only for values that never reach the DB or the API.
