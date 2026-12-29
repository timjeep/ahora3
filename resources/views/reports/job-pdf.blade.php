<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $chrome['title'] }}</title>
    <style>
        @page { margin: {{ (int) ($format['margins']['top'] ?? 16) }}px {{ (int) ($format['margins']['right'] ?? 16) }}px {{ (int) ($format['margins']['bottom'] ?? 16) }}px {{ (int) ($format['margins']['left'] ?? 16) }}px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1, h2, h3, h4 { margin: 0 0 8px; }
        .muted { color: #555; }
        .header, .footer { width: 100%; }
        .header { border-bottom: 1px solid #ddd; padding-bottom: 8px; margin-bottom: 12px; }
        .footer { border-top: 1px solid #ddd; padding-top: 8px; margin-top: 16px; }
        .logo-text { font-weight: bold; }
        .cover { font-size: 18px; font-weight: bold; margin: 4px 0 8px; }
        .front-page { page-break-after: always; }
        .front-page-photo { background-size: cover; background-position: center top; min-height: 9in; }
        .front-panel { background: #fff; padding: 16px; }
        .section { page-break-before: always; }
        .section.first { page-break-before: auto; }
        .instance { border: 1px solid #ddd; padding: 8px; margin-bottom: 10px; }
        .row { width: 100%; margin-bottom: 8px; }
        .block { border: 1px solid #ddd; padding: 6px; margin-bottom: 6px; }
        .label { color: #555; font-size: 10px; }
        .photo { max-width: {{ (int) ($format['image']['max_width'] ?? 320) }}px; max-height: {{ (int) ($format['image']['max_height'] ?? 240) }}px; }
        a.photo-link { text-decoration: none; }
        .toc-row { width: 100%; margin: 4px 0; }
        .report-chrome-logo { height: 28px; }
        .report-chrome-table { width: 100%; border-collapse: collapse; margin: 6px 0; }
        .report-chrome-table td, .report-chrome-table th { padding: 4px 6px; vertical-align: top; }
        .report-chrome-table[data-borders="on"] td, .report-chrome-table[data-borders="on"] th { border: 1px solid #333; }
        .report-chrome-table[data-borders="off"] td, .report-chrome-table[data-borders="off"] th { border: 0; }
        .report-chrome-table th { font-weight: bold; }
        .page-number:after { content: counter(page); }
    </style>
</head>
<body>
    @if (! empty($format['front_page_enabled']))
        <div class="front-page {{ ! empty($cover_photo) ? 'front-page-photo' : '' }}" @if (! empty($cover_photo)) style="background-image: url('{{ $cover_photo }}');" @endif>
            <div class="{{ ! empty($cover_photo) ? 'front-panel' : '' }}">
                @if (! empty($format['logo_text']))
                    <div class="logo-text">{{ $format['logo_text'] }}</div>
                @endif
                {!! $front_page_html !!}
                @if (! empty($footer_html))
                    <div class="footer">{!! $footer_html !!}</div>
                @endif
            </div>
        </div>
        @if (! empty($first_header_html))
            <div class="header">
                {!! $first_header_html !!}
            </div>
        @endif
    @else
        <div class="header">
            @if (! empty($format['logo_text']))
                <div class="logo-text">{{ $format['logo_text'] }}</div>
            @endif
            @if (! empty($format['cover_title']))
                <div class="cover">{{ $format['cover_title'] }}</div>
            @endif
            {!! $first_header_html !!}
        </div>
    @endif

    @if (! empty($contents))
        <h2>{{ $format['toc']['title'] ?: 'Contents' }}</h2>
        @foreach ($contents as $entry)
            <div class="toc-row" style="padding-left: {{ (int) $entry['level'] * 16 }}px;">
                {{ $entry['label'] }}
                @if ($format['toc']['show_page_numbers'] ?? true)
                    <span class="muted">{{ $entry['page'] }}</span>
                @endif
            </div>
        @endforeach
    @endif

    @foreach ($sections as $index => $section)
        <div class="section {{ $index === 0 && empty($contents) ? 'first' : '' }}">
            <h2>{{ ucfirst((string) ($section['kind'] ?? 'section')) }}</h2>
            @foreach ($section['instances'] as $instance)
                <div class="instance">
                    <h3>{{ $instance['label'] }}</h3>
                    @foreach ((($instance['layout'] ?? []) !== [] ? $instance['layout'] : [['blocks' => $instance['blocks'] ?? []]]) as $row)
                        <div class="row">
                            @foreach ($row['blocks'] ?? [] as $block)
                                <div class="block">
                                    @if (($block['reportStyle']['label'] ?? '') !== 'none')
                                        <div class="label">{{ $block['label'] }}</div>
                                    @endif
                                    @if (! empty($block['media']))
                                        @foreach ($block['media'] as $file)
                                            @if (! empty($file['data_uri']))
                                                <div>
                                                    @if (! empty($file['original_url']))
                                                        <a class="photo-link" href="{{ $file['original_url'] }}"><img class="photo" src="{{ $file['data_uri'] }}" alt="{{ $file['name'] ?? $block['label'] }}"></a>
                                                    @else
                                                        <img class="photo" src="{{ $file['data_uri'] }}" alt="{{ $file['name'] ?? $block['label'] }}">
                                                    @endif
                                                </div>
                                            @endif
                                        @endforeach
                                    @else
                                        <div>{{ $block['display'] ?? '' }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endforeach

    <div class="footer">
        {!! $footer_html !!}
        <div class="muted">Page <span class="page-number"></span>@if (($chrome['pages'] ?? '') !== '') of {{ $chrome['pages'] }}@endif</div>
    </div>
</body>
</html>
