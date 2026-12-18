<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A small PDF 1.4 writer for Lumora's own documents (receipts, data-export
 * summaries): A4 pages, Helvetica / Helvetica-Bold text, lines and filled
 * rectangles, with automatic page breaks. No external library, no fonts to
 * ship, and nothing from the request is ever interpreted as PDF syntax.
 */
final class SimplePdf
{
    public const WIDTH = 595.28;

    public const HEIGHT = 841.89;

    private const MARGIN = 50.0;

    /** @var list<string> */
    private array $pages = [];

    private string $current = '';

    private float $y;

    public function __construct(private readonly string $title = 'Lumora')
    {
        $this->newPage();
    }

    public function newPage(): self
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }
        $this->current = '';
        $this->y = self::HEIGHT - self::MARGIN;

        return $this;
    }

    /** Writes a line of text at the cursor and moves down. Long text wraps. */
    public function text(string $text, float $size = 10, bool $bold = false, float $x = self::MARGIN, ?string $rgb = null): self
    {
        $maxChars = (int) floor((self::WIDTH - $x - self::MARGIN) / ($size * 0.5));
        foreach ($this->wrap($text, max(10, $maxChars)) as $line) {
            $this->ensureSpace($size * 1.5);
            $this->at($x, $this->y - $size, $line, $size, $bold, $rgb);
            $this->y -= $size * 1.45;
        }

        return $this;
    }

    /** Text at an exact position on the current line (does not move the cursor). */
    public function at(float $x, float $y, string $text, float $size = 10, bool $bold = false, ?string $rgb = null): self
    {
        $font = $bold ? 'F2' : 'F1';
        $colour = $rgb !== null ? $this->rgb($rgb).' rg ' : '0.15 0.15 0.2 rg ';
        $this->current .= sprintf("BT %s/%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $colour, $font, $size, $x, $y, $this->escape($text));

        return $this;
    }

    /**
     * A row of columns: each is [x, text, bold?, alignRightAt?].
     *
     * @param  list<array{0: float|int, 1: string, 2?: bool, 3?: float|int|null}>  $columns
     */
    public function row(array $columns, float $size = 10): self
    {
        $this->ensureSpace($size * 1.8);
        foreach ($columns as $column) {
            [$x, $text] = $column;
            $bold = (bool) ($column[2] ?? false);
            $right = $column[3] ?? null;
            if ($right !== null) {
                $x = (float) $right - $this->textWidth((string) $text, $size);
            }
            $this->at((float) $x, $this->y - $size, (string) $text, $size, $bold);
        }
        $this->y -= $size * 1.8;

        return $this;
    }

    public function rule(float $thickness = 0.5, string $rgb = 'DDDDE5'): self
    {
        $this->ensureSpace(10);
        $this->current .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $this->rgb($rgb), $thickness, self::MARGIN, $this->y - 4, self::WIDTH - self::MARGIN, $this->y - 4);
        $this->y -= 12;

        return $this;
    }

    /** A filled band across the page (for a header). */
    public function band(float $height, string $rgb): self
    {
        $this->current .= sprintf("%s rg 0 %.2F %.2F %.2F re f\n", $this->rgb($rgb), self::HEIGHT - $height, self::WIDTH, $height);

        return $this;
    }

    public function space(float $points): self
    {
        $this->y -= $points;

        return $this;
    }

    public function cursor(): float
    {
        return $this->y;
    }

    public function moveTo(float $y): self
    {
        $this->y = $y;

        return $this;
    }

    public function output(): string
    {
        $pages = [...$this->pages, $this->current];
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $next = 5;
        $pageObjects = [];
        foreach ($pages as $content) {
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = "{$pageId} 0 R";
            $pageObjects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::WIDTH, self::HEIGHT, $contentId);
            $pageObjects[$contentId] = '<< /Length '.strlen($content)." >>\nstream\n{$content}endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects += $pageObjects;
        $infoId = $next;
        $objects[$infoId] = '<< /Title ('.$this->escape($this->title).') /Producer (Lumora) >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer
<< /Size '.(count($objects) + 1)." /Root 1 0 R /Info {$infoId} 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** Approximate Helvetica width (good enough to right-align money). */
    public function textWidth(string $text, float $size): float
    {
        $width = 0.0;
        foreach (mb_str_split($text) as $char) {
            $width += match (true) {
                ctype_digit($char) => 0.556,
                in_array($char, ['.', ',', ' ', ':', 'i', 'l', 'I', 'j', '|', '\''], true) => 0.278,
                ctype_upper($char) => 0.667,
                default => 0.5,
            };
        }

        return $width * $size;
    }

    private function ensureSpace(float $needed): void
    {
        if ($this->y - $needed < self::MARGIN) {
            $this->newPage();
        }
    }

    /** @return list<string> */
    private function wrap(string $text, int $maxChars): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [''] as $paragraph) {
            $lines = [...$lines, ...explode("\n", wordwrap($paragraph, $maxChars, "\n", true))];
        }

        return $lines;
    }

    private function escape(string $text): string
    {
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $encoded = $encoded === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '' : $encoded;
        $encoded = preg_replace('/[\x00-\x1F]/', ' ', $encoded) ?? '';

        return strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');

        return sprintf('%.3F %.3F %.3F', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }
}
