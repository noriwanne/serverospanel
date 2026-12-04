<?php

namespace App\Support\Domains;

use App\Models\CommunityStatusPage;
use App\Models\WorkspaceDomain;
use App\Support\Edition;
use App\Support\Workspaces\Dashboard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

final class CommunityStatusHosts
{
    public static function supported(): bool
    {
        return CustomDomains::direct() && config('serveros.tunnel') !== 'cloudflare' && self::target() !== '';
    }

    public static function target(): string
    {
        return strtolower((string) config('app.domain'));
    }

    public static function isPanelHost(string $host): bool
    {
        $target = self::target();

        return $host === $target || $host === Dashboard::host()
            || ($target !== '' && str_ends_with($host, '.'.$target))
            || $host === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    public static function forHost(string $hostname): ?WorkspaceDomain
    {
        if (! Edition::selfHosted() || self::isPanelHost($hostname) || filter_var($hostname, FILTER_VALIDATE_IP)) {
            return null;
        }

        try {
            return WorkspaceDomain::query()->with('communityStatusPage.workspace')
                ->where('purpose', WorkspaceDomain::COMMUNITY_STATUS)
                ->where('hostname', $hostname)
                ->first();
        } catch (QueryException $e) {
            // An install can receive requests before its domain tables exist.
            if (in_array($e->errorInfo[0] ?? null, ['42P01', '42S02'], true)
                || str_contains($e->getMessage(), 'no such table: workspace_domains')) {
                return null;
            }

            throw $e;
        }
    }

    public static function livePage(WorkspaceDomain $domain): ?CommunityStatusPage
    {
        $page = $domain->communityStatusPage;

        return self::supported() && $domain->active() && filled($domain->ownership_token) && $page !== null
            && $page->workspace_id === $domain->workspace_id && $page->live()
            ? $page
            : null;
    }

    /** @return list<array{type: string, name: string, value: string}> */
    public static function records(WorkspaceDomain $domain): array
    {
        return [
            ['type' => 'CNAME', 'name' => (string) $domain->hostname, 'value' => self::target()],
            ['type' => 'TXT', 'name' => self::challengeName((string) $domain->hostname), 'value' => (string) $domain->ownership_token],
        ];
    }

    public static function connect(CommunityStatusPage $page, string $hostname): WorkspaceDomain
    {
        $workspace = $page->workspace;

        return $workspace->domains()->updateOrCreate(['purpose' => WorkspaceDomain::COMMUNITY_STATUS], [
            'hostname' => $hostname,
            'community_status_page_id' => $page->id,
            'ownership_token' => Str::random(48),
            'state' => 'pending',
            'verified_at' => null,
            'checked_at' => null,
        ]);
    }

    public static function refresh(WorkspaceDomain $domain, DomainResolver $resolver): bool
    {
        if (! self::supported() || ! filled($domain->hostname) || ! filled($domain->ownership_token)) {
            return false;
        }

        $hostname = (string) $domain->hostname;
        $owned = in_array($domain->ownership_token, $resolver->txt(self::challengeName($hostname)), true);
        $active = $owned && $resolver->cname($hostname) === self::target();
        $newlyActive = $active && ! $domain->active();
        // A DNS answer for the old hostname must not verify a replacement.
        $updated = WorkspaceDomain::query()->whereKey($domain->id)
            ->where('hostname', $hostname)->where('ownership_token', $domain->ownership_token)->update([
                'state' => $active ? 'active' : 'pending',
                'verified_at' => $active ? ($domain->verified_at ?? now()) : null,
                'checked_at' => now(),
            ]);
        if ($updated === 0) {
            return false;
        }
        $domain->state = $active ? 'active' : 'pending';

        return $newlyActive;
    }

    private static function challengeName(string $hostname): string
    {
        return '_serveros-status.'.$hostname;
    }
}
