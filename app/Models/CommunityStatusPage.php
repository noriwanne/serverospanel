<?php

namespace App\Models;

use App\Support\Edition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $slug
 * @property string $title
 * @property string|null $description
 * @property bool $enabled
 * @property list<int> $status_page_ids
 * @property-read Workspace $workspace
 * @property-read WorkspaceDomain|null $hostname
 */
class CommunityStatusPage extends Model
{
    protected $fillable = ['slug', 'title', 'description', 'enabled', 'status_page_ids'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'status_page_ids' => 'array'];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasOne<WorkspaceDomain, $this> */
    public function hostname(): HasOne
    {
        return $this->hasOne(WorkspaceDomain::class)->where('purpose', WorkspaceDomain::COMMUNITY_STATUS);
    }

    public function live(): bool
    {
        return Edition::selfHosted() && $this->enabled && ! $this->workspace->hasFleetStatusPage();
    }

    /**
     * @param  list<int>|null  $ids
     * @return Collection<int, StatusPage>
     */
    public static function eligible(Workspace $workspace, ?array $ids = null): Collection
    {
        return StatusPage::query()->where('public', true)->where('enabled', true)
            ->whereHas('machine', fn ($query) => $query->where('workspace_id', $workspace->id))
            ->with(['machine' => fn ($query) => $query->with(['workspace', 'serviceGroups'])])
            ->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->orderBy('id')->get()->filter(fn (StatusPage $page) => $page->machine->workspace_id === $workspace->id && $page->live())->values();
    }
}
