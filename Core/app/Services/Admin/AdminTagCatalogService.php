<?php

namespace App\Services\Admin;

use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Admin\AdminTagResource;
use App\Jobs\TranslateTagJob;
use App\Models\Tag;
use App\Models\User;
use App\Services\Profile\ProfileResponseCache;
use App\Services\Profile\ProfileService;
use App\Services\Tags\TagService;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AdminTagCatalogService
{
    public function __construct(
        private readonly TagService $tags,
    ) {}

    public function listForAdmin(
        ?TagType $type = null,
        ?string $search = null,
        ?bool $isActive = null,
    ): AnonymousResourceCollection {
        $self = TagAssignmentType::Self->value;
        $desired = TagAssignmentType::Desired->value;

        $query = Tag::query()
            ->select('tags.*')
            ->selectRaw(
                '(select count(*) from tag_user where tag_user.tag_id = tags.id and tag_user.assignment_type = ?) as self_count',
                [$self],
            )
            ->selectRaw(
                '(select count(*) from tag_user where tag_user.tag_id = tags.id and tag_user.assignment_type = ?) as desired_count',
                [$desired],
            )
            ->orderBy('tags.type')
            ->orderBy('tags.name');

        if ($type !== null) {
            $query->where('tags.type', $type);
        }

        if ($isActive !== null) {
            $query->where('tags.is_active', $isActive);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.mb_strtolower(trim($search)).'%';
            $query->where(function ($q) use ($term): void {
                $q->whereRaw('lower(tags.name) like ?', [$term])
                    ->orWhere('tags.name_normalized', 'like', $term);
            });
        }

        return AdminTagResource::collection($query->paginate(30));
    }

    /**
     * @param  array{name: string, type: string}  $data
     */
    public function create(array $data): Tag
    {
        $type = TagType::from($data['type']);
        $name = trim($data['name']);
        $normalized = $this->tags->normalizeName($name);

        $exists = Tag::query()
            ->where('name_normalized', $normalized)
            ->where('type', $type)
            ->exists();

        if ($exists) {
            throw new BusinessRuleException(
                'A tag with this name and type already exists.',
                ApiErrorCode::AdminTagDuplicateName,
            );
        }

        $tag = Tag::query()->create([
            'name' => $name !== '' ? $name : $normalized,
            'name_normalized' => $normalized,
            'type' => $type,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        TranslateTagJob::dispatch($tag->id);

        return $tag;
    }

    /**
     * @param  array{name: string, is_active?: bool}  $data
     */
    public function update(Tag $tag, array $data): Tag
    {
        $name = trim($data['name']);
        $normalized = $this->tags->normalizeName($name);

        $duplicate = Tag::query()
            ->where('name_normalized', $normalized)
            ->where('type', $tag->type)
            ->where('id', '!=', $tag->id)
            ->exists();

        if ($duplicate) {
            throw new BusinessRuleException(
                'A tag with this name and type already exists.',
                ApiErrorCode::AdminTagDuplicateName,
            );
        }

        $changed = $tag->name !== $name || $tag->name_normalized !== $normalized;

        $payload = [
            'name' => $name !== '' ? $name : $normalized,
            'name_normalized' => $normalized,
        ];
        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = (bool) $data['is_active'];
        }

        $tag->update($payload);

        if ($changed) {
            TranslateTagJob::dispatch($tag->id);
        }

        return $tag->fresh();
    }

    public function delete(Tag $tag): void
    {
        $inUse = DB::table('tag_user')->where('tag_id', $tag->id)->exists();

        if ($inUse) {
            throw new BusinessRuleException(
                'This tag is in use and cannot be deleted. Merge it into another tag first.',
                ApiErrorCode::AdminTagInUse,
            );
        }

        $tag->delete();
    }

    public function merge(Tag $source, Tag $target): Tag
    {
        if ($source->id === $target->id) {
            throw new BusinessRuleException(
                'Cannot merge a tag into itself.',
                ApiErrorCode::AdminTagMergeSame,
            );
        }

        if ($source->type !== $target->type) {
            throw new BusinessRuleException(
                'Cannot merge tags of different types.',
                ApiErrorCode::AdminTagMergeTypeMismatch,
            );
        }

        /** @var list<int> $touchedUserIds */
        $touchedUserIds = [];

        DB::transaction(function () use ($source, $target, &$touchedUserIds): void {
            $sourceRows = DB::table('tag_user')
                ->where('tag_id', $source->id)
                ->get(['id', 'user_id', 'assignment_type', 'source', 'created_at', 'updated_at']);

            foreach ($sourceRows as $row) {
                $touchedUserIds[] = (int) $row->user_id;

                $exists = DB::table('tag_user')
                    ->where('user_id', $row->user_id)
                    ->where('tag_id', $target->id)
                    ->where('assignment_type', $row->assignment_type)
                    ->exists();

                if ($exists) {
                    DB::table('tag_user')->where('id', $row->id)->delete();

                    continue;
                }

                DB::table('tag_user')
                    ->where('id', $row->id)
                    ->update([
                        'tag_id' => $target->id,
                        'updated_at' => now(),
                    ]);
            }

            $source->delete();
        });

        $touchedUserIds = array_values(array_unique($touchedUserIds));
        foreach ($touchedUserIds as $userId) {
            $this->refreshProfileCachesForUserId($userId);
        }

        return $target->fresh();
    }

    private function refreshProfileCachesForUserId(int $userId): void
    {
        $user = User::query()->find($userId);
        if ($user === null) {
            return;
        }

        app(ProfileResponseCache::class)->forgetPublicForTarget($userId);
        app(ProfileService::class)->warmOwn($user->fresh([
            'province',
            'city',
            'profilePhotos',
            'ownTags',
        ]) ?? $user);
    }
}
