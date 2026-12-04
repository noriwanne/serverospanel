<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CommunityStatusPage;
use App\Models\StatusPage;
use App\Models\Workspace;
use App\Support\Audit\Audited;
use App\Support\Domains\CommunityStatusHosts;
use App\Support\Edition;
use App\Support\StatusPages\CommunityStatusReport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class CommunityStatusPageController extends Controller
{
    public static function manages(Workspace $workspace): bool
    {
        return Gate::allows('manageSettings', $workspace) && Gate::allows('manageMachines', $workspace);
    }

    public function settings(Workspace $workspace): Response
    {
        $page = CommunityStatusPage::query()->where('workspace_id', $workspace->id)->first();
        $manage = self::manages($workspace);
        $domain = $manage && CommunityStatusHosts::supported() ? $page?->hostname : null;

        return Inertia::render('workspace/settings/CommunityStatusPage', [
            'workspace' => $workspace->toPageProps(),
            'canManage' => $manage,
            'page' => [
                'enabled' => $page->enabled ?? false,
                'title' => $page->title ?? $workspace->name,
                'description' => $page?->description,
                'slug' => $page->slug ?? Str::limit(Str::slug($workspace->slug), 60, ''),
                'selected' => $page->status_page_ids ?? [],
                'url' => $page?->live() ? self::url($page) : null,
            ],
            'sources' => ! $manage ? [] : CommunityStatusPage::eligible($workspace)->map(fn (StatusPage $source) => [
                'id' => $source->id,
                'title' => $source->title ?: $source->machine->name,
                'machine' => $source->machine->name,
            ])->all(),
            'domain' => ! $manage || ! CommunityStatusHosts::supported() ? null : [
                'hostname' => $domain?->hostname,
                'active' => $domain !== null && $page->live() && $domain->active(),
                'records' => $domain === null ? [] : CommunityStatusHosts::records($domain),
            ],
        ]);
    }

    #[Audited]
    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        abort_unless(Edition::selfHosted() && ! $workspace->hasFleetStatusPage(), 404);
        abort_unless(self::manages($workspace), 403);
        $page = CommunityStatusPage::query()->where('workspace_id', $workspace->id)->first();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:280'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('community_status_pages')->ignore($page?->id)],
            'enabled' => ['required', 'boolean'],
            'selected' => ['present', 'array', 'max:40', 'required_if:enabled,true'],
            'selected.*' => ['integer', 'distinct'],
        ]);

        $ids = array_values(array_map('intval', $data['selected']));
        if ($data['enabled'] && $ids === []) {
            throw ValidationException::withMessages(['selected' => __('Pick at least one public machine status page.')]);
        }
        if ($ids !== [] && CommunityStatusPage::eligible($workspace, $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['selected' => __('Pick only public status pages from this workspace.')]);
        }

        try {
            $page ??= new CommunityStatusPage;
            $page->workspace_id = $workspace->id;
            $page->fill([
                'slug' => $data['slug'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'enabled' => $data['enabled'],
                'status_page_ids' => $ids,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => __('That address is taken.')]);
        }
        Activity::record($workspace, 'status_page.fleet', $page->title, meta: ['enabled' => $page->enabled, 'community' => true]);

        return back();
    }

    public function publicPage(Request $request, string $slug): SymfonyResponse
    {
        $page = self::publicRecord($request, $slug);
        $status = CommunityStatusReport::forPage($page);
        $response = Inertia::render('status/Show', [
            'status' => $status,
            'meta' => null,
            'statusBrand' => ['name' => $page->title, 'logoUrl' => $page->workspace->logoUrl()],
            'pageTitle' => $page->title,
            'favicon' => null,
            'private' => false,
            'jsonUrl' => $request->attributes->has('community_status_page_id')
                ? url('/status.json') : self::url($page).'/status.json',
            'subscribeUrl' => null,
            'feedUrl' => null,
            'poweredByUrl' => null,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function publicJson(Request $request, string $slug): JsonResponse
    {
        $page = self::publicRecord($request, $slug);
        $status = CommunityStatusReport::forPage($page);

        return response()->json([
            'title' => $status['title'],
            'status' => $status['overall'],
            'updated_at' => $status['updatedAt'],
            'components' => collect($status['sections'])->flatMap(fn (array $section) => array_map(fn (array $component) => [
                'name' => $component['label'],
                'group' => $section['name'],
                'status' => $component['status'],
                'uptime_percent' => $component['uptime']['percent'] ?? null,
            ], $section['components']))->values(),
        ])->header('Cache-Control', 'no-store');
    }

    private static function url(CommunityStatusPage $page): string
    {
        return rtrim((string) config('app.url'), '/').route('community-status.show', $page->slug, false);
    }

    private static function publicRecord(Request $request, string $slug): CommunityStatusPage
    {
        abort_unless(Edition::selfHosted(), 404);
        $custom = $request->attributes->get('community_status_page_id');
        $canonical = parse_url((string) config('app.url'), PHP_URL_HOST);
        abort_if($custom === null && $request->getHost() !== $canonical, 404);

        $page = CommunityStatusPage::query()->with('workspace')->where('slug', $slug)->firstOrFail();
        abort_unless($page->live() && ($custom === null || $custom === $page->id), 404);

        return $page;
    }
}
