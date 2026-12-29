<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FormDefinition
{
    public const KINDS = [
        'site',
        'antenna',
        'radio',
        'port',
        'microwave',
        'rau',
        'fwa',
        'vehicle',
        'safety',
        'appendix',
    ];

    public const TYPES = [
        'text',
        'longtext',
        'number',
        'boolean',
        'select',
        'decision',
        'date',
        'time',
        'datetime',
        'phone',
        'email',
        'range',
        'photos',
        'static',
        'table',
        'distance',
        'ohms',
        'issues',
        'grounding',
        'electrical',
        'pipe',
        'deload',
        'battery',
        'bom',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function blank(): array
    {
        return [
            'sections' => [
                self::section('site'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function section(string $kind): array
    {
        return [
            'id' => (string) Str::uuid(),
            'kind' => $kind,
            'reportOrder' => [],
            'pages' => [
                [
                    'id' => (string) Str::uuid(),
                    'title' => '',
                    'blocks' => [],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'sections' => ['required', 'array', 'min:1', function (string $attribute, mixed $value, \Closure $fail): void {
                $kinds = array_column(is_array($value) ? $value : [], 'kind');
                if (! in_array('site', $kinds, true)) {
                    $fail('The form must include a site section.');
                }
                foreach (is_array($value) ? $value : [] as $section) {
                    $message = self::invalidTree($section['pages'] ?? []);
                    if ($message !== null) {
                        $fail($message);

                        return;
                    }
                }
            }],
            'sections.*.id' => ['required', 'uuid'],
            'sections.*.kind' => ['required', Rule::in(self::KINDS)],
            'sections.*.reportOrder' => ['present', 'array'],
            'sections.*.reportOrder.*' => ['uuid'],
            'sections.*.pages' => ['required', 'array', 'min:1'],
            'sections.*.pages.*.id' => ['required', 'uuid'],
            'sections.*.pages.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.pages.*.blocks' => ['present', 'array'],
            'sections.*.pages.*.blocks.*.id' => ['required', 'uuid'],
            'sections.*.pages.*.blocks.*.type' => ['required', Rule::in(self::acceptedTypes())],
            'sections.*.pages.*.blocks.*.label' => ['required', 'string', 'max:255'],
            'sections.*.pages.*.blocks.*.config' => ['nullable', 'array'],
            'sections.*.pages.*.blocks.*.reportStyle' => ['nullable', 'array'],
            'sections.*.pages.*.blocks.*.reportStyle.textSize' => ['nullable', Rule::in(['sm', 'base', 'lg'])],
            'sections.*.pages.*.blocks.*.reportStyle.width' => ['nullable', function (string $attribute, mixed $value, \Closure $fail): void {
                if (self::widthPercent($value) === null) {
                    $fail('The '.$attribute.' must be a percentage from 1 to 100.');
                }
            }],
            'sections.*.pages.*.blocks.*.reportStyle.row' => ['nullable', 'uuid'],
            'sections.*.pages.*.blocks.*.reportStyle.tone' => ['nullable', Rule::in(['default', 'muted', 'accent'])],
            'sections.*.pages.*.blocks.*.reportStyle.label' => ['nullable', Rule::in(['none', 'top', 'left'])],
            'sections.*.pages.*.blocks.*.reportStyle.align' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'sections.*.pages.*.blocks.*.reportStyle.photoLayout' => ['nullable', Rule::in(['flow', 'grid'])],
            'sections.*.pages.*.blocks.*.reportStyle.photoColumns' => ['nullable', Rule::in([1, 2, 3, 4, '1', '2', '3', '4'])],
            'sections.*.pages.*.blocks.*.reportStyle.photoRatio' => ['nullable', Rule::in(['1:1', '4:3', '3:2', '16:9', '3:4', '2:3', '9:16'])],
            'sections.*.pages.*.blocks.*.reportStyle.flow' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function normalize(array $definition): array
    {
        $sections = [];

        foreach ($definition['sections'] ?? [] as $section) {
            $blockIds = [];
            $pages = self::normalizePages($section['pages'] ?? [], $blockIds);

            $order = array_values(array_filter(
                $section['reportOrder'] ?? [],
                fn (string $id): bool => in_array($id, $blockIds, true),
            ));

            foreach ($blockIds as $blockId) {
                if (! in_array($blockId, $order, true)) {
                    $order[] = $blockId;
                }
            }

            $sections[] = [
                'id' => $section['id'],
                'kind' => $section['kind'],
                'reportOrder' => $order,
                'pages' => $pages,
            ];
        }

        self::keepOneFrontPagePhoto($sections);

        return ['sections' => $sections];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function duplicate(array $definition): array
    {
        $definition = self::normalize($definition);
        $idMap = [];

        foreach ($definition['sections'] as &$section) {
            $section['id'] = (string) Str::uuid();
            self::duplicatePages($section['pages'], $idMap);
            $section['reportOrder'] = array_map(
                fn (string $id): string => $idMap[$id] ?? $id,
                $section['reportOrder'],
            );
        }
        unset($section);

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, array<string, mixed>>
     */
    public static function blocksById(array $definition): array
    {
        $blocks = [];
        foreach ($definition['sections'] ?? [] as $section) {
            self::collectBlocks($section['pages'] ?? [], $section['kind'], $blocks);
        }

        return $blocks;
    }

    /**
     * Block id to the decision choices that must be selected before it is shown.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, list<array{decision: string, option: string}>>
     */
    public static function gates(array $definition): array
    {
        $gates = [];
        foreach ($definition['sections'] ?? [] as $section) {
            self::collectGates($section['pages'] ?? [], [], $gates);
        }

        return $gates;
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     */
    private static function invalidTree(array $pages, int $depth = 0): ?string
    {
        if ($depth > 12) {
            return 'A decision is nested too deeply.';
        }

        foreach ($pages as $page) {
            if (! is_array($page)) {
                return 'A decision page is invalid.';
            }

            foreach ($page['blocks'] ?? [] as $block) {
                if (! is_array($block) || ! in_array($block['type'] ?? '', self::acceptedTypes(), true)) {
                    return 'A field type is not supported.';
                }

                if (($block['type'] ?? '') !== 'decision') {
                    continue;
                }

                $options = $block['config']['options'] ?? null;
                if (! is_array($options) || $options === []) {
                    return 'A decision needs at least one choice.';
                }

                foreach ($options as $option) {
                    if (! is_array($option) || ! is_string($option['value'] ?? null) || $option['value'] === '') {
                        return 'A decision choice is invalid.';
                    }

                    $message = self::invalidTree($option['pages'] ?? [], $depth + 1);
                    if ($message !== null) {
                        return $message;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  list<string>  $blockIds
     * @return list<array<string, mixed>>
     */
    private static function normalizePages(array $pages, array &$blockIds): array
    {
        $normalized = [];

        foreach ($pages as $page) {
            $blocks = [];
            foreach ($page['blocks'] ?? [] as $block) {
                $normalizedBlock = self::normalizeBlock($block, $blockIds);
                if ($normalizedBlock !== null) {
                    $blocks[] = $normalizedBlock;
                }
            }

            $normalized[] = [
                'id' => $page['id'],
                'title' => $page['title'] ?? '',
                'blocks' => $blocks,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  list<string>  $blockIds
     * @return array<string, mixed>|null
     */
    private static function normalizeBlock(array $block, array &$blockIds): ?array
    {
        if (! isset($block['id'], $block['type'], $block['label']) || ! in_array($block['type'], self::acceptedTypes(), true)) {
            return null;
        }

        $type = $block['type'];
        $config = is_array($block['config'] ?? null) ? $block['config'] : [];
        $blockIds[] = $block['id'];

        if (in_array($type, ['photos', 'photo', 'photo_set'], true)) {
            $config = self::normalizePhotoConfig($config);
            $type = 'photos';
        }

        if ($type === 'decision') {
            $config = self::normalizeDecision($config, $blockIds);
        }

        return [
            'id' => $block['id'],
            'type' => $type,
            'label' => $block['label'],
            'config' => self::normalizePresentation($type, $config),
            'reportStyle' => self::reportStyle($block['reportStyle'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function allowsPlaceholder(string $type, array $config = []): bool
    {
        if (in_array($type, ['text', 'longtext', 'number', 'phone', 'email', 'range', 'distance', 'ohms'], true)) {
            return true;
        }

        if ($type !== 'select') {
            return false;
        }

        return ($config['style'] ?? 'select') !== 'radio' && empty($config['multiple']);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private static function normalizePresentation(string $type, array $config): array
    {
        $limits = [
            'placeholder' => 255,
            'description' => 1000,
            'tooltip' => 255,
        ];

        foreach ($limits as $key => $limit) {
            if (! array_key_exists($key, $config) || ! is_scalar($config[$key])) {
                unset($config[$key]);

                continue;
            }

            $value = trim((string) $config[$key]);
            if ($value === '' || ($key === 'placeholder' && ! self::allowsPlaceholder($type, $config))) {
                unset($config[$key]);

                continue;
            }

            $config[$key] = mb_substr($value, 0, $limit);
        }

        if ($type === 'static') {
            $config['required'] = false;
        } elseif ($type !== 'photos') {
            $config['required'] = filter_var($config['required'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        return $config;
    }

    /**
     * @return list<string>
     */
    public static function acceptedTypes(): array
    {
        return [...self::TYPES, 'photo', 'photo_set'];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function normalizePhotoConfig(array $config): array
    {
        $min = array_key_exists('min', $config) ? (int) $config['min'] : ((($config['required'] ?? true) === false) ? 0 : 1);
        $max = array_key_exists('max', $config) ? (int) $config['max'] : 1;
        $min = max(0, $min);
        $max = max(1, $max);
        if ($min > $max) {
            $max = $min;
        }

        $config['min'] = $min;
        $config['max'] = $max;
        $config['required'] = $min > 0;
        $config['orientation'] = ($config['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
        $config['frontPage'] = filter_var($config['frontPage'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($config['multiple']);

        return $config;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     */
    private static function keepOneFrontPagePhoto(array &$sections): void
    {
        $kept = false;

        foreach ($sections as &$section) {
            self::keepOneFrontPagePhotoOnPages($section['pages'], $kept);
        }
        unset($section);
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     */
    private static function keepOneFrontPagePhotoOnPages(array &$pages, bool &$kept): void
    {
        foreach ($pages as &$page) {
            foreach ($page['blocks'] as &$block) {
                if (($block['type'] ?? '') === 'photos') {
                    $wanted = (bool) ($block['config']['frontPage'] ?? false);
                    $block['config']['frontPage'] = $wanted && ! $kept;
                    if ($block['config']['frontPage']) {
                        $kept = true;
                    }
                }

                if (($block['type'] ?? '') !== 'decision') {
                    continue;
                }

                foreach ($block['config']['options'] as &$option) {
                    self::keepOneFrontPagePhotoOnPages($option['pages'], $kept);
                }
                unset($option);
            }
            unset($block);
        }
        unset($page);
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array{textSize: string, width: int, tone: string, label: string, align: string, photoLayout: string, photoColumns: int, photoRatio: string, flow: ?string, row: ?string}
     */
    public static function reportStyle(array $style): array
    {
        $textSize = $style['textSize'] ?? 'base';
        $tone = $style['tone'] ?? 'default';
        $label = $style['label'] ?? 'top';
        $align = $style['align'] ?? 'left';
        $photoLayout = $style['photoLayout'] ?? 'flow';
        $photoColumns = (int) ($style['photoColumns'] ?? 1);
        $photoRatio = $style['photoRatio'] ?? '1:1';
        $flow = $style['flow'] ?? null;
        $row = $style['row'] ?? null;

        return [
            'textSize' => in_array($textSize, ['sm', 'base', 'lg'], true) ? $textSize : 'base',
            'width' => self::widthPercent($style['width'] ?? null) ?? 100,
            'tone' => in_array($tone, ['default', 'muted', 'accent'], true) ? $tone : 'default',
            'label' => in_array($label, ['none', 'top', 'left'], true) ? $label : 'top',
            'align' => in_array($align, ['left', 'center', 'right'], true) ? $align : 'left',
            'photoLayout' => in_array($photoLayout, ['flow', 'grid'], true) ? $photoLayout : 'flow',
            'photoColumns' => in_array($photoColumns, [1, 2, 3, 4], true) ? $photoColumns : 1,
            'photoRatio' => in_array($photoRatio, ['1:1', '4:3', '3:2', '16:9', '3:4', '2:3', '9:16'], true) ? $photoRatio : '1:1',
            'flow' => is_string($flow) && Str::isUuid($flow) ? $flow : null,
            'row' => is_string($row) && Str::isUuid($row) ? $row : null,
        ];
    }

    public static function widthPercent(mixed $width): ?int
    {
        $named = [
            'full' => 100,
            'half' => 50,
            'third' => 33,
            'quarter' => 25,
        ];
        if (is_string($width) && isset($named[$width])) {
            return $named[$width];
        }
        if (is_numeric($width)) {
            $percent = (int) $width;
            if ($percent >= 1 && $percent <= 100) {
                return $percent;
            }
        }

        return null;
    }

    /**
     * @param  list<array{id: string, reportStyle?: array<string, mixed>}>  $blocks
     * @param  list<array<string, mixed>>  $storedRows
     * @return list<array{id: string, blocks: list<array<string, mixed>>}>
     */
    public static function reportRows(array $blocks, array $storedRows = []): array
    {
        if ($storedRows !== []) {
            return self::rowsFromStored($blocks, $storedRows);
        }

        $fromStyle = self::rowsFromStyle($blocks);
        if ($fromStyle !== null) {
            return $fromStyle;
        }

        return self::rowsFromWidths($blocks);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<array<string, mixed>>  $groups
     * @param  list<array<string, mixed>>  $storedRows
     * @return list<array{id: string, title: string, toc: bool, rows: list<array{id: string, blocks: list<array<string, mixed>>}>, sections: list<array<string, mixed>>}>
     */
    public static function reportOutline(array $blocks, array $groups = [], array $storedRows = [], string $title = 'Section'): array
    {
        $byId = [];
        foreach ($blocks as $block) {
            if (is_array($block) && is_string($block['id'] ?? null)) {
                $byId[$block['id']] = $block;
            }
        }

        if ($groups === []) {
            return [[
                'id' => (string) Str::uuid(),
                'title' => $title,
                'toc' => true,
                'rows' => self::reportRows(array_values($byId), $storedRows),
                'sections' => [],
            ]];
        }

        $seen = [];
        $outline = [];
        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }
            $outline[] = self::outlineNode($group, $byId, $seen, $title);
        }

        if ($outline === []) {
            return self::reportOutline($blocks, [], $storedRows, $title);
        }

        $missing = [];
        foreach ($byId as $id => $block) {
            if (! isset($seen[$id])) {
                $missing[] = $block;
            }
        }
        foreach (self::reportRows($missing, []) as $row) {
            $outline[0]['rows'][] = $row;
        }

        return $outline;
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  array<string, array<string, mixed>>  $byId
     * @param  array<string, true>  $seen
     * @return array{id: string, title: string, toc: bool, rows: list<array{id: string, blocks: list<array<string, mixed>>}>, sections: list<array<string, mixed>>}
     */
    private static function outlineNode(array $group, array $byId, array &$seen, string $fallback, int $depth = 0): array
    {
        $rows = [];
        foreach ($group['rows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $fields = [];
            foreach ($row['fields'] ?? [] as $id) {
                if (! is_string($id) || ! isset($byId[$id]) || isset($seen[$id])) {
                    continue;
                }
                $fields[] = $byId[$id];
                $seen[$id] = true;
            }
            if ($fields === []) {
                continue;
            }
            $rows[] = [
                'id' => is_string($row['id'] ?? null) && Str::isUuid($row['id']) ? $row['id'] : (string) Str::uuid(),
                'blocks' => $fields,
            ];
        }

        $children = [];
        if ($depth < 8) {
            foreach ($group['sections'] ?? [] as $child) {
                if (! is_array($child)) {
                    continue;
                }
                $children[] = self::outlineNode($child, $byId, $seen, 'Subsection', $depth + 1);
            }
        }

        return [
            'id' => is_string($group['id'] ?? null) && Str::isUuid($group['id']) ? $group['id'] : (string) Str::uuid(),
            'title' => self::outlineTitle($group['title'] ?? null, $depth === 0 ? $fallback : 'Subsection'),
            'toc' => self::outlineToc($group),
            'rows' => $rows,
            'sections' => $children,
        ];
    }

    private static function outlineTitle(mixed $title, string $fallback): string
    {
        if (! is_string($title)) {
            return $fallback;
        }

        return mb_substr(trim($title), 0, 255);
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private static function outlineToc(array $group): bool
    {
        if (! array_key_exists('toc', $group)) {
            return true;
        }

        return filter_var($group['toc'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  list<array{id: string, reportStyle?: array<string, mixed>}>  $blocks
     * @param  list<array<string, mixed>>  $storedRows
     * @return list<array{id: string, blocks: list<array<string, mixed>>}>
     */
    private static function rowsFromStored(array $blocks, array $storedRows): array
    {
        $byId = [];
        foreach ($blocks as $block) {
            $byId[$block['id']] = $block;
        }

        $rows = [];
        $seen = [];
        foreach ($storedRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $fields = [];
            foreach ($row['fields'] ?? [] as $id) {
                if (! is_string($id) || ! isset($byId[$id]) || isset($seen[$id])) {
                    continue;
                }
                $fields[] = $byId[$id];
                $seen[$id] = true;
            }
            if ($fields === []) {
                continue;
            }
            $rows[] = [
                'id' => is_string($row['id'] ?? null) && Str::isUuid($row['id']) ? $row['id'] : (string) Str::uuid(),
                'blocks' => $fields,
            ];
        }

        foreach ($blocks as $block) {
            if (isset($seen[$block['id']])) {
                continue;
            }
            $rows[] = [
                'id' => (string) Str::uuid(),
                'blocks' => [$block],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{id: string, reportStyle?: array<string, mixed>}>  $blocks
     * @return list<array{id: string, blocks: list<array<string, mixed>>}>|null
     */
    private static function rowsFromStyle(array $blocks): ?array
    {
        $hasRow = false;
        foreach ($blocks as $block) {
            $row = $block['reportStyle']['row'] ?? null;
            if (is_string($row) && $row !== '') {
                $hasRow = true;
                break;
            }
        }
        if (! $hasRow) {
            return null;
        }

        $rows = [];
        $index = [];
        foreach ($blocks as $block) {
            $row = $block['reportStyle']['row'] ?? null;
            $rowId = is_string($row) && $row !== '' ? $row : (string) Str::uuid();
            if (! isset($index[$rowId])) {
                $index[$rowId] = count($rows);
                $rows[] = ['id' => $rowId, 'blocks' => []];
            }
            $rows[$index[$rowId]]['blocks'][] = $block;
        }

        return $rows;
    }

    /**
     * @param  list<array{id: string, reportStyle?: array<string, mixed>}>  $blocks
     * @return list<array{id: string, blocks: list<array<string, mixed>>}>
     */
    private static function rowsFromWidths(array $blocks): array
    {
        $rows = [];
        $current = [];
        $sum = 0;
        foreach ($blocks as $block) {
            $width = self::widthPercent($block['reportStyle']['width'] ?? null) ?? 100;
            if ($current !== [] && $sum + $width > 100) {
                $rows[] = $current;
                $current = [];
                $sum = 0;
            }
            $current[] = $block;
            $sum += $width;
        }
        if ($current !== []) {
            $rows[] = $current;
        }

        return array_map(fn (array $fields): array => [
            'id' => (string) Str::uuid(),
            'blocks' => $fields,
        ], $rows);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $blockIds
     * @return array<string, mixed>
     */
    private static function normalizeDecision(array $config, array &$blockIds): array
    {
        $options = [];
        foreach ($config['options'] ?? [] as $option) {
            if (! is_array($option) || ! is_string($option['value'] ?? null) || $option['value'] === '') {
                continue;
            }

            $options[] = [
                'value' => $option['value'],
                'label' => (string) ($option['label'] ?? ''),
                'pages' => self::normalizePages($option['pages'] ?? [], $blockIds),
            ];
        }

        $config['options'] = $options;

        return $config;
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  array<string, string>  $idMap
     */
    private static function duplicatePages(array &$pages, array &$idMap): void
    {
        foreach ($pages as &$page) {
            $page['id'] = (string) Str::uuid();
            foreach ($page['blocks'] as &$block) {
                $newId = (string) Str::uuid();
                $idMap[$block['id']] = $newId;
                $block['id'] = $newId;
                if ($block['type'] !== 'decision') {
                    continue;
                }

                foreach ($block['config']['options'] as &$option) {
                    self::duplicatePages($option['pages'], $idMap);
                }
                unset($option);
            }
            unset($block);
        }
        unset($page);
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  array<string, array<string, mixed>>  $blocks
     */
    private static function collectBlocks(array $pages, string $kind, array &$blocks): void
    {
        foreach ($pages as $page) {
            foreach ($page['blocks'] ?? [] as $block) {
                $blocks[$block['id']] = $block + ['kind' => $kind];
                if (($block['type'] ?? '') !== 'decision') {
                    continue;
                }

                foreach ($block['config']['options'] ?? [] as $option) {
                    if (is_array($option)) {
                        self::collectBlocks($option['pages'] ?? [], $kind, $blocks);
                    }
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  list<array{decision: string, option: string}>  $inherited
     * @param  array<string, list<array{decision: string, option: string}>>  $gates
     */
    private static function collectGates(array $pages, array $inherited, array &$gates): void
    {
        foreach ($pages as $page) {
            foreach ($page['blocks'] ?? [] as $block) {
                $gates[$block['id']] = $inherited;
                if (($block['type'] ?? '') !== 'decision') {
                    continue;
                }

                foreach ($block['config']['options'] ?? [] as $option) {
                    if (! is_array($option)) {
                        continue;
                    }

                    $next = $inherited;
                    $next[] = [
                        'decision' => $block['id'],
                        'option' => (string) ($option['value'] ?? ''),
                    ];
                    self::collectGates($option['pages'] ?? [], $next, $gates);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public static function kinds(array $definition): array
    {
        return array_values(array_map(
            fn (array $section): string => $section['kind'],
            $definition['sections'] ?? [],
        ));
    }
}
