<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\FieldJob;
use App\Models\FormVersion;
use App\Models\Media;
use App\Models\TaskTemplate;
use App\Support\FieldValue;
use App\Support\FormDefinition;

class JobReportBuilder
{
    public function __construct(private FormSectionInstances $sections) {}

    /**
     * @param  array<string, mixed>|null  $placement
     * @return list<array<string, mixed>>
     */
    public function present(FieldJob $job, ?TaskTemplate $task = null, ?array $placement = null, ?string $units = null, ?string $reportToken = null): array
    {
        $job->loadMissing(['formVersion', 'taskTemplate', 'site', 'answers', 'client']);
        $task ??= $job->taskTemplate;
        $units ??= $job->client?->units ?? 'metric';

        $definition = $job->formVersion?->definition ?? ['sections' => []];
        if ($task?->pivot?->form_version_id) {
            $definition = FormVersion::query()->find($task->pivot->form_version_id)?->definition ?? $definition;
        }
        $placement ??= $task?->pivot?->placement ?? $task?->placement;

        $expanded = $this->sections->expand(
            $job->site,
            $definition,
            $task?->section_kinds,
        );

        $answers = [];
        foreach ($job->answers as $answer) {
            $answers[$this->answerKey($answer->block_id, $answer->equipment_type, $answer->equipment_id)] = $answer;
        }

        $presented = [];
        foreach ($expanded as $section) {
            $blocks = FormDefinition::blocksById(['sections' => [$section]]);
            $instances = [];

            $sectionPlacement = $this->sectionPlacement($placement, $section['id'] ?? null);
            $hidden = array_fill_keys($sectionPlacement['hidden'], true);
            $outlineTitle = ucfirst((string) ($section['kind'] ?? 'section'));
            $gates = FormDefinition::gates(['sections' => [$section]]);
            $hiddenPhotos = [];
            foreach ($section['instances'] as $instance) {
                $rows = [];
                $order = $sectionPlacement['order'] !== [] ? $sectionPlacement['order'] : ($section['reportOrder'] ?? []);
                foreach ($section['reportOrder'] ?? [] as $blockId) {
                    if (! in_array($blockId, $order, true)) {
                        $order[] = $blockId;
                    }
                }
                foreach ($order as $blockId) {
                    if (isset($hidden[$blockId])) {
                        continue;
                    }
                    $block = $blocks[$blockId] ?? null;
                    if (! $block || ! $this->branchOpen($gates[$blockId] ?? [], $answers, $instance)) {
                        continue;
                    }

                    $style = FormDefinition::reportStyle($sectionPlacement['styles'][$blockId] ?? $block['reportStyle'] ?? []);
                    $answer = $answers[$this->answerKey($blockId, $instance['equipment_type'], $instance['equipment_id'])] ?? null;
                    $rows[] = [
                        'id' => $blockId,
                        'type' => $block['type'],
                        'label' => $block['label'],
                        'config' => $block['config'] ?? [],
                        'reportStyle' => $style,
                        'value' => $answer?->value,
                        'display' => FieldValue::display($block['type'], $answer?->value, $block['config'] ?? [], $units),
                        'media' => $this->mediaFor($answer, $reportToken),
                    ];
                }

                foreach ($sectionPlacement['hidden'] as $blockId) {
                    $block = $blocks[$blockId] ?? null;
                    if (! $block || ! $this->isPhotoBlock($block) || ! $this->branchOpen($gates[$blockId] ?? [], $answers, $instance)) {
                        continue;
                    }

                    $answer = $answers[$this->answerKey($blockId, $instance['equipment_type'], $instance['equipment_id'])] ?? null;
                    $hiddenPhotos[] = [
                        'id' => $blockId,
                        'type' => $block['type'],
                        'label' => $block['label'],
                        'config' => $block['config'] ?? [],
                        'media' => $this->mediaFor($answer, $reportToken),
                    ];
                }

                $instances[] = [
                    'label' => $instance['label'],
                    'equipment_type' => $instance['equipment_type'],
                    'equipment_id' => $instance['equipment_id'],
                    'blocks' => $rows,
                    'layout' => FormDefinition::reportRows($rows, $sectionPlacement['rows']),
                    'outline' => FormDefinition::reportOutline($rows, $sectionPlacement['groups'], $sectionPlacement['rows'], $outlineTitle),
                ];
            }

            $presented[] = [
                'kind' => $section['kind'],
                'outline' => $this->outlineMeta($sectionPlacement['groups'], $outlineTitle),
                'instances' => $instances,
                'hidden_photos' => $hiddenPhotos,
            ];
        }

        return $presented;
    }

    /**
     * @param  array<string, mixed>|null  $placement
     * @return array{order: list<string>, styles: array<string, array<string, mixed>>, rows: list<array<string, mixed>>, groups: list<array<string, mixed>>, hidden: list<string>}
     */
    private function sectionPlacement(?array $placement, ?string $sectionId): array
    {
        foreach ($placement['sections'] ?? [] as $section) {
            if (($section['id'] ?? null) === $sectionId) {
                return [
                    'order' => array_values($section['order'] ?? []),
                    'styles' => $section['styles'] ?? [],
                    'rows' => array_values($section['rows'] ?? []),
                    'groups' => is_array($section['groups'] ?? null) ? array_values($section['groups']) : [],
                    'hidden' => $this->hiddenIds($section['hidden'] ?? []),
                ];
            }
        }

        return ['order' => [], 'styles' => [], 'rows' => [], 'groups' => [], 'hidden' => []];
    }

    /**
     * @return list<string>
     */
    private function hiddenIds(mixed $hidden): array
    {
        if (! is_array($hidden)) {
            return [];
        }

        return array_values(array_filter($hidden, fn (mixed $id): bool => is_string($id) && $id !== ''));
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return list<array{title: string, toc: bool, sections: list<array<string, mixed>>}>
     */
    private function outlineMeta(array $groups, string $title): array
    {
        return $this->outlineNodes(FormDefinition::reportOutline([], $groups, [], $title));
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array{title: string, toc: bool, sections: list<array<string, mixed>>}>
     */
    private function outlineNodes(array $nodes): array
    {
        return array_map(fn (array $node): array => [
            'title' => $node['title'],
            'toc' => $node['toc'],
            'sections' => $this->outlineNodes($node['sections'] ?? []),
        ], $nodes);
    }

    private function answerKey(string $blockId, ?string $equipmentType, ?string $equipmentId): string
    {
        return $blockId.'|'.($equipmentType ?? '').'|'.($equipmentId ?? '');
    }

    /**
     * @param  list<array{decision: string, option: string}>  $gates
     * @param  array<string, Answer>  $answers
     * @param  array{equipment_type: ?string, equipment_id: ?string, label: string}  $instance
     */
    private function branchOpen(array $gates, array $answers, array $instance): bool
    {
        foreach ($gates as $gate) {
            $answer = $answers[$this->answerKey($gate['decision'], $instance['equipment_type'], $instance['equipment_id'])] ?? null;
            $chosen = $answer?->value['option'] ?? null;
            if ($chosen !== $gate['option']) {
                return false;
            }
        }

        return true;
    }

    public function includesMedia(FieldJob $job, string $mediaId, ?TaskTemplate $task = null, ?array $placement = null): bool
    {
        foreach ($this->present($job, $task, $placement) as $section) {
            foreach ($section['instances'] as $instance) {
                foreach ($instance['blocks'] as $block) {
                    foreach ($block['media'] as $file) {
                        if ($file['id'] === $mediaId) {
                            return true;
                        }
                    }
                }
            }

            foreach ($section['hidden_photos'] ?? [] as $block) {
                foreach ($block['media'] ?? [] as $file) {
                    if (($file['id'] ?? null) === $mediaId) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $format
     * @param  list<array<string, mixed>>  $sections
     * @return array{id: string, url: string, name: ?string, original_url: ?string}|null
     */
    public function coverPhotoForFormat(array $format, array $sections): ?array
    {
        if (! ($format['front_page_enabled'] ?? false)) {
            return null;
        }

        if (filter_var($format['front_page_photo'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->coverPhoto($sections);
        }

        return $this->designatedCoverPhoto($sections);
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array{id: string, url: string, name: ?string, original_url: ?string}|null
     */
    public function coverPhoto(array $sections): ?array
    {
        if ($this->hasDesignatedFrontPagePhoto($sections)) {
            return $this->designatedCoverPhoto($sections);
        }

        foreach ($sections as $section) {
            foreach ($section['instances'] ?? [] as $instance) {
                foreach ($instance['blocks'] ?? [] as $block) {
                    $file = $this->firstPhoto($block);
                    if ($file !== null) {
                        return $file;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $section
     * @return list<array<string, mixed>>
     */
    private function coverPhotoBlocks(array $section): array
    {
        $blocks = [];
        foreach ($section['instances'] ?? [] as $instance) {
            foreach ($instance['blocks'] ?? [] as $block) {
                $blocks[] = $block;
            }
        }

        foreach ($section['hidden_photos'] ?? [] as $block) {
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array{id: string, url: string, name: ?string, original_url: ?string}|null
     */
    public function designatedCoverPhoto(array $sections): ?array
    {
        foreach ($sections as $section) {
            foreach ($this->coverPhotoBlocks($section) as $block) {
                if (! $this->isFrontPagePhotoBlock($block)) {
                    continue;
                }

                $file = $this->firstPhoto($block);
                if ($file !== null) {
                    return $file;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     */
    public function hasDesignatedFrontPagePhoto(array $sections): bool
    {
        foreach ($sections as $section) {
            foreach ($this->coverPhotoBlocks($section) as $block) {
                if ($this->isFrontPagePhotoBlock($block)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function isPhotoBlock(array $block): bool
    {
        return in_array($block['type'] ?? '', ['photos', 'photo', 'photo_set'], true);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function isFrontPagePhotoBlock(array $block): bool
    {
        return in_array($block['type'] ?? '', ['photos', 'photo', 'photo_set'], true)
            && filter_var($block['config']['frontPage'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array{id: string, url: string, name: ?string, original_url: ?string}|null
     */
    private function firstPhoto(array $block): ?array
    {
        foreach ($block['media'] ?? [] as $file) {
            if (is_array($file) && is_string($file['id'] ?? null) && $file['id'] !== '') {
                return $file;
            }
        }

        return null;
    }

    /**
     * @return list<array{id: string, url: string, name: ?string, original_url: ?string}>
     */
    private function mediaFor(?Answer $answer, ?string $reportToken): array
    {
        $ids = $this->mediaIds($answer);
        if ($ids === []) {
            return [];
        }

        $minutes = max(1, (int) config('media.temporary_url_minutes'));
        $media = Media::query()
            ->with('versions')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        return collect($ids)
            ->map(fn (string $id): ?Media => $media->get($id))
            ->filter()
            ->map(fn (Media $item): array => [
                'id' => $item->id,
                'url' => $item->temporaryUrl(now()->addMinutes($minutes), Media::SIZE_REPORT),
                'name' => $item->original_name,
                'original_url' => $reportToken
                    ? route('media.original', ['media' => $item->id, 'r' => $reportToken])
                    : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function mediaIds(?Answer $answer): array
    {
        if (! $answer) {
            return [];
        }

        $value = $answer->value ?? [];
        $ids = [];
        if (! empty($value['media_id']) && is_string($value['media_id'])) {
            $ids[] = $value['media_id'];
        }
        foreach ($value['media_ids'] ?? [] as $id) {
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
