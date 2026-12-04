<?php

use App\Models\CommunityStatusPage;
use App\Models\Machine;
use App\Models\StatusPage;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceDomain;
use App\Support\Domains\DomainResolver;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'serveros.edition' => 'self-hosted',
        'serveros.dashboard_domain' => 'cloud.serveros.test',
        'services.cloudflare.token' => '',
        'services.cloudflare.zone_id' => '',
    ]);
});

function communitySource(Workspace $workspace, string $name, bool $public = true): StatusPage
{
    $machine = Machine::factory()->for($workspace)->create(['name' => $name]);
    $page = new StatusPage(['slug' => str()->slug($name), 'enabled' => true, 'public' => $public, 'title' => $name, 'include_new' => false, 'show_uptime' => false]);
    $page->machine_id = $machine->id;
    $page->save();

    return $page;
}

/** @param  list<int>  $selected */
function communitySettings(array $selected): array
{
    return ['slug' => 'acme', 'title' => 'Acme status', 'description' => 'Game and web services', 'enabled' => true, 'selected' => $selected];
}

test('self-hosted workspace publishes an integrated view of selected public machine pages only', function () {
    $workspace = Workspace::factory()->create();
    $settings = $workspace->url().'/settings/status-page';
    $web = communitySource($workspace, 'Public Web');
    $games = communitySource($workspace, 'Public Games');
    $games->machine->forceFill(['last_seen_at' => now(), 'inventory' => ['services' => [
        ['key' => 'docker:web', 'name' => 'public-web', 'status' => 'running'],
        ['key' => 'docker:internal', 'name' => 'secret-database', 'status' => 'running'],
    ]]])->save();
    $games->update(['services' => [
        'docker:web' => ['shown' => true, 'label' => 'Game API'],
        'docker:internal' => ['shown' => false],
    ]]);
    communitySource($workspace, 'Not Selected');
    $internal = communitySource($workspace, 'Private Database', false);
    $other = communitySource(Workspace::factory()->create(), 'Different Workspace');
    $pageUrl = config('app.url').'/public/status/acme';

    $this->actingAs($workspace->owner)->get($settings)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('workspace/settings/CommunityStatusPage')->has('sources', 3));
    $this->put($settings.'/community', communitySettings([$web->id, $internal->id]))->assertSessionHasErrors('selected');
    $this->put($settings.'/community', communitySettings([$web->id, $other->id]))->assertSessionHasErrors('selected');
    $this->put($settings.'/community', communitySettings([$web->id, $games->id]))->assertRedirect();

    $this->get($settings)->assertInertia(fn (Assert $page) => $page->where('page.url', $pageUrl));
    expect($workspace->hasFleetStatusPage())->toBeFalse()
        ->and($workspace->hasCustomDomains())->toBeFalse()
        ->and($workspace->fleetStatusPage)->toBeNull();

    auth()->logout();
    $this->get('https://elsewhere.example.test/public/status/acme')->assertNotFound();
    $this->get($pageUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('status/Show')
        ->where('status.title', 'Acme status')
        ->where('status.sections.0.name', 'Public Web')
        ->where('status.sections.1.name', 'Public Games')
        ->where('status.sections.1.components.0.label', 'Game API')
        ->has('status.sections.1.components', 1)
        ->has('status.sections', 2));

    $web->update(['public' => false]);
    $this->get($pageUrl.'/status.json')->assertOk()
        ->assertJsonPath('components.0.name', 'Game API')
        ->assertJsonPath('components.0.group', 'Public Games')
        ->assertJsonCount(1, 'components');
    $games->update(['enabled' => false]);
    $this->get($pageUrl.'/status.json')->assertOk()
        ->assertJsonCount(0, 'components')
        ->assertJsonPath('status.status', 'unknown');

    CommunityStatusPage::query()->sole()->update(['enabled' => false]);
    $this->get($pageUrl)->assertNotFound();
});

test('DNS ownership activates only the combined page routes and the certificate', function () {
    $workspace = Workspace::factory()->create();
    $source = communitySource($workspace, 'Public Web');
    $endpoint = $workspace->url().'/settings/status-page/community';
    $hostname = 'status.acme.test';
    $address = 'https://'.$hostname;
    $checkTls = fn () => $this->call('GET', '/api/internal/tls-check', ['domain' => $hostname], [], [], ['REMOTE_ADDR' => '127.0.0.1']);

    $this->actingAs($workspace->owner)->put($endpoint, communitySettings([$source->id]))->assertRedirect();
    $this->put($endpoint.'/host', ['hostname' => 'status.'.config('app.domain')])->assertSessionHasErrors('hostname');
    $this->put($endpoint.'/host', ['hostname' => strtoupper($hostname)])->assertRedirect();
    $domain = WorkspaceDomain::query()->sole();
    expect($domain->state)->toBe('pending')
        ->and($domain->ownership_token)->not->toBeEmpty();
    $checkTls()->assertNotFound();
    $this->get($address)->assertNotFound();

    $dns = new class extends DomainResolver
    {
        public ?string $record = null;

        public ?string $target = null;

        public function txt(string $domain): array
        {
            return $domain === '_serveros-status.status.acme.test' && $this->record !== null ? [$this->record] : [];
        }

        public function cname(string $domain): ?string
        {
            return $domain === 'status.acme.test' ? $this->target : null;
        }
    };
    app()->instance(DomainResolver::class, $dns);
    $dns->target = config('app.domain');
    $this->post($endpoint.'/host/check')->assertRedirect();
    expect($domain->refresh()->state)->toBe('pending');

    $dns->record = $domain->ownership_token;
    $dns->target = 'another.example.com';
    $this->post($endpoint.'/host/check')->assertRedirect();
    expect($domain->refresh()->state)->toBe('pending');

    $dns->target = config('app.domain');
    $this->post($endpoint.'/host/check')->assertRedirect();
    expect($domain->refresh()->state)->toBe('active');
    $checkTls()->assertOk();
    auth()->logout();
    $this->get($address)->assertOk()->assertInertia(fn (Assert $page) => $page->component('status/Show')
        ->url('/')->where('jsonUrl', $address.'/status.json'));
    $this->get($address.'/status.json')->assertOk()->assertJsonPath('title', 'Acme status');
    $this->get($address.'/login')->assertNotFound();
    $this->get($address.'/status/public-web')->assertNotFound();
    $this->get($address.'/public/status/other')->assertNotFound();
    $this->actingAs($workspace->owner)->deleteJson($workspace->url().'/settings/domains/'.$domain->id)->assertNotFound();

    $dns->record = null;
    $this->travel(11)->minutes();
    $this->artisan('domains:check')->assertSuccessful();
    expect($domain->refresh()->state)->toBe('pending');
    $checkTls()->assertNotFound();
    $this->get($address)->assertNotFound();

    $this->delete($endpoint.'/host')->assertRedirect();
    expect(WorkspaceDomain::query()->count())->toBe(0);
});

test('workspace members cannot publish or connect a status hostname', function () {
    $workspace = Workspace::factory()->create();
    $source = communitySource($workspace, 'Public Machine');
    $member = User::factory()->create();
    $workspace->members()->attach($member, ['role' => 'member']);
    $endpoint = $workspace->url().'/settings/status-page/community';

    $this->actingAs($member)->put($endpoint, communitySettings([$source->id]))->assertForbidden();
    $this->put($endpoint.'/host', ['hostname' => 'status.acme.test'])->assertForbidden();
    expect(CommunityStatusPage::query()->count())->toBe(0);
});
