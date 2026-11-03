<?php

namespace App\Services;

use App\Models\Record;

/**
 * Builds citations for a record in APA, MLA, ACM and IEEE style.
 * A record has one author (its owner) and a year (the year it was added).
 * Each style returns plain text and an HTML version with the title in italics.
 */
class CitationService
{
    /** @return array<string, array{text: string, html: string}> */
    public function all(Record $record): array
    {
        $record->loadMissing('author');

        return [
            'apa' => $this->build($record, 'apa'),
            'mla' => $this->build($record, 'mla'),
            'acm' => $this->build($record, 'acm'),
            'ieee' => $this->build($record, 'ieee'),
        ];
    }

    private function build(Record $r, string $style): array
    {
        $name = trim($r->author?->name ?? 'Unknown author');
        $parts = preg_split('/\s+/', $name);
        $last = array_pop($parts);
        $initials = implode(' ', array_map(fn ($p) => mb_substr($p, 0, 1).'.', $parts));
        $year = $r->created_at?->year ?? now()->year;
        $title = rtrim($r->title, '.');
        $inst = config('librolink.institution');

        [$a, $b] = match ($style) {
            'apa' => ["{$last}, {$initials} ({$year}). ", ". Unpublished manuscript. {$inst}."],
            'mla' => ["{$last}, ".implode(' ', $parts).". \"", ".\" {$inst}, {$year}."],
            'acm' => [trim("{$name}. {$year}. "), ". {$inst}."],
            default => [trim("{$initials} {$last}, \""), ",\" {$inst}, {$year}."],
        };

        if ($style === 'apa' || $style === 'acm') {
            return [
                'text' => $a.$title.$b,
                'html' => e($a).'<i>'.e($title).'</i>'.e($b),
            ];
        }

        return ['text' => $a.$title.$b, 'html' => e($a.$title.$b)];
    }
}
