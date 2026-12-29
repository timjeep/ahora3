<?php

namespace App\Support;

use App\Models\FieldJob;
use App\Models\TaskTemplate;

class ReportChromeValues
{
    /**
     * @return array<string, string>
     */
    public static function forJob(FieldJob $job, ?string $title = null, ?string $page = null, ?string $pages = null, ?TaskTemplate $task = null, ?string $coverTitle = null): array
    {
        $job->loadMissing(['site', 'client', 'contractor', 'taskTemplate']);
        $site = $job->site;
        $latitude = $site?->location?->latitude;
        $longitude = $site?->location?->longitude;
        $siteName = (string) ($site?->name ?? '');
        $taskName = (string) ($task?->name ?? $job->taskTemplate?->name ?? $job->name);

        $client = $job->client;

        return [
            'generated_date' => ClientDateFormat::format(now(), $client, false),
            'generated_date_time' => ClientDateFormat::format($job->report_generated_at ?? now(), $client),
            'page' => $page ?? '',
            'pages' => $pages ?? '',
            'task' => $taskName,
            'site_name' => $siteName,
            'site_id' => (string) ($site?->identifier ?? ''),
            'site_coordinates' => self::coordinates($latitude, $longitude),
            'client' => (string) ($job->client?->name ?? ''),
            'cover_title' => (string) ($coverTitle ?? ''),
            'title' => (string) ($title ?: $job->name),
            'po_number' => (string) ($job->po_number ?? ''),
            'scope' => (string) ($job->scope ?? ''),
            'started' => ClientDateFormat::format($job->started_at, $client, false),
            'completed' => ClientDateFormat::format($job->completed_at, $client, false),
            'contractor_logo' => (string) ($job->contractor?->logoUrl() ?? ''),
            'client_logo' => (string) ($job->client?->logoUrl() ?? ''),
        ];
    }

    private static function coordinates(mixed $latitude, mixed $longitude): string
    {
        if ($latitude === null || $longitude === null || $latitude === '' || $longitude === '') {
            return '';
        }

        return number_format((float) $latitude, 6, '.', '').', '.number_format((float) $longitude, 6, '.', '');
    }
}
