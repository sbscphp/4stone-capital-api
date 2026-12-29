<?php

namespace App\Services\SectionType;

use App\Enums\AuditEventEnum;
use App\Enums\SectionFieldTypeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\SectionType;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The kinds of section content is built from. Once content uses a type, its fields may be added to
 * and reworded, but not removed or given another type: live pages and the frontend rely on them.
 *
 * @phpstan-import-type Field from SectionType
 */
class SectionTypeService extends BaseService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * @param  array{search?: string|null, is_active?: bool|string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, SectionType>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = SectionType::query()
            ->withExists('contentVersions')
            ->when(isset($filters['is_active']), fn (Builder $query) => $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN)));

        $this->applySearch($query, $filters['search'] ?? null, ['name', 'key', 'description']);
        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['name', 'created_at'], 'name')->orderBy('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array{key: string, name: string, description?: string|null, is_active?: bool, fields: array<int, array<string, mixed>>}  $data
     */
    public function create(Admin $actor, array $data): SectionType
    {
        return $this->transaction(function () use ($actor, $data): SectionType {
            $sectionType = SectionType::query()->create([...$data, 'fields' => $this->normalize($data['fields'])]);
            $this->auditLogService->record(AuditEventEnum::SECTION_TYPE_CREATED, $sectionType, newValues: $this->snapshot($sectionType), actor: $actor);

            return $this->loadDetails($sectionType);
        });
    }

    /**
     * @param  array{name?: string, description?: string|null, is_active?: bool, fields?: array<int, array<string, mixed>>}  $data
     */
    public function update(Admin $actor, SectionType $sectionType, array $data): SectionType
    {
        return $this->transaction(function () use ($actor, $sectionType, $data): SectionType {
            $sectionType = SectionType::query()->lockForUpdate()->findOrFail($sectionType->getKey());
            $old = $this->snapshot($sectionType);

            if (isset($data['fields'])) {
                $data['fields'] = $this->normalize($data['fields']);

                if ($sectionType->contentVersions()->exists()) {
                    $this->ensureCompatible($sectionType->fields, $data['fields']);
                }
            }

            $sectionType->fill($data);

            if ($sectionType->isDirty()) {
                $sectionType->save();
                $this->auditLogService->record(AuditEventEnum::SECTION_TYPE_UPDATED, $sectionType, $old, $this->snapshot($sectionType), actor: $actor);
            }

            return $this->loadDetails($sectionType);
        });
    }

    public function delete(Admin $actor, SectionType $sectionType): void
    {
        $this->transaction(function () use ($actor, $sectionType): void {
            SectionType::query()->lockForUpdate()->findOrFail($sectionType->getKey());

            if ($sectionType->contentVersions()->exists()) {
                throw new ApiException('Content uses this section type. Deactivate it instead.', 422);
            }

            $this->auditLogService->record(AuditEventEnum::SECTION_TYPE_DELETED, $sectionType, $this->snapshot($sectionType), actor: $actor);
            $sectionType->delete();
        });
    }

    public function loadDetails(SectionType $sectionType): SectionType
    {
        return $sectionType->loadExists('contentVersions');
    }

    /**
     * Fills in the defaults, so whoever reads a definition need not know them.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, Field>
     */
    private function normalize(array $fields): array
    {
        return array_map(function (array $field): array {
            $type = SectionFieldTypeEnum::from($field['type']);
            $clean = [
                'key' => $field['key'],
                'type' => $type->value,
                'label' => $field['label'],
                'help' => $field['help'] ?? null,
                'is_required' => (bool) ($field['is_required'] ?? false),
            ];

            foreach ($type->settings() as $setting) {
                $value = $field[$setting] ?? null;

                if ($setting === 'fields') {
                    $clean['fields'] = $this->normalize($value);
                } elseif (in_array($setting, ['is_multiple', 'is_multiline'], true)) {
                    $clean[$setting] = (bool) $value;
                } elseif ($value !== null) {
                    $clean[$setting] = in_array($setting, ['min', 'max', 'min_items', 'max_items'], true) ? $value + 0 : $value;
                }
            }

            return $clean;
        }, array_values($fields));
    }

    /**
     * @param  array<int, Field>  $old
     * @param  array<int, Field>  $new
     */
    private function ensureCompatible(array $old, array $new, string $parent = ''): void
    {
        $new = array_column($new, null, 'key');

        foreach ($old as $field) {
            $name = $parent.$field['key'];
            $match = $new[$field['key']] ?? throw new ApiException("Content uses this section type, so the field \"{$name}\" cannot be removed or renamed.", 422);

            if ($match['type'] !== $field['type'] || ($match['is_multiple'] ?? false) !== ($field['is_multiple'] ?? false)) {
                throw new ApiException("Content uses this section type, so the field \"{$name}\" must stay the same type.", 422);
            }

            if (isset($field['fields'])) {
                $this->ensureCompatible($field['fields'], $match['fields'], "{$name}.");
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(SectionType $sectionType): array
    {
        return $sectionType->only(['key', 'name', 'description', 'is_active', 'fields']);
    }
}
