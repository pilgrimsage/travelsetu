<?php

namespace App\Services\Itineraries;

use App\Exports\SheetExport;
use App\Support\Images;
use App\Support\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns an itinerary document into PDF, Word or Excel.
 */
class ItineraryExporter
{
    public function pdf(array $document): string
    {
        $document['cover'] = Images::inline($document['cover_path']);
        $document['agency']['logo'] = Images::inline($document['agency']['logo_path']);
        foreach ($document['days'] as &$day) {
            $day['photo'] = Images::inline($day['photo_path']);
        }

        return Pdf::render('pdf.itinerary', ['doc' => $document, 'look' => Design::ALL[$document['design']] ?? Design::ALL['journal']]);
    }

    public function word(array $document): string
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Calibri');
        $word->setDefaultFontSize(11);
        $word->addTitleStyle(1, ['size' => 26, 'color' => '0B3B2F']);
        $word->addTitleStyle(2, ['size' => 15, 'bold' => true, 'color' => '0F5140'], ['spaceBefore' => 240, 'spaceAfter' => 80]);
        $word->addTitleStyle(3, ['size' => 12, 'bold' => true], ['spaceBefore' => 160]);

        $section = $word->addSection(['marginTop' => 1000, 'marginBottom' => 1000, 'marginLeft' => 1100, 'marginRight' => 1100]);
        $section->addText($this->clean($document['agency']['name']), ['color' => '79847E', 'size' => 10]);
        $section->addTitle($this->clean($document['title']), 1);
        $section->addText($this->clean("{$document['duration']}. {$document['route']}"));
        $this->picture($section, $document['cover_path']);
        $section->addText($this->clean(implode(' ', array_filter([$document['prepared_for'] ? "Prepared for {$document['prepared_for']}." : null, $document['travel_date'] ? "Travel date {$document['travel_date']}." : null, $document['people'] ? "{$document['people']}." : null]))));

        if ($document['sections']['overview']) {
            $section->addTitle('Trip overview', 2);
            $table = $section->addTable(['cellMargin' => 60]);
            foreach ($document['overview'] as $row) {
                $table->addRow();
                $table->addCell(2600)->addText($this->clean($row['label']), ['color' => '79847E']);
                $table->addCell(6400)->addText($this->clean($row['value']), ['bold' => true]);
            }
        }
        if ($document['sections']['days']) {
            $section->addTitle('Day by day', 2);
            foreach ($document['days'] as $day) {
                $section->addTitle($this->clean("Day {$day['number']}: {$day['title']}"), 3);
                if ($day['drive'] !== '') {
                    $section->addText($this->clean($day['drive']), ['italic' => true, 'color' => '79847E']);
                }
                $this->picture($section, $day['photo_path']);
                foreach ($day['lines'] as $line) {
                    $run = $section->addListItemRun();
                    if ($line['label']) {
                        $run->addText($this->clean($line['label'].': '), ['bold' => true]);
                    }
                    $run->addText($this->clean($line['text']));
                }
            }
        }
        if ($document['sections']['hotels'] && $document['hotels']['rows'] !== []) {
            $section->addTitle('Where you stay', 2);
            $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'DCE6E0', 'cellMargin' => 80]);
            $table->addRow();
            foreach (['Destination', 'Nights', ...$document['hotels']['columns']] as $heading) {
                $table->addCell(2200, ['bgColor' => 'EDF8F3'])->addText($this->clean($heading), ['bold' => true]);
            }
            foreach ($document['hotels']['rows'] as $row) {
                $table->addRow();
                foreach ([$row['town'], (string) $row['nights'], ...$row['cells']] as $cell) {
                    $table->addCell(2200)->addText($this->clean($cell));
                }
            }
        }
        $lists = [];
        if ($document['sections']['included']) {
            $lists += ['What is included' => $document['included'], 'What is not included' => $document['excluded']];
        }
        if ($document['sections']['price']) {
            $price = $document['price'];
            $lists['Your package'] = array_filter([
                "Per person: {$price['per_person']}".($price['was'] ? " (was {$price['was']})" : ''),
                $price['total'] ? "Total for {$price['people']}: {$price['total']}" : null,
                $price['valid_until'] ? "This price is valid until {$price['valid_until']}." : null,
            ]);
        }
        if ($document['sections']['notes']) {
            $lists['Important notes'] = $document['notes'];
        }
        foreach ($lists as $title => $items) {
            if ($items === []) {
                continue;
            }
            $section->addTitle($title, 2);
            foreach ($items as $item) {
                $section->addListItem($this->clean($item));
            }
        }
        $agency = $document['agency'];
        $section->addFooter()->addText($this->clean(implode(', ', array_filter([$agency['name'], $agency['phone'], $agency['email'], $agency['website']]))), ['size' => 9, 'color' => '79847E']);

        $path = tempnam(sys_get_temp_dir(), 'word');
        IOFactory::createWriter($word, 'Word2007')->save($path);
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    public function excel(array $document): string
    {
        $rows = [[$document['title']], ['Prepared for', $document['prepared_for']], ['Travel date', $document['travel_date']]];
        $bold = [1];
        $heading = function (array $row) use (&$rows, &$bold) {
            $rows[] = [];
            $rows[] = $row;
            $bold[] = count($rows);
        };

        foreach ($document['overview'] as $row) {
            $rows[] = [$row['label'], $row['value']];
        }
        $heading(['Day', 'Title', 'Drive', 'Details']);
        foreach ($document['days'] as $day) {
            $rows[] = ["Day {$day['number']}", $day['title'], $day['drive'], implode("\n", array_map(fn ($line) => ($line['label'] ? "{$line['label']}: " : '').$line['text'], $day['lines']))];
        }
        $heading(['Destination', 'Nights', ...$document['hotels']['columns']]);
        foreach ($document['hotels']['rows'] as $row) {
            $rows[] = [$row['town'], $row['nights'], ...$row['cells']];
        }
        foreach (['Included' => $document['included'], 'Not included' => $document['excluded'], 'Important notes' => $document['notes']] as $title => $items) {
            $heading([$title]);
            foreach ($items as $item) {
                $rows[] = [$item];
            }
        }
        $heading(['Per person', $document['price']['per_person']]);
        if ($document['price']['total']) {
            $rows[] = ["Total for {$document['price']['people']}", $document['price']['total']];
        }

        return Excel::raw(new SheetExport($rows, 'Itinerary', $bold), ExcelFormat::XLSX);
    }

    /** A download response in the format asked for. */
    public function download(array $document, string $format, bool $inline = false): Response
    {
        [$bytes, $type, $extension] = match ($format) {
            'word' => [$this->word($document), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx'],
            'excel' => [$this->excel($document), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsx'],
            default => [$this->pdf($document), 'application/pdf', 'pdf'],
        };
        $name = Str::slug(implode(' ', array_filter([$document['title'], str_starts_with((string) $document['prepared_for'], '{{') ? null : $document['prepared_for'], $document['ref']]))) ?: 'itinerary';

        return response($bytes, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment')."; filename=\"{$name}.{$extension}\"",
        ]);
    }

    private function picture(Section $section, ?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            $section->addImage((string) Storage::disk('public')->get($path), ['width' => Converter::cmToPoint(16)]);
        }
    }

    private function clean(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
