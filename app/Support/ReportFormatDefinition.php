<?php

namespace App\Support;

class ReportFormatDefinition
{
    /**
     * @return array<string, mixed>
     */
    public static function blank(): array
    {
        return [
            'header' => '',
            'footer' => '',
            'first_page_header' => '',
            'distinct_first_header' => false,
            'front_page_enabled' => false,
            'front_page' => '',
            'front_page_photo' => false,
            'logo_text' => '',
            'cover_title' => '',
            'margins' => ['top' => 16, 'right' => 16, 'bottom' => 16, 'left' => 16],
            'image' => ['max_width' => 320, 'max_height' => 240],
            'toc' => [
                'enabled' => false,
                'title' => 'Contents',
                'show_page_numbers' => true,
                'depth' => 'section',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'header' => ['nullable', 'string'],
            'footer' => ['nullable', 'string'],
            'first_page_header' => ['nullable', 'string'],
            'distinct_first_header' => ['sometimes', 'boolean'],
            'front_page_enabled' => ['sometimes', 'boolean'],
            'front_page' => ['nullable', 'string'],
            'front_page_photo' => ['sometimes', 'boolean'],
            'logo_text' => ['nullable', 'string', 'max:255'],
            'cover_title' => ['nullable', 'string', 'max:255'],
            'margins' => ['required', 'array'],
            'margins.top' => ['required', 'integer', 'min:0', 'max:80'],
            'margins.right' => ['required', 'integer', 'min:0', 'max:80'],
            'margins.bottom' => ['required', 'integer', 'min:0', 'max:80'],
            'margins.left' => ['required', 'integer', 'min:0', 'max:80'],
            'image' => ['required', 'array'],
            'image.max_width' => ['required', 'integer', 'min:40', 'max:1200'],
            'image.max_height' => ['required', 'integer', 'min:40', 'max:1200'],
            'toc' => ['sometimes', 'array'],
            'toc.enabled' => ['sometimes', 'boolean'],
            'toc.title' => ['nullable', 'string', 'max:255'],
            'toc.show_page_numbers' => ['sometimes', 'boolean'],
            'toc.depth' => ['sometimes', 'in:section,instance'],
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function normalize(array $definition): array
    {
        $blank = self::blank();
        $toc = is_array($definition['toc'] ?? null) ? $definition['toc'] : [];
        $depth = (string) ($toc['depth'] ?? $blank['toc']['depth']);

        return [
            'header' => (string) ($definition['header'] ?? ''),
            'footer' => (string) ($definition['footer'] ?? ''),
            'first_page_header' => (string) ($definition['first_page_header'] ?? ''),
            'distinct_first_header' => self::boolValue($definition['distinct_first_header'] ?? null, false),
            'front_page_enabled' => self::boolValue($definition['front_page_enabled'] ?? null, false),
            'front_page' => (string) ($definition['front_page'] ?? ''),
            'front_page_photo' => self::boolValue($definition['front_page_photo'] ?? null, false),
            'logo_text' => (string) ($definition['logo_text'] ?? ''),
            'cover_title' => (string) ($definition['cover_title'] ?? ''),
            'margins' => [
                'top' => (int) ($definition['margins']['top'] ?? $blank['margins']['top']),
                'right' => (int) ($definition['margins']['right'] ?? $blank['margins']['right']),
                'bottom' => (int) ($definition['margins']['bottom'] ?? $blank['margins']['bottom']),
                'left' => (int) ($definition['margins']['left'] ?? $blank['margins']['left']),
            ],
            'image' => [
                'max_width' => (int) ($definition['image']['max_width'] ?? $blank['image']['max_width']),
                'max_height' => (int) ($definition['image']['max_height'] ?? $blank['image']['max_height']),
            ],
            'toc' => [
                'enabled' => self::boolValue($toc['enabled'] ?? null, false),
                'title' => array_key_exists('title', $toc) ? (string) $toc['title'] : $blank['toc']['title'],
                'show_page_numbers' => self::boolValue($toc['show_page_numbers'] ?? null, true),
                'depth' => in_array($depth, ['section', 'instance'], true) ? $depth : 'section',
            ],
        ];
    }

    private static function boolValue(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || (is_string($value) && $value !== '')) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return $default;
    }
}
