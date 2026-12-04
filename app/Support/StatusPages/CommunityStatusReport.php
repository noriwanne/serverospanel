<?php

namespace App\Support\StatusPages;

use App\Models\CommunityStatusPage;

/** @phpstan-import-type Report from StatusReport */
final class CommunityStatusReport
{
    /** @return Report */
    public static function forPage(CommunityStatusPage $page): array
    {
        $sections = $incidents = $notices = $upcoming = $results = $uptimes = [];
        $updated = $checked = null;
        $days = [];

        foreach (CommunityStatusPage::eligible($page->workspace, $page->status_page_ids) as $source) {
            $report = (new StatusReport($source))->toArray();
            $name = $report['title'];
            $components = [];
            foreach ($report['sections'] as $section) {
                foreach ($section['components'] as $component) {
                    $components[] = [...$component, 'key' => "{$source->id}:{$component['key']}", 'group' => $section['name']];
                    if (($component['uptime']['percent'] ?? null) !== null) {
                        $uptimes[] = $component['uptime']['percent'];
                    }
                }
            }
            if ($components === []) {
                $components[] = ['key' => "{$source->id}:server", 'label' => $name, 'status' => $report['server'], 'group' => null, 'uptime' => null];
            }
            $sections[] = ['name' => $name, 'components' => $components];
            $results[] = [
                ...$report['overall'],
                'components' => array_column($components, 'status'),
            ];

            array_push($incidents, ...array_map(fn (array $incident) => [...$incident, 'label' => "$name: {$incident['label']}"], $report['incidents'] ?? []));
            array_push($notices, ...array_map(fn (array $notice) => [...$notice, 'machine' => $name], $report['notices']));
            array_push($upcoming, ...array_map(fn (array $item) => [...$item, 'machine' => $name], $report['upcoming']));
            $days = $days ?: $report['days'];
            $updated = max($updated, $report['updatedAt']);
            $checked = max($checked, $report['checkedAt']);
        }

        usort($incidents, fn (array $a, array $b) => strcmp($b['startedAt'], $a['startedAt']));
        usort($notices, fn (array $a, array $b) => strcmp($b['startedAt'], $a['startedAt']));
        usort($upcoming, fn (array $a, array $b) => strcmp($a['startsAt'], $b['startsAt']));
        $overall = $results === []
            ? ['status' => StatusReport::UNKNOWN, 'label' => __('No machines reporting')]
            : StatusReport::withNotices(FleetStatusReport::overall($results), $notices);

        return [
            'title' => $page->title,
            'description' => $page->description,
            'notice' => null,
            'overall' => $overall,
            'server' => $overall['status'],
            'sections' => $sections,
            'uptimePercent' => $uptimes === [] ? null : round(array_sum($uptimes) / count($uptimes), 2),
            'days' => $days,
            'updatedAt' => $updated,
            'checkedAt' => $checked,
            'incidents' => $incidents === [] ? null : array_slice($incidents, 0, 20),
            'upcoming' => array_slice($upcoming, 0, 20),
            'notices' => array_slice($notices, 0, 20),
        ];
    }
}
