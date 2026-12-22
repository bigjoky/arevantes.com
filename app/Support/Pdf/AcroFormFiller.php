<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * Rellena los campos de un impreso PDF añadiendo una actualización incremental:
 * el original queda intacto y los campos siguen siendo editables.
 *
 * Solo admite las plantillas de `resources/forms`: tabla xref clásica, objetos
 * sin comprimir y un único control por campo.
 */
class AcroFormFiller
{
    private const PADDING = 2.0;

    private const MULTILINE = 4096;

    private const MIN_FONT_SIZE = 5.0;

    /** Anchos de Helvetica (códigos 32 a 126), que los PDF no incluyen por ser una fuente estándar. */
    private const HELVETICA_WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556,
        556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556,
        556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    private string $pdf;

    /** @var array<int, int> */
    private array $offsets = [];

    /** @var array<string, int> */
    private array $fields = [];

    private int $startXref;

    private string $trailer;

    private int $nextObject;

    private string $fontReference;

    /** @var array<int, int> */
    private array $widths;

    public function __construct(string $path)
    {
        $pdf = file_get_contents($path);
        if ($pdf === false || ! preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf, $start)) {
            throw new RuntimeException('Invalid PDF form template.');
        }
        $this->pdf = $pdf;
        $this->startXref = (int) $start[1];
        $this->readCrossReferences();
        $this->readFont();
        $this->readFields();
    }

    /** @return list<string> */
    public function fieldNames(): array
    {
        return array_keys($this->fields);
    }

    /** @param array<string, string|bool|null> $values */
    public function fill(array $values): string
    {
        $objects = [];
        foreach ($values as $name => $value) {
            if ($value === null || $value === '' || $value === false) {
                continue;
            }
            if (! isset($this->fields[$name])) {
                throw new RuntimeException('Unknown PDF form field: '.$name);
            }
            $number = $this->fields[$name];
            $body = $this->object($number);
            if ($value === true) {
                $objects[$number] = $this->checked($body, $name);

                continue;
            }
            $appearance = $this->nextObject++;
            $objects[$appearance] = $this->appearance($body, (string) $value);
            $body = preg_replace('/\/AP <<\s*\/N \d+ 0 R\s*>>\s*/', '', $body);
            $objects[$number] = $this->append($body, '/V <FEFF'.strtoupper(bin2hex(mb_convert_encoding((string) $value, 'UTF-16BE', 'UTF-8'))).">\n/AP << /N {$appearance} 0 R >>");
        }

        return $objects === [] ? $this->pdf : $this->write($objects);
    }

    private function readCrossReferences(): void
    {
        $position = $this->startXref;
        if (substr($this->pdf, $position, 4) !== 'xref') {
            throw new RuntimeException('The PDF form template needs a classic cross-reference table.');
        }
        $end = strpos($this->pdf, 'trailer', $position);
        $number = 0;
        foreach (preg_split('/\R/', substr($this->pdf, $position + 4, $end - $position - 4)) as $line) {
            if (preg_match('/^(\d{10}) \d{5} ([nf])/', $line, $entry)) {
                if ($entry[2] === 'n') {
                    $this->offsets[$number] = (int) $entry[1];
                }
                $number++;
            } elseif (preg_match('/^(\d+) \d+\s*$/', $line, $section)) {
                $number = (int) $section[1];
            }
        }
        $this->trailer = substr($this->pdf, $end, strrpos($this->pdf, 'startxref') - $end);
        preg_match('/\/Size (\d+)/', $this->trailer, $size);
        $this->nextObject = (int) $size[1];
    }

    private function readFont(): void
    {
        if (preg_match('/\/Verdana (\d+) 0 R/', $this->pdf, $font)
            && preg_match('/\/Widths \[([\d\s]+)\]/', $this->object((int) $font[1]), $widths)) {
            $this->widths = array_map(intval(...), preg_split('/\s+/', trim($widths[1])));
        } elseif (preg_match('/\/Helv (\d+) 0 R/', $this->pdf, $font)) {
            $this->widths = array_combine(range(32, 126), self::HELVETICA_WIDTHS);
        } else {
            throw new RuntimeException('The PDF form template has no usable font.');
        }
        $this->fontReference = $font[1].' 0 R';
    }

    private function readFields(): void
    {
        if (! preg_match('/\/Fields \[([\dR\s]+)\]/', $this->pdf, $list) && preg_match('/\/Fields (\d+) 0 R/', $this->pdf, $reference)) {
            $list = [1 => $this->object((int) $reference[1])];
        }
        preg_match_all('/(\d+) 0 R/', $list[1] ?? '', $references);
        foreach ($references[1] as $number) {
            if (preg_match('/\/T \(([^)]*)\)/', $this->object((int) $number), $name)) {
                $this->fields[mb_convert_encoding($name[1], 'UTF-8', 'Windows-1252')] = (int) $number;
            }
        }
    }

    private function object(int $number): string
    {
        $offset = $this->offsets[$number] ?? throw new RuntimeException('Missing PDF object '.$number);
        $start = strpos($this->pdf, 'obj', $offset) + 3;

        return trim(substr($this->pdf, $start, strpos($this->pdf, 'endobj', $start) - $start));
    }

    private function checked(string $body, string $name): string
    {
        if (! preg_match('/\/N <<(.*?)>>/s', $body, $states)
            || ! preg_match('/\/(?!Off\b)([^\s\/]+) \d+ 0 R/', $states[1], $on)) {
            throw new RuntimeException('The PDF field is not a checkbox: '.$name);
        }

        return $this->append(preg_replace('/\/AS \/\S+\s*/', '', $body), "/V /{$on[1]}\n/AS /{$on[1]}");
    }

    private function append(string $dictionary, string $entries): string
    {
        return substr($dictionary, 0, strrpos($dictionary, '>>')).$entries."\n>>";
    }

    private function appearance(string $body, string $value): string
    {
        preg_match('/\/Rect \[ ([\d.]+) ([\d.]+) ([\d.]+) ([\d.]+) \]/', $body, $rect);
        preg_match('/\/\w+\s+([\d.]+) Tf/', $body, $font);
        preg_match('/\/BG \[ ([\d.]+) ([\d.]+) ([\d.]+) \]/', $body, $background);
        preg_match('/\/Ff (\d+)/', $body, $flags);
        $width = (float) $rect[3] - (float) $rect[1];
        $height = (float) $rect[4] - (float) $rect[2];
        $multiline = ((int) ($flags[1] ?? 0) & self::MULTILINE) !== 0;
        $available = $width - 2 * self::PADDING;
        $text = mb_convert_encoding(str_replace("\r", '', $value), 'Windows-1252', 'UTF-8');

        // Reduce la letra hasta que el texto quepa en el recuadro del impreso.
        // El tamaño 0 significa «automático» en un formulario PDF.
        for ($size = (float) ($font[1] ?? 8) ?: min(10.0, round($height * 0.6)); ; $size -= 0.5) {
            $lines = $multiline ? $this->wrap($text, $size, $available) : [str_replace("\n", ' ', $text)];
            $fits = $multiline
                ? count($lines) * $size * 1.2 + 2 * self::PADDING <= $height
                : $this->width($lines[0], $size) <= $available;
            if ($fits || $size <= self::MIN_FONT_SIZE) {
                break;
            }
        }

        $fill = $background ? sprintf("q\n%s %s %s rg\n0 0 %.2F %.2F re f\nQ\n", $background[1], $background[2], $background[3], $width, $height) : '';
        $leading = $size * 1.2;
        $y = $multiline ? $height - self::PADDING - $size : ($height - $size) / 2 + $size * 0.2;
        $content = $fill.sprintf("/Tx BMC\nq\n0 0 %.2F %.2F re W n\nBT\n/F0 %.1F Tf 0 g\n%.2F TL\n%.2F %.2F Td\n", $width, $height, $size, $leading, self::PADDING, $y);
        foreach ($lines as $index => $line) {
            $content .= ($index ? 'T* ' : '').'('.strtr($line, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).") Tj\n";
        }
        $content .= "ET\nQ\nEMC";

        return sprintf("<< /Type /XObject /Subtype /Form /BBox [0 0 %.2F %.2F] /Resources << /Font << /F0 %s >> >> /Length %d >>\nstream\n%s\nendstream", $width, $height, $this->fontReference, strlen($content), $content);
    }

    /** @return list<string> */
    private function wrap(string $text, float $size, float $available): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $line = '';
            foreach (explode(' ', $paragraph) as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && $this->width($candidate, $size) > $available) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }

    private function width(string $text, float $size): float
    {
        return array_sum(array_map(fn (int $byte) => $this->widths[$byte] ?? 722, array_values(unpack('C*', $text) ?: []))) * $size / 1000;
    }

    /** @param array<int, string> $objects */
    private function write(array $objects): string
    {
        ksort($objects);
        $output = rtrim($this->pdf)."\n";
        $table = "xref\n";
        foreach ($objects as $number => $body) {
            $table .= sprintf("%d 1\n%010d 00000 n \n", $number, strlen($output));
            $output .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($output);
        $trailer = preg_replace('/\/Size \d+/', '/Size '.$this->nextObject."\n/Prev ".$this->startXref, trim($this->trailer), 1);

        return $output.$table.$trailer."\nstartxref\n{$xref}\n%%EOF\n";
    }
}
