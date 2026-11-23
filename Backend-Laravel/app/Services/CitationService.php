<?php

namespace App\Services;

use App\Models\Record;

/**
 * Builds citations in APA 7, MLA 9, IEEE, Chicago (author-date) and Harvard style.
 *
 * Every word comes from the PDF itself: Record::citation_data holds the title, author names, year,
 * institution, degree and adviser exactly as the NLP service read them from the title page, with
 * the page they were printed on. This class only changes the FORMAT (order, punctuation, italics,
 * quotation marks, "Last, F." inversion). It never corrects, translates or invents a word, and it
 * never falls back to the record's own fields: a field that is not in the PDF is left out and
 * reported as "not found in PDF". A record without a PDF gets a message instead of a citation.
 */
class CitationService
{
    public const STYLES = [
        'apa' => 'APA 7',
        'mla' => 'MLA 9',
        'ieee' => 'IEEE',
        'chicago' => 'Chicago',
        'harvard' => 'Harvard',
    ];

    private const LABELS = [
        'title' => 'Title',
        'authors' => 'Authors',
        'year' => 'Year',
        'institution' => 'Institution',
        'degree' => 'Degree',
        'adviser' => 'Adviser',
    ];

    /**
     * @return array{available: bool, message: ?string, fields: array<int, array>, citations: array<string, array{text: string, html: string}>}
     */
    public function all(Record $record): array
    {
        if (! $record->hasFullCopy()) {
            return $this->unavailable('A PDF is needed to build a citation. Citations use only the text printed in the PDF, so ask a librarian to upload the full copy first.');
        }

        $data = $record->citation_data;

        if (empty($data)) {
            return $this->unavailable(match ($record->index_status) {
                'failed' => 'The PDF could not be read, so no citation can be built.',
                'basic' => 'The title page of this PDF is read when the NLP service is online. Ask the librarian to run the re-index, or try again later.',
                default => 'The PDF has not been read yet. Try again in a few minutes.',
            });
        }

        $parts = $this->parts($data);

        return [
            'available' => true,
            'message' => null,
            'fields' => $this->fields($data),
            'citations' => collect(array_keys(self::STYLES))
                ->mapWithKeys(fn (string $style) => [$style => $this->build($style, $parts)])
                ->all(),
        ];
    }

    private function unavailable(string $message): array
    {
        return ['available' => false, 'message' => $message, 'fields' => [], 'citations' => []];
    }

    /** What was found in the PDF, field by field, for the "not found in PDF" list. */
    private function fields(array $data): array
    {
        $out = [];

        foreach (self::LABELS as $key => $label) {
            $found = ! empty($data[$key]);
            $value = $key === 'authors'
                ? array_values(array_filter(array_map(fn ($a) => $a['value'] ?? null, $data['authors'] ?? [])))
                : ($data[$key]['value'] ?? null);

            $out[] = [
                'key' => $key,
                'label' => $label,
                'found' => $found && $value !== [] && $value !== null && $value !== '',
                'value' => $value,
                'page' => $key === 'authors' ? ($data['authors'][0]['page'] ?? null) : ($data[$key]['page'] ?? null),
            ];
        }

        return $out;
    }

    private function parts(array $data): array
    {
        return [
            'title' => $data['title']['value'] ?? null,
            'authors' => array_values(array_filter($data['authors'] ?? [], fn ($a) => ! empty($a['value']))),
            'year' => $data['year']['value'] ?? null,
            'institution' => $data['institution']['value'] ?? null,
            'degree' => $data['degree']['value'] ?? null,
        ];
    }

    /** @return array{text: string, html: string} */
    private function build(string $style, array $p): array
    {
        $t = $p['title'];

        // Each style is a list of segments; null segments are skipped, so missing fields leave no trace.
        // A segment is [plain text, html].
        $seg = fn (?string $plain, ?string $html = null) => $plain === null || $plain === '' ? null : [$plain, $html ?? e($plain)];
        $titleItalic = $t === null ? null : [$t, '<i>'.e($t).'</i>'];

        switch ($style) {
            case 'apa':
                $parts = [
                    $seg($this->authorsApa($p['authors']) ? $this->end($this->authorsApa($p['authors'])) : null),
                    $seg($p['year'] ? '('.$p['year'].').' : null),
                    $titleItalic ? [$this->end($titleItalic[0]), '<i>'.e($t).'</i>'.(preg_match('/[.?!]$/u', $t) ? '' : '.')] : null,
                    $seg($p['degree'] ? $this->end($p['degree']) : null),
                    $seg($p['institution'] ? $this->end($p['institution']) : null),
                ];
                break;

            case 'harvard':
                $parts = [
                    $seg($this->authorsHarvard($p['authors'])),
                    $seg($p['year'] ? '('.$p['year'].')' : null),
                    $titleItalic ? [$this->end($titleItalic[0]), '<i>'.e($t).'</i>'.(preg_match('/[.?!]$/u', $t) ? '' : '.')] : null,
                    $seg($p['degree'] ? $this->end($p['degree']) : null),
                    $seg($p['institution'] ? $this->end($p['institution']) : null),
                ];
                break;

            case 'mla':
                $tail = $this->join([$p['degree'], $p['institution'], $p['year']], ', ');
                $parts = [
                    $seg($this->authorsMla($p['authors']) ? $this->end($this->authorsMla($p['authors'])) : null),
                    $t === null ? null : $seg('“'.$t.(preg_match('/[.?!]$/u', $t) ? '' : '.').'”'),
                    $seg($tail ? $this->end($tail) : null),
                ];
                break;

            case 'chicago':
                $tail = $this->join([$p['degree'], $p['institution']], ', ');
                $parts = [
                    $seg($this->authorsChicago($p['authors']) ? $this->end($this->authorsChicago($p['authors'])) : null),
                    $seg($p['year'] ? $p['year'].'.' : null),
                    $t === null ? null : $seg('“'.$t.(preg_match('/[.?!]$/u', $t) ? '' : '.').'”'),
                    $seg($tail ? $this->end($tail) : null),
                ];
                break;

            default: // ieee
                $head = $this->authorsIeee($p['authors']);
                $tail = $this->join([$p['degree'], $p['institution'], $p['year']], ', ');
                $title = $t === null ? null : '“'.$t.(preg_match('/[?!]$/u', $t) ? '' : ',').'”';
                $parts = [
                    $seg($head ? $head.($t === null ? '' : ',') : null),
                    $seg($title),
                    $seg($tail ? $this->end($tail) : null),
                ];
        }

        $parts = array_values(array_filter($parts));

        return [
            'text' => implode(' ', array_column($parts, 0)),
            'html' => implode(' ', array_column($parts, 1)),
        ];
    }

    /** Adds a full stop unless the text already ends with one (or ? or !). */
    private function end(string $text): string
    {
        return preg_match('/[.?!]$/u', $text) ? $text : $text.'.';
    }

    private function join(array $items, string $glue): string
    {
        return implode($glue, array_filter($items, fn ($v) => $v !== null && $v !== ''));
    }

    /** "Glenda P." -> "G. P.": initials of the given names exactly as printed. */
    private function initials(string $given): string
    {
        $out = [];

        foreach (preg_split('/[\s]+/u', trim($given), -1, PREG_SPLIT_NO_EMPTY) as $name) {
            // Keep hyphenated names together: Jean-Paul -> J.-P.
            $out[] = implode('-', array_map(fn ($n) => mb_substr($n, 0, 1).'.', explode('-', rtrim($name, '.'))));
        }

        return implode(' ', $out);
    }

    private function inverted(array $a, bool $initials): string
    {
        $given = trim($a['given'] ?? '');
        $family = trim($a['family'] ?? $a['value']);

        if ($given === '') {
            return $family;
        }

        return $family.', '.($initials ? $this->initials($given) : $given);
    }

    private function direct(array $a, bool $initials): string
    {
        $given = trim($a['given'] ?? '');
        $family = trim($a['family'] ?? $a['value']);

        return $given === '' ? $family : ($initials ? $this->initials($given) : $given).' '.$family;
    }

    private function listWith(array $names, string $lastGlue): string
    {
        $count = count($names);

        if ($count <= 1) {
            return $names[0] ?? '';
        }

        return implode(', ', array_slice($names, 0, -1)).$lastGlue.$names[$count - 1];
    }

    private function authorsApa(array $authors): string
    {
        $names = array_map(fn ($a) => $this->inverted($a, true), $authors);

        return count($names) === 2 ? $names[0].', & '.$names[1] : $this->listWith($names, ', & ');
    }

    private function authorsHarvard(array $authors): string
    {
        $names = array_map(fn ($a) => $this->inverted($a, true), $authors);

        return $this->listWith($names, ' and ');
    }

    private function authorsMla(array $authors): string
    {
        if (count($authors) === 0) {
            return '';
        }

        if (count($authors) >= 3) {
            return $this->inverted($authors[0], false).', et al';
        }

        $names = [$this->inverted($authors[0], false)];

        foreach (array_slice($authors, 1) as $a) {
            $names[] = $this->direct($a, false);
        }

        return count($names) === 2 ? $names[0].', and '.$names[1] : $names[0];
    }

    private function authorsChicago(array $authors): string
    {
        if (count($authors) === 0) {
            return '';
        }

        $names = [$this->inverted($authors[0], false)];

        foreach (array_slice($authors, 1) as $a) {
            $names[] = $this->direct($a, false);
        }

        return count($names) === 2 ? $names[0].', and '.$names[1] : $this->listWith($names, ', and ');
    }

    private function authorsIeee(array $authors): string
    {
        if (count($authors) > 6) {
            return $this->direct($authors[0], true).' et al.';
        }

        $names = array_map(fn ($a) => $this->direct($a, true), $authors);

        return count($names) === 2 ? $names[0].' and '.$names[1] : $this->listWith($names, ', and ');
    }
}
