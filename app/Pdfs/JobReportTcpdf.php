<?php

namespace App\Pdfs;

use TCPDF;

class JobReportTcpdf extends TCPDF
{
    /**
     * @var array<string, mixed>
     */
    public array $report = [];

    public bool $printingCover = false;

    public int $headerStartsOnPage = 1;

    /**
     * @var array<string, int>
     */
    public array $sectionPages = [];

    public function Header(): void
    {
        if ($this->printingCover) {
            return;
        }

        $html = trim($this->currentHeaderHtml());
        if ($html !== '') {
            $this->SetY(6);
            $this->SetFont('helvetica', '', 9);
            $this->writeHTML($this->chromeHtml($this->withPageNumbers($html)), true, false, true, false, '');

            return;
        }

        $chrome = is_array($this->report['chrome'] ?? null) ? $this->report['chrome'] : [];
        $left = $this->getMargins()['left'];
        $width = $this->getPageWidth() - $left - $this->getMargins()['right'];
        $this->SetY(8);
        $this->SetFont('helvetica', '', 9);

        $logoWidth = 28;
        $this->drawLogo((string) ($chrome['contractor_logo'] ?? ''), $left, 8, $logoWidth, 12);
        $this->drawLogo((string) ($chrome['client_logo'] ?? ''), $left + $width - $logoWidth, 8, $logoWidth, 12);

        $this->SetXY($left + $logoWidth, 9);
        $this->SetFont('helvetica', 'B', 14);
        $this->Cell($width - (2 * $logoWidth), 10, (string) ($chrome['title'] ?? ''), 0, 1, 'C');

        $columns = [
            ['Site Coordinates', (string) ($chrome['site_coordinates'] ?? '')],
            ['Site Id', (string) ($chrome['site_id'] ?? '')],
            ['Site Name', (string) ($chrome['site_name'] ?? '')],
            ['Started', (string) ($chrome['started'] ?? '')],
            ['Completed', (string) ($chrome['completed'] ?? '')],
            ['PO Number', (string) ($chrome['po_number'] ?? '')],
        ];
        $colWidth = $width / count($columns);
        $this->SetFont('helvetica', 'B', 7);
        $this->SetXY($left, 22);
        foreach ($columns as $column) {
            $this->Cell($colWidth, 5, $column[0], 1, 0, 'C');
        }
        $this->Ln();
        $this->SetFont('helvetica', '', 7);
        $this->SetX($left);
        foreach ($columns as $column) {
            $this->Cell($colWidth, 6, $column[1], 1, 0, 'C');
        }
        $this->Ln(8);
    }

    public function Footer(): void
    {
        $footer = trim((string) ($this->report['footer_html'] ?? ''));
        if ($footer !== '') {
            $this->SetY(-16);
            $this->SetFont('helvetica', '', 8);
            $this->writeHTML($this->chromeHtml($this->withPageNumbers($footer)), true, false, true, false, '');

            return;
        }

        $chrome = is_array($this->report['chrome'] ?? null) ? $this->report['chrome'] : [];
        $generated = (string) ($chrome['generated_date_time'] ?? $chrome['generated_date'] ?? '');
        $this->SetY(-12);
        $this->SetFont('helvetica', '', 8);
        $this->Cell(120, 6, $generated !== '' ? 'Generated '.$generated : '', 0, 0, 'L');
        $this->Cell(0, 6, 'Page '.$this->getAliasNumPage().' of '.$this->getAliasNbPages(), 0, 0, 'R');
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  callable(string): string  $mediaBytes
     */
    public function build(array $document, callable $mediaBytes): string
    {
        $this->report = $document;
        $this->SetCreator('TCPDF');
        $this->SetAuthor((string) ($document['chrome']['client'] ?? ''));
        $this->SetTitle((string) ($document['chrome']['title'] ?? 'Report'));
        $this->setPrintHeader(true);
        $this->setPrintFooter(true);
        $this->fitChromeMargins();
        $this->SetHeaderMargin(6);
        $this->SetFooterMargin(12);
        $this->setImageScale(1.25);

        $format = is_array($document['format'] ?? null) ? $document['format'] : [];
        if ($format['front_page_enabled'] ?? false) {
            $this->printingCover = true;
            $this->setPrintHeader(false);
            $this->AddPage();
            $this->drawCover($document, $mediaBytes);
            $this->printingCover = false;
            $this->setPrintHeader(true);
        }

        $this->headerStartsOnPage = $this->getNumPages() + 1;

        if (($format['toc']['enabled'] ?? false) && ($document['contents'] ?? []) !== []) {
            $this->AddPage();
            $this->drawContents($document);
        }

        $sections = is_array($document['sections'] ?? null) ? $document['sections'] : [];
        foreach ($sections as $index => $section) {
            $this->AddPage();
            $page = $this->getPage();
            $this->sectionPages[(string) ($section['kind'] ?? $index)] = $page;
            $this->sectionPages[(string) ($section['outline']['title'] ?? '')] = $page;
            $this->drawSection($section, $index, $mediaBytes, $format);
        }

        if ($sections === []) {
            $this->AddPage();
        }

        return $this->Output('report.pdf', 'S');
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  callable(string): string  $mediaBytes
     */
    private function drawCover(array $document, callable $mediaBytes): void
    {
        $chrome = is_array($document['chrome'] ?? null) ? $document['chrome'] : [];
        $format = is_array($document['format'] ?? null) ? $document['format'] : [];
        $coverPhoto = (string) ($document['cover_photo'] ?? '');
        $hasCoverPhoto = false;

        if ($coverPhoto !== '' && str_starts_with($coverPhoto, 'data:image/')) {
            $raw = base64_decode((string) preg_replace('#^data:image/\w+;base64,#', '', $coverPhoto), true);
            $size = is_string($raw) && $raw !== '' ? @getimagesizefromstring($raw) : false;
            if (is_string($raw) && $raw !== '' && $size !== false) {
                $pageWidth = $this->getPageWidth();
                $pageHeight = $this->getPageHeight();
                $scale = max($pageWidth / max(1, $size[0]), $pageHeight / max(1, $size[1]));
                $drawWidth = $size[0] * $scale;
                $drawHeight = $size[1] * $scale;
                $this->Image(
                    '@'.$raw,
                    ($pageWidth - $drawWidth) / 2,
                    ($pageHeight - $drawHeight) / 2,
                    $drawWidth,
                    $drawHeight,
                    '',
                    '',
                    '',
                    false,
                    300,
                    '',
                    false,
                    false,
                    0,
                );
                $this->setAlpha(0.45);
                $this->setFillColor(0, 0, 0);
                $this->Rect(0, 0, $pageWidth, $pageHeight, 'F');
                $this->setAlpha(1);
                $this->setTextColor(255, 255, 255);
                $hasCoverPhoto = true;
            }
        }

        $this->SetY(90);

        $front = trim((string) ($document['front_page_html'] ?? ''));
        $frontText = trim(html_entity_decode(strip_tags($front), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($frontText !== '') {
            $this->SetFont('helvetica', '', 12);
            $this->writeHTML($this->frontPageHtml($this->withPageNumbers($front)), true, false, true, false, '');
        } else {
            $this->SetFont('helvetica', 'B', 18);
            $this->Cell(0, 10, (string) ($chrome['site_name'] ?? ''), 0, 1, 'C');
            $this->SetFont('helvetica', '', 16);
            $this->Cell(0, 10, (string) ($chrome['site_id'] ?? ''), 0, 1, 'C');
        }

        if (($format['logo_text'] ?? '') !== '') {
            $this->Ln(6);
            $this->SetFont('helvetica', '', 12);
            $this->Cell(0, 8, (string) $format['logo_text'], 0, 1, 'C');
        }

        if ($hasCoverPhoto) {
            $this->setTextColor(0, 0, 0);
        }
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function drawContents(array $document): void
    {
        $format = is_array($document['format'] ?? null) ? $document['format'] : [];
        $chrome = is_array($document['chrome'] ?? null) ? $document['chrome'] : [];
        $this->SetFont('helvetica', 'B', 12);
        $this->Cell(0, 8, (string) (($format['toc']['title'] ?? '') ?: 'Table Of Contents'), 0, 1, 'L');

        $scope = trim((string) ($chrome['scope'] ?? ''));
        if ($scope !== '') {
            $this->SetFont('helvetica', 'B', 10);
            $this->Cell(0, 6, 'Scope', 0, 1, 'L');
            $this->SetFont('helvetica', '', 10);
            $this->MultiCell(0, 5, $scope, 0, 'L');
            $this->Ln(3);
        }

        $this->SetFont('helvetica', '', 11);
        $showPages = (bool) ($format['toc']['show_page_numbers'] ?? true);
        $width = $this->getPageWidth() - $this->getMargins()['left'] - $this->getMargins()['right'];
        foreach ($document['contents'] as $index => $entry) {
            $label = ((int) $index + 1).') '.(string) ($entry['label'] ?? '');
            $page = (string) ($entry['page'] ?? '');
            $this->Cell($width - 12, 7, $label, 0, 0, 'L');
            if ($showPages) {
                $this->Cell(12, 7, $page, 0, 1, 'R');
            } else {
                $this->Ln();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  callable(string): string  $mediaBytes
     * @param  array<string, mixed>  $format
     */
    private function drawSection(array $section, int $index, callable $mediaBytes, array $format): void
    {
        $title = (string) ($section['outline']['title'] ?? '');
        if ($title === '') {
            $title = ucfirst((string) ($section['kind'] ?? 'Section'));
        }

        $this->SetFont('helvetica', 'B', 13);
        $this->Cell(0, 8, ($index + 1).') '.$title, 0, 1, 'L');

        foreach ($section['instances'] ?? [] as $instance) {
            if (($instance['label'] ?? '') !== '' && ($instance['label'] ?? '') !== $title) {
                $this->SetFont('helvetica', 'B', 11);
                $this->Cell(0, 7, (string) $instance['label'], 0, 1, 'L');
            }

            $rows = ($instance['layout'] ?? []) !== [] ? $instance['layout'] : [['blocks' => $instance['blocks'] ?? []]];
            foreach ($rows as $row) {
                foreach ($row['blocks'] ?? [] as $block) {
                    $this->drawBlock($block, $mediaBytes, $format);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  callable(string): string  $mediaBytes
     * @param  array<string, mixed>  $format
     */
    private function drawBlock(array $block, callable $mediaBytes, array $format): void
    {
        $label = (string) ($block['label'] ?? '');
        $media = is_array($block['media'] ?? null) ? $block['media'] : [];

        if ($media !== []) {
            $this->SetFont('helvetica', 'B', 10);
            $this->Cell(0, 6, $label, 0, 1, 'L');
            $this->drawPhotos($media, $label, $block, $mediaBytes, $format);

            return;
        }

        if (($block['reportStyle']['label'] ?? '') !== 'none' && $label !== '') {
            $this->SetFont('helvetica', 'B', 9);
            $this->Cell(0, 5, $label, 0, 1, 'L');
        }

        $display = trim((string) ($block['display'] ?? ''));
        if ($display !== '') {
            $this->SetFont('helvetica', '', 10);
            $this->MultiCell(0, 5, $display, 0, 'L');
            $this->Ln(1);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $files
     * @param  array<string, mixed>  $block
     * @param  callable(string): string  $mediaBytes
     * @param  array<string, mixed>  $format
     */
    private function drawPhotos(array $files, string $label, array $block, callable $mediaBytes, array $format): void
    {
        $columns = max(1, min(4, (int) ($block['reportStyle']['photoColumns'] ?? 1)));
        $pageWidth = $this->getPageWidth() - $this->getMargins()['left'] - $this->getMargins()['right'];
        $gap = 3;
        $cellWidth = ($pageWidth - ($gap * ($columns - 1))) / $columns;
        $maxHeight = max(28, ((int) ($format['image']['max_height'] ?? 240)) * 25.4 / 96);
        $count = count($files);
        $startX = $this->getMargins()['left'];
        $number = 0;

        foreach (array_chunk($files, $columns) as $chunk) {
            if ($this->GetY() + $maxHeight + 10 > $this->getPageHeight() - 16) {
                $this->AddPage();
            }
            $rowTop = $this->GetY();
            $rowHeight = 0;
            foreach ($chunk as $offset => $file) {
                $number++;
                $bytes = $mediaBytes((string) ($file['id'] ?? ''));
                if ($bytes === '' || @getimagesizefromstring($bytes) === false) {
                    continue;
                }

                $x = $startX + ($offset * ($cellWidth + $gap));
                $link = (string) ($file['original_url'] ?? '');
                $this->Image('@'.$bytes, $x, $rowTop, $cellWidth, $maxHeight, '', $link, '', false, 300, '', false, false, 0, 'CM');
                $caption = $label.' ('.$number.' of '.$count.')';
                $this->SetXY($x, $rowTop + $maxHeight + 1);
                $this->SetFont('helvetica', '', 8);
                $this->MultiCell($cellWidth, 4, $caption, 0, 'C');
                $rowHeight = max($rowHeight, $maxHeight + 8);
            }
            $this->SetY($rowTop + $rowHeight + 2);
        }
    }

    private function currentHeaderHtml(): string
    {
        $format = is_array($this->report['format'] ?? null) ? $this->report['format'] : [];
        $header = (string) ($this->report['header_html'] ?? '');
        $first = (string) ($this->report['first_header_html'] ?? '');

        if (($format['distinct_first_header'] ?? false) && $this->getPage() === $this->headerStartsOnPage && trim($first) !== '') {
            return $first;
        }

        return $header;
    }

    private function fitChromeMargins(): void
    {
        $header = trim((string) ($this->report['first_header_html'] ?? $this->report['header_html'] ?? ''));
        $footer = trim((string) ($this->report['footer_html'] ?? ''));
        $top = 38.0;
        $bottom = 16.0;

        if ($header !== '') {
            $top = max(28.0, $this->measureHtml($header) + 8);
        }

        if ($footer !== '') {
            $bottom = max(16.0, $this->measureHtml($footer) + 8);
        }

        $this->SetMargins(12, $top, 12);
        $this->SetAutoPageBreak(true, $bottom);
    }

    private function measureHtml(string $html): float
    {
        $measure = new self('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $measure->report = $this->report;
        $measure->setPrintHeader(false);
        $measure->setPrintFooter(false);
        $measure->SetMargins(12, 8, 12);
        $measure->AddPage();
        $measure->SetY(8);
        $measure->writeHTML($measure->chromeHtml($html), true, false, true, false, '');

        return max(0, $measure->GetY() - 8);
    }

    private function withPageNumbers(string $html): string
    {
        $pages = (string) ($this->report['chrome']['pages'] ?? '');
        if ($pages === '') {
            $pages = (string) max($this->getNumPages(), 1);
        }

        return str_replace(
            ['{pnb}', '{nb}'],
            [(string) $this->getPage(), $pages],
            $html,
        );
    }

    private function chromeHtml(string $html): string
    {
        $html = $this->frontPageHtml($html);
        $html = preg_replace('/<table\b([^>]*)data-borders="on"([^>]*)>/i', '<table$1$2 border="1" cellpadding="3" width="100%">', $html) ?? $html;
        $html = preg_replace('/<table\b([^>]*)data-borders="off"([^>]*)>/i', '<table$1$2 border="0" cellpadding="3" width="100%">', $html) ?? $html;
        $html = preg_replace('/<img\b([^>]*)class="report-chrome-logo"([^>]*)>/i', ' <img$1$2 height="28">', $html) ?? $html;
        $html = preg_replace('/<span\b([^>]*)class="report-chrome-logo-missing"([^>]*)>/i', ' <span$1$2>', $html) ?? $html;

        return $html;
    }

    private function frontPageHtml(string $html): string
    {
        $html = preg_replace('/<p\b([^>]*)>\s*<\/p>/i', '<p$1>&nbsp;</p>', $html) ?? $html;

        return str_replace(
            ['0.875rem', '1.125rem', '1.25rem', '1.5rem', '1rem'],
            ['11pt', '14pt', '16pt', '20pt', '12pt'],
            $html,
        );
    }

    private function drawLogo(string $dataUri, float $x, float $y, float $width, float $height): void
    {
        if ($dataUri === '' || ! str_starts_with($dataUri, 'data:image/')) {
            return;
        }

        $raw = base64_decode((string) preg_replace('#^data:image/\w+;base64,#', '', $dataUri), true);
        if (! is_string($raw) || $raw === '' || @getimagesizefromstring($raw) === false) {
            return;
        }

        $this->Image('@'.$raw, $x, $y, $width, $height, '', '', '', false, 300, '', false, false, 0, 'CM');
    }
}
