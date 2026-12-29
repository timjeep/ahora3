<?php

namespace App\Services;

use App\Models\FieldJob;
use App\Models\Media;
use App\Models\ReportFormat;
use App\Models\TaskTemplate;
use App\Pdfs\JobReportTcpdf;
use App\Support\BrandAsset;
use App\Support\ReportChrome;
use App\Support\ReportChromeValues;
use App\Support\ReportFormatDefinition;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class JobReportPdf
{
    public function __construct(
        private JobReportBuilder $reports,
        private CoverPhotoPreparer $covers,
    ) {}

    public function generate(FieldJob $job): void
    {
        $this->refreshFormats($job);

        if ($job->taskTemplates->isEmpty()) {
            $media = $this->storePdf($job, $job->taskTemplate, $job->report_media_id);
            $job->forceFill(['report_media_id' => $media->id])->save();

            return;
        }

        foreach ($job->taskTemplates as $task) {
            $this->generateTask($job, $task->id, true);
        }
    }

    public function generateTask(FieldJob $job, string $taskTemplateId, bool $force = false): void
    {
        $job->loadMissing(['taskTemplates.reportFormat', 'client.reportFormat', 'site', 'answers', 'formVersion', 'taskTemplate', 'client', 'contractor']);

        $task = $job->taskTemplates->firstWhere('id', $taskTemplateId) ?? $job->taskTemplate;
        if (! $task instanceof TaskTemplate) {
            return;
        }

        if (! $force && $this->downloadMedia($job, $task->id) instanceof Media) {
            return;
        }

        $this->refreshFormats($job);
        $task = $job->taskTemplates->firstWhere('id', $taskTemplateId) ?? $job->taskTemplate;
        if (! $task instanceof TaskTemplate) {
            return;
        }

        $media = $this->storePdf($job, $task, $task->pivot->report_media_id ?? $job->report_media_id);

        if ($job->taskTemplates->contains('id', $task->id)) {
            $job->taskTemplates()->updateExistingPivot($task->id, [
                'report_media_id' => $media->id,
            ]);

            return;
        }

        $job->forceFill(['report_media_id' => $media->id])->save();
    }

    public function downloadMedia(FieldJob $job, ?string $taskId = null): ?Media
    {
        $job->loadMissing('taskTemplates');

        if ($taskId) {
            $task = $job->taskTemplates->firstWhere('id', $taskId);
            $mediaId = $task?->pivot?->report_media_id;
        } else {
            $mediaId = $job->taskTemplates->first()?->pivot?->report_media_id ?? $job->report_media_id;
        }

        if (! is_string($mediaId) || $mediaId === '') {
            return null;
        }

        $media = Media::query()->find($mediaId);
        if (! $media instanceof Media) {
            return null;
        }

        if (! Storage::disk($media->disk)->exists($media->path)) {
            return null;
        }

        return $media;
    }

    public function pdfUrl(FieldJob $job, ?string $taskId = null): ?string
    {
        if (! $this->downloadMedia($job, $taskId) instanceof Media) {
            return null;
        }

        return $taskId
            ? route('job.report-pdf', ['job' => $job, 'task' => $taskId])
            : route('job.report-pdf', $job);
    }

    public function jobHasPdf(FieldJob $job): bool
    {
        $job->loadMissing('taskTemplates');

        if ($job->taskTemplates->isEmpty()) {
            return $this->downloadMedia($job) instanceof Media;
        }

        return $job->taskTemplates->contains(
            fn (TaskTemplate $task): bool => $this->downloadMedia($job, $task->id) instanceof Media,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function document(FieldJob $job, ?TaskTemplate $task = null): array
    {
        $job->loadMissing(['taskTemplates.reportFormat', 'client.reportFormat', 'site', 'answers', 'formVersion', 'taskTemplate', 'client', 'contractor']);
        $task ??= $job->taskTemplates->first() ?? $job->taskTemplate;
        $format = $this->formatFor($job, $task);
        $sections = $this->reports->present(
            $job,
            $task,
            $task?->pivot?->placement ?? $task?->placement,
            $job->client?->units,
            $task?->pivot?->report_link_token ?? $job->report_link_token,
        );
        $title = $format['cover_title'] ?: ($task?->name ?? $job->name);
        $chrome = ReportChromeValues::forJob($job, $title, task: $task, coverTitle: (string) ($format['cover_title'] ?? ''));
        $chrome['contractor_logo'] = $this->logoDataUri($chrome['contractor_logo']);
        $chrome['client_logo'] = $this->logoDataUri($chrome['client_logo']);
        $chrome['page'] = '{pnb}';
        $chrome['pages'] = '{nb}';
        $coverPhoto = $this->reports->coverPhotoForFormat($format, $sections);

        return [
            'job' => $job,
            'task' => $task,
            'format' => $format,
            'sections' => $this->withEmbeddedPhotos($sections),
            'cover_photo' => $this->coverDataUri($coverPhoto['id'] ?? null),
            'chrome' => $chrome,
            'header_html' => ReportChrome::html((string) ($format['header'] ?? ''), $chrome),
            'first_header_html' => ReportChrome::html(
                ($format['distinct_first_header'] ?? false) && ($format['first_page_header'] ?? '') !== ''
                    ? (string) $format['first_page_header']
                    : (string) ($format['header'] ?? ''),
                $chrome,
            ),
            'footer_html' => ReportChrome::html((string) ($format['footer'] ?? ''), $chrome),
            'front_page_html' => ReportChrome::html((string) ($format['front_page'] ?? ''), $chrome),
            'contents' => $this->contents($sections, $format),
        ];
    }

    private function storePdf(FieldJob $job, ?TaskTemplate $task, mixed $previousMediaId): Media
    {
        $document = $this->document($job, $task);
        $mediaBytes = fn (string $mediaId): string => $this->mediaBytes($mediaId);
        $draft = new JobReportTcpdf('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $draft->build($document, $mediaBytes);
        $document['contents'] = $this->contentsWithPages($document, $draft->sectionPages);
        $document['chrome']['pages'] = (string) $draft->getNumPages();
        $pdf = new JobReportTcpdf('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $binary = $pdf->build($document, $mediaBytes);

        $disk = (string) config('media.report_disk');
        $mediaId = (string) Str::uuid();
        $path = $job->contractor_id.'/reports/'.$job->id.'/'.$mediaId.'.pdf';
        Storage::disk($disk)->put($path, $binary);
        $this->ensureReadable($disk, $path);

        $media = new Media([
            'contractor_id' => $job->contractor_id,
            'disk' => $disk,
            'path' => $path,
            'mime' => 'application/pdf',
            'original_name' => Str::slug($job->name.'-'.($task?->name ?? 'report')).'.pdf',
            'purpose' => Media::PURPOSE_REPORT,
        ]);
        $media->id = $mediaId;
        $media->save();

        $this->forgetMedia($previousMediaId);

        return $media;
    }

    public function refreshFormats(FieldJob $job): void
    {
        $job->unsetRelation('taskTemplates');
        $job->unsetRelation('client');
        $job->unsetRelation('taskTemplate');
        $job->load(['taskTemplates.reportFormat', 'client.reportFormat', 'taskTemplate.reportFormat']);

        foreach ($job->taskTemplates as $task) {
            $format = $this->currentFormat($job, $task);
            $job->taskTemplates()->updateExistingPivot($task->id, [
                'report_format_id' => $format?->id,
                'report_format_definition' => $format?->chrome(),
            ]);
        }

        $job->unsetRelation('taskTemplates');
        $job->load(['taskTemplates.reportFormat', 'client.reportFormat', 'site', 'answers', 'formVersion', 'taskTemplate', 'client', 'contractor']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatFor(FieldJob $job, ?TaskTemplate $task): array
    {
        $pinned = $task?->pivot?->report_format_definition;
        if (is_array($pinned) && $pinned !== []) {
            return ReportFormatDefinition::normalize($pinned);
        }

        return $this->currentFormat($job, $task)?->chrome() ?? ReportFormatDefinition::blank();
    }

    private function currentFormat(FieldJob $job, ?TaskTemplate $task): ?ReportFormat
    {
        if ($task?->report_format_id) {
            return $task->reportFormat;
        }

        return $job->client?->reportFormat;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    private function withEmbeddedPhotos(array $sections): array
    {
        foreach ($sections as &$section) {
            foreach ($section['instances'] as &$instance) {
                $instance['blocks'] = $this->embedBlockPhotos($instance['blocks'] ?? []);
                $layout = $instance['layout'] ?? [];
                foreach ($layout as &$row) {
                    $row['blocks'] = $this->embedBlockPhotos($row['blocks'] ?? []);
                }
                unset($row);
                $instance['layout'] = $layout;
            }
        }

        return $sections;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private function embedBlockPhotos(array $blocks): array
    {
        foreach ($blocks as &$block) {
            $block['media'] = array_map(function (array $file): array {
                $file['data_uri'] = $this->mediaDataUri($file['id'] ?? null);

                return $file;
            }, $block['media'] ?? []);
        }
        unset($block);

        return $blocks;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  array<string, mixed>  $format
     * @return list<array{label: string, level: int, page: int}>
     */
    private function contents(array $sections, array $format): array
    {
        if (! ($format['toc']['enabled'] ?? false)) {
            return [];
        }

        $depth = $format['toc']['depth'] ?? 'section';
        $entries = [];
        $page = 2 + (($format['front_page_enabled'] ?? false) ? 1 : 0);

        foreach ($sections as $section) {
            $outline = $section['outline'] ?? [];
            if (is_array($outline) && $outline !== []) {
                $instances = $section['instances'] ?? [];
                if ($depth === 'instance' && $instances !== []) {
                    foreach ($instances as $instance) {
                        $entries[] = ['label' => (string) ($instance['label'] ?? ''), 'level' => 0, 'page' => $page];
                        $entries = [...$entries, ...$this->outlineEntries($outline, 1, $page)];
                    }
                } else {
                    $entries = [...$entries, ...$this->outlineEntries($outline, 0, $page)];
                }
                $page++;

                continue;
            }

            $entries[] = [
                'label' => (string) ($section['kind'] ?? ''),
                'level' => 0,
                'page' => $page,
            ];
            if ($depth === 'instance') {
                foreach ($section['instances'] ?? [] as $instance) {
                    $entries[] = [
                        'label' => (string) ($instance['label'] ?? ''),
                        'level' => 1,
                        'page' => $page,
                    ];
                }
            }
            $page++;
        }

        return $entries;
    }

    /**
     * @param  list<array<string, mixed>>  $outline
     * @return list<array{label: string, level: int, page: int}>
     */
    private function outlineEntries(array $outline, int $level, int $page): array
    {
        $entries = [];
        foreach ($outline as $node) {
            if ($node['toc'] ?? false) {
                $entries[] = [
                    'label' => (string) (($node['title'] ?? '') !== '' ? $node['title'] : ($level ? 'Subsection' : 'Section')),
                    'level' => $level,
                    'page' => $page,
                ];
            }
            $entries = [...$entries, ...$this->outlineEntries($node['sections'] ?? [], $level + 1, $page)];
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, int>  $sectionPages
     * @return list<array{label: string, level: int, page: int}>
     */
    private function contentsWithPages(array $document, array $sectionPages): array
    {
        $contents = is_array($document['contents'] ?? null) ? $document['contents'] : [];
        foreach ($contents as &$entry) {
            $label = (string) ($entry['label'] ?? '');
            if (isset($sectionPages[$label])) {
                $entry['page'] = $sectionPages[$label];
            }
        }
        unset($entry);

        return $contents;
    }

    private function mediaBytes(string $mediaId): string
    {
        if ($mediaId === '') {
            return '';
        }

        $media = Media::query()->with('versions')->find($mediaId);
        if (! $media instanceof Media) {
            return '';
        }

        $path = $media->sizePath(Media::SIZE_REPORT);
        $disk = Storage::disk($media->disk);
        if (! is_string($path) || ! $disk->exists($path)) {
            $path = $media->originalPathForCurrent();
        }
        if (! $disk->exists($path)) {
            return '';
        }

        $contents = $disk->get($path);

        return is_string($contents) ? $contents : '';
    }

    private function mediaDataUri(mixed $mediaId): string
    {
        if (! is_string($mediaId) || $mediaId === '') {
            return '';
        }

        $contents = $this->mediaBytes($mediaId);
        if ($contents === '') {
            return '';
        }

        $media = Media::query()->find($mediaId);
        $path = $media instanceof Media ? (string) ($media->sizePath(Media::SIZE_REPORT) ?: $media->originalPathForCurrent()) : '';

        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    private function coverDataUri(mixed $mediaId): string
    {
        if (! is_string($mediaId) || $mediaId === '') {
            return '';
        }

        $media = Media::query()->with('versions')->find($mediaId);
        if (! $media instanceof Media) {
            return '';
        }

        $contents = $this->covers->bytes($media);
        if ($contents === '') {
            return '';
        }

        $mime = str_starts_with($contents, "\x89PNG") ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    private function logoDataUri(string $url): string
    {
        return app(BrandAsset::class)->dataUri($url);
    }

    private function ensureReadable(string $diskName, string $path): void
    {
        if (config("filesystems.disks.{$diskName}.driver") !== 'local') {
            return;
        }

        $disk = Storage::disk($diskName);

        $fullPath = $disk->path($path);
        if (! is_string($fullPath) || $fullPath === '' || ! file_exists($fullPath)) {
            return;
        }

        chmod($fullPath, 0644);

        $root = rtrim($disk->path(''), DIRECTORY_SEPARATOR);
        $directory = dirname($fullPath);
        while (str_starts_with($directory, $root) && $directory !== $root) {
            chmod($directory, 0755);
            $directory = dirname($directory);
        }
    }

    private function forgetMedia(mixed $mediaId): void
    {
        if (! is_string($mediaId) || $mediaId === '') {
            return;
        }

        $media = Media::query()->find($mediaId);
        if (! $media instanceof Media) {
            return;
        }

        Storage::disk($media->disk)->delete($media->path);
        $media->delete();
    }
}
