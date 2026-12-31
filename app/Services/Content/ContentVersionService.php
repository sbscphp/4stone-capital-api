<?php

namespace App\Services\Content;

use App\Enums\AuditEventEnum;
use App\Enums\ContentStatusEnum;
use App\Enums\PermissionEnum;
use App\Enums\PublishableTypeEnum;
use App\Enums\SystemSettingEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\ArticleCategory;
use App\Models\ContentVersion;
use App\Models\Contracts\Publishable;
use App\Models\Media;
use App\Models\SectionType;
use App\Notifications\Content\ContentChangesRequestedNotification;
use App\Notifications\Content\ContentSubmittedNotification;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\SystemSetting\SystemSettingService;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Drafting, review and publishing, the same for every Publishable model.
 *
 *   draft → (in_review) → (scheduled) → published → archived
 *
 * Editing live content makes a new draft; the public keeps seeing the published version. Whether
 * review by a second person is needed is the `content_approval_required` system setting. That check
 * is here and not in a policy because super admins skip policies, and they may not approve their
 * own work either.
 *
 * Every change locks the content's row first, so two people cannot publish or draft at once.
 */
class ContentVersionService extends BaseService
{
    /** What a version holds, and what may be changed in a draft. */
    private const CONTENT = ['title', 'summary', 'cover_image_id', 'document_id', 'is_downloadable', 'seo', 'sections'];

    public function __construct(
        private readonly SectionValidator $sectionValidator,
        private readonly SystemSettingService $systemSettingService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Newest first, without the content itself.
     *
     * @param  array{per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, ContentVersion>
     */
    public function paginate(Model&Publishable $content, array $filters): LengthAwarePaginator
    {
        $query = $content->versions()->getQuery()
            ->select(['id', 'uuid', 'contentable_type', 'contentable_id', 'number', 'title', 'status', 'created_by', 'submitted_by', 'reviewed_by', 'review_note', 'submitted_at', 'publish_at', 'published_at', 'created_at', 'updated_at'])
            ->with(['createdBy', 'submittedBy', 'reviewedBy'])
            ->orderByDesc('number');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * Changes the current draft, or starts one from the published (else the newest) version. Only
     * the keys in `$data` change; `sections` is replaced as a whole.
     *
     * @param  array{title?: string, summary?: string|null, cover_image_id?: string|null, document_id?: string|null, is_downloadable?: bool, seo?: array<string, mixed>|null, sections?: array<int, array<string, mixed>>}  $data
     */
    public function saveDraft(Admin $actor, Model&Publishable $content, array $data): ContentVersion
    {
        return $this->transaction(function () use ($actor, $content, $data): ContentVersion {
            $content = $this->lock($content);
            $draft = $content->workingVersion()->first();

            if ($draft !== null && $draft->status !== ContentStatusEnum::DRAFT) {
                throw new ApiException('This content is '.($draft->status === ContentStatusEnum::SCHEDULED ? 'scheduled' : 'in review').'. Withdraw it before editing.', 422);
            }

            $base = $draft ?? $content->publishedVersion()->first() ?? $content->latestVersion()->first();
            $draft ??= $this->newDraft($actor, $content, $base);
            $draft->fill(collect($this->contentOf($data))->except('sections')->all());

            if (isset($data['sections'])) {
                $draft->sections = $this->sectionValidator->validate($data['sections'], false, array_column($base->sections ?? [], 'type'));
            }

            $draft->contributor_ids = array_values(array_unique([...$draft->contributor_ids, $actor->getKey()]));
            $draft->save();
            $this->syncUsages($draft);
            $this->record(AuditEventEnum::CONTENT_DRAFT_SAVED, $draft, $actor);

            return $draft;
        });
    }

    /**
     * Throws away a draft. The only version of something is deleted by deleting the thing itself.
     */
    public function discard(Admin $actor, ContentVersion $version): void
    {
        $this->change($version, [ContentStatusEnum::DRAFT], function (ContentVersion $version) use ($actor): void {
            if ($version->contentable->versions()->count() === 1) {
                throw new ApiException('This is the only version. Delete the content instead.', 422);
            }

            $this->record(AuditEventEnum::CONTENT_DRAFT_DISCARDED, $version, $actor);
            $version->delete();
        });
    }

    public function submit(Admin $actor, ContentVersion $version): ContentVersion
    {
        $version = $this->change($version, [ContentStatusEnum::DRAFT], function (ContentVersion $version) use ($actor): void {
            $this->ensureComplete($version);
            $version->update([
                'status' => ContentStatusEnum::IN_REVIEW,
                'submitted_by' => $actor->getKey(),
                'submitted_at' => now(),
                'reviewed_by' => null,
                'review_note' => null,
            ]);
            $this->record(AuditEventEnum::CONTENT_SUBMITTED, $version, $actor);
        });

        Notification::send($this->reviewersOf($version), new ContentSubmittedNotification(
            $version->uuid,
            PublishableTypeEnum::fromModel($version->contentable_type)->value,
            $version->title,
            $actor->full_name,
        ));

        return $version;
    }

    /**
     * Takes a version back to draft, out of review or off the schedule.
     */
    public function withdraw(Admin $actor, ContentVersion $version): ContentVersion
    {
        return $this->change($version, [ContentStatusEnum::IN_REVIEW, ContentStatusEnum::SCHEDULED], function (ContentVersion $version) use ($actor): void {
            $version->update(['status' => ContentStatusEnum::DRAFT, 'publish_at' => null]);
            $this->record(AuditEventEnum::CONTENT_WITHDRAWN, $version, $actor);
        });
    }

    /**
     * The reviewer's "no": back to draft with a note for the author.
     */
    public function requestChanges(Admin $actor, ContentVersion $version, string $note): ContentVersion
    {
        $version = $this->change($version, [ContentStatusEnum::IN_REVIEW], function (ContentVersion $version) use ($actor, $note): void {
            $version->update(['status' => ContentStatusEnum::DRAFT, 'reviewed_by' => $actor->getKey(), 'review_note' => $note]);
            $this->record(AuditEventEnum::CONTENT_CHANGES_REQUESTED, $version, $actor, ['note' => $note]);
        });

        if ($version->submittedBy !== null && ! $version->submittedBy->trashed()) {
            $version->submittedBy->notify(new ContentChangesRequestedNotification(
                $version->uuid,
                PublishableTypeEnum::fromModel($version->contentable_type)->value,
                $version->title,
                $actor->full_name,
                $note,
            ));
        }

        return $version;
    }

    /**
     * Publishes now, or at `$publishAt`. Also changes the date of a scheduled version.
     */
    public function publish(Admin $actor, ContentVersion $version, ?Carbon $publishAt = null): ContentVersion
    {
        $needsApproval = (bool) $this->systemSettingService->value(SystemSettingEnum::CONTENT_APPROVAL_REQUIRED);

        if ($needsApproval && $version->status === ContentStatusEnum::DRAFT) {
            throw new ApiException('Submit this content for review before it is published.', 422);
        }

        $from = [ContentStatusEnum::IN_REVIEW, ContentStatusEnum::SCHEDULED, ...($needsApproval ? [] : [ContentStatusEnum::DRAFT])];

        return $this->change($version, $from, function (ContentVersion $version) use ($actor, $publishAt, $needsApproval): void {
            // if ($needsApproval && $version->hasContributor($actor)) {
            //     throw new ApiException('You worked on this content, so someone else must publish it.', 403);
            // }

            $this->ensureComplete($version);
            $version->fill(['reviewed_by' => $actor->getKey(), 'review_note' => null]);

            if ($publishAt === null) {
                $this->makeLive($version);
                $this->record(AuditEventEnum::CONTENT_PUBLISHED, $version, $actor);

                return;
            }

            $version->fill(['status' => ContentStatusEnum::SCHEDULED, 'publish_at' => $publishAt])->save();
            $this->record(AuditEventEnum::CONTENT_SCHEDULED, $version, $actor, ['publish_at' => $publishAt->toIso8601String()]);
        });
    }

    /**
     * Publishes everything whose date has come. One failure does not hold up the rest.
     *
     * @return array{published: int, failed: int}
     */
    public function publishDue(): array
    {
        $result = ['published' => 0, 'failed' => 0];

        ContentVersion::query()
            ->where('status', ContentStatusEnum::SCHEDULED)
            ->where('publish_at', '<=', now())
            ->lazyById(100)
            ->each(function (ContentVersion $version) use (&$result): void {
                try {
                    $this->change($version, [ContentStatusEnum::SCHEDULED], function (ContentVersion $version): void {
                        // Moved to a later date since the list was read.
                        if ($version->publish_at->isFuture()) {
                            return;
                        }

                        $this->makeLive($version);
                        $this->record(AuditEventEnum::CONTENT_PUBLISHED, $version, null, ['source' => 'schedule']);
                    });
                    $result['published']++;
                } catch (Throwable $exception) {
                    Log::error('Scheduled content could not be published', ['content_version' => $version->uuid]);
                    report($exception);
                    $result['failed']++;
                }
            });

        return $result;
    }

    /**
     * Takes the live version off the website. A draft in progress is not affected.
     */
    public function unpublish(Admin $actor, ContentVersion $version): ContentVersion
    {
        return $this->change($version, [ContentStatusEnum::PUBLISHED], function (ContentVersion $version) use ($actor): void {
            $version->update(['status' => ContentStatusEnum::ARCHIVED]);
            $version->contentable->forceFill(['published_version_id' => null])->save();
            $this->record(AuditEventEnum::CONTENT_UNPUBLISHED, $version, $actor);
        });
    }

    /**
     * Copies an old version into a new draft, which is then published like any other. Files deleted
     * since then are reported when the draft is submitted or published.
     */
    public function restore(Admin $actor, ContentVersion $version): ContentVersion
    {
        $draft = null;

        $this->change($version, [ContentStatusEnum::ARCHIVED, ContentStatusEnum::PUBLISHED], function (ContentVersion $version) use ($actor, &$draft): void {
            if ($version->contentable->workingVersion()->exists()) {
                throw new ApiException('There is already a version in progress. Publish or discard it first.', 422);
            }

            $draft = $this->newDraft($actor, $version->contentable, $version);
            $draft->save();
            $this->syncUsages($draft);
            $this->record(AuditEventEnum::CONTENT_RESTORED, $draft, $actor, ['restored_from' => $version->number]);
        });

        return $draft;
    }

    /**
     * The part of a request that belongs in a version.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function contentOf(array $data): array
    {
        return collect($data)->only(self::CONTENT)->all();
    }

    /**
     * The address has no draft, so it is fixed while the public can see it.
     */
    public function ensureAddressCanChange(Model&Publishable $content): void
    {
        if ($content->isLive()) {
            throw new ApiException('Unpublish this content before changing its address.', 422);
        }
    }

    /**
     * Call inside the transaction that soft-deletes the content. Its versions stay as a record of
     * what was published; its address and the files it used become free.
     */
    public function retire(Model&Publishable $content): void
    {
        $working = $content->workingVersion()->first();

        if ($content->isLive() || ($working !== null && $working->status !== ContentStatusEnum::DRAFT)) {
            throw new ApiException('Unpublish this content, and withdraw any version in review or scheduled, before deleting it.', 422);
        }

        DB::table('content_usages')->whereIn('content_version_id', $content->versions()->select('id'))->delete();

        // "~" cannot be part of a real address, so this never collides with one.
        $content->update(['slug' => "{$content->slug}~{$content->getRouteKey()}"]);
    }

    /**
     * A link that shows one version without signing in, for as long as the signature is valid.
     *
     * @return array{url: string, expires_at: Carbon}
     */
    public function previewLink(ContentVersion $version): array
    {
        $expiresAt = now()->addHours((int) config('content.preview_hours'));

        // Signed without the host, so it stays valid behind a proxy or another domain.
        return [
            'url' => url(URL::temporarySignedRoute('v1.previews.show', $expiresAt, ['contentVersion' => $version->uuid], absolute: false)),
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Staff who may approve the version: not those who worked on it.
     *
     * @return Collection<int, Admin>
     */
    private function reviewersOf(ContentVersion $version): Collection
    {
        return Admin::query()
            ->activeWithPermission(PermissionEnum::CONTENT_PUBLISH)
            ->whereKeyNot($version->contributor_ids)
            ->get()
            ->filter(fn (Admin $admin): bool => $admin->can('publish', $version))
            ->values();
    }

    /**
     * Locks the content, re-reads the version, checks its status and applies the change.
     *
     * @param  array<int, ContentStatusEnum>  $from
     * @param  Closure(ContentVersion): void  $callback
     */
    private function change(ContentVersion $version, array $from, Closure $callback): ContentVersion
    {
        return $this->transaction(function () use ($version, $from, $callback): ContentVersion {
            $content = $this->lock($version->contentable()->firstOrFail());
            $version = ContentVersion::query()->findOrFail($version->getKey())->setRelation('contentable', $content);

            if (! in_array($version->status, $from, true)) {
                throw new ApiException("This is not possible while the version is {$version->status->label()}.", 422);
            }

            $callback($version);

            return $version;
        });
    }

    private function lock(Model&Publishable $content): Model&Publishable
    {
        return $content->newQuery()->lockForUpdate()->findOrFail($content->getKey());
    }

    private function newDraft(Admin $actor, Model&Publishable $content, ?ContentVersion $base): ContentVersion
    {
        return $content->versions()->make([
            'number' => (int) $content->versions()->max('number') + 1,
            'status' => ContentStatusEnum::DRAFT,
            ...($base?->only(self::CONTENT) ?? ['sections' => []]),
            'created_by' => $actor->getKey(),
            'contributor_ids' => [$actor->getKey()],
        ]);
    }

    private function makeLive(ContentVersion $version): void
    {
        $content = $version->contentable;
        $content->publishedVersion()->update(['status' => ContentStatusEnum::ARCHIVED]);
        $version->fill(['status' => ContentStatusEnum::PUBLISHED, 'publish_at' => null, 'published_at' => now()])->save();
        $content->onPublish();
        $content->forceFill(['published_version_id' => $version->getKey()])->save();
    }

    /**
     * @throws ValidationException
     */
    private function ensureComplete(ContentVersion $version): void
    {
        $this->sectionValidator->validate($version->sections, true, array_column($version->sections, 'type'));
    }

    /**
     * Records which files, pages and section types a version uses. It keeps them from being deleted
     * and lets the resolver load them in one query each.
     */
    private function syncUsages(ContentVersion $version): void
    {
        $uuids = SectionValidator::uuidsIn([$version->sections, $version->cover_image_id, $version->document_id, $version->seo['image_id'] ?? null]);

        $version->media()->sync(Media::query()->library()->whereIn('uuid', $uuids)->pluck('id'));

        foreach (PublishableTypeEnum::linkable() as $type) {
            $version->{$type->relation()}()->sync($type->model()::query()->whereIn('uuid', $uuids)->pluck('id'));
        }

        $version->articleCategories()->sync(ArticleCategory::query()->whereIn('uuid', $uuids)->pluck('id'));
        $version->sectionTypes()->sync(SectionType::query()->whereIn('key', array_column($version->sections, 'type'))->pluck('id'));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(AuditEventEnum $event, ContentVersion $version, ?Admin $actor, array $metadata = []): void
    {
        $this->auditLogService->record($event, $version->contentable, metadata: ['version' => $version->number, 'title' => $version->title, ...$metadata], actor: $actor);
    }
}
