<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CommunityStatusPage;
use App\Models\Workspace;
use App\Models\WorkspaceDomain;
use App\Support\Audit\AuditContext;
use App\Support\Audit\Audited;
use App\Support\Domains\CommunityStatusHosts;
use App\Support\Domains\CustomDomains;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class CommunityStatusHostController extends Controller
{
    #[Audited]
    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $page = $this->page($workspace);
        if (! $page->live()) {
            throw ValidationException::withMessages(['hostname' => __('Publish your status page first.')]);
        }

        $data = $request->validate(['hostname' => ['required', 'string', 'max:236']]);
        $hostname = rtrim(strtolower(trim($data['hostname'])), '.');
        if ($page->hostname?->hostname === $hostname) {
            AuditContext::nothingChanged();

            return back();
        }
        if (CommunityStatusHosts::isPanelHost($hostname)) {
            throw ValidationException::withMessages(['hostname' => __('Use a subdomain outside this panel’s domain.')]);
        }
        if (($problem = CustomDomains::hostnameProblem($hostname)) !== null) {
            throw ValidationException::withMessages(['hostname' => __($problem)]);
        }

        try {
            CommunityStatusHosts::connect($page, $hostname);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['hostname' => __('That domain is already connected to a workspace.')]);
        }
        Activity::record($workspace, 'domain.add', $hostname, meta: ['purpose' => WorkspaceDomain::COMMUNITY_STATUS]);

        return back();
    }

    #[Audited]
    public function check(Workspace $workspace, CustomDomains $domains): RedirectResponse
    {
        $domain = $this->page($workspace)->hostname()->firstOrFail();
        if (! $domains->refresh($domain)) {
            AuditContext::nothingChanged();
        }

        return back();
    }

    #[Audited]
    public function destroy(Workspace $workspace, CustomDomains $domains): RedirectResponse
    {
        $domains->disconnect($this->page($workspace)->hostname()->firstOrFail());

        return back();
    }

    private function page(Workspace $workspace): CommunityStatusPage
    {
        abort_unless(CommunityStatusHosts::supported() && ! $workspace->hasFleetStatusPage(), 404);
        abort_unless(CommunityStatusPageController::manages($workspace), 403);

        return CommunityStatusPage::query()->where('workspace_id', $workspace->id)->firstOrFail();
    }
}
