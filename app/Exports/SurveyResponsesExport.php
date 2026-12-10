<?php

namespace App\Exports;

use App\Models\SurveyResponse;
use App\Models\SurveyQuestion;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SurveyResponsesExport implements WithMultipleSheets
{
    protected $startDate;
    protected $endDate;
    protected $editionId;

    public function __construct($startDate = null, $endDate = null, $editionId = null)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->editionId = $editionId;
    }

    public function sheets(): array
    {
        $sheets = [];

        // Sheet 1: Summary
        $sheets[] = new SurveySummarySheet($this->startDate, $this->endDate, $this->editionId);

        // Sheet 2: Nilai per unsur (indeks 1-4 and konversi 25-100)
        $sheets[] = new UnsurScoresSheet($this->startDate, $this->endDate, $this->editionId);

        // Sheet 3: Identity Responses
        $sheets[] = new IdentityResponsesSheet($this->startDate, $this->endDate, $this->editionId);

        // Sheet 3: SKM Responses
        $sheets[] = new SKMResponsesSheet($this->startDate, $this->endDate, $this->editionId);

        // Sheet 4: SPKP Responses (own questions, kept apart from SKM)
        $sheets[] = new SPKPResponsesSheet($this->startDate, $this->endDate, $this->editionId);

        // Sheet 5: SPAK Responses
        $sheets[] = new SPAKResponsesSheet($this->startDate, $this->endDate, $this->editionId);

        return $sheets;
    }
}

// Summary Sheet: Nilai Indeks (1-4) and Nilai Konversi (25-100) of each survey, Permenpan RB 14/2017
class SurveySummarySheet implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    protected $startDate;
    protected $endDate;
    protected $editionId;

    /** Row numbers of the section headings, for styling. */
    private array $headingRows = [];

    public function __construct($startDate, $endDate, $editionId)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->editionId = $editionId;
    }

    /** The same period and edition as the report page. */
    public static function reports($startDate, $endDate, $editionId): \App\Support\SurveyReports
    {
        return new \App\Support\SurveyReports(
            $startDate ? \Illuminate\Support\Carbon::parse($startDate)->startOfDay() : \Illuminate\Support\Carbon::create(2000),
            $endDate ? \Illuminate\Support\Carbon::parse($endDate)->endOfDay() : now()->endOfDay(),
            $editionId ? (int) $editionId : null,
        );
    }

    public function collection()
    {
        $reports = self::reports($this->startDate, $this->endDate, $this->editionId);
        $respondents = SurveyResponse::query()
            ->when($this->editionId, fn ($q) => $q->where('survey_edition_id', $this->editionId))
            ->when($this->startDate, fn ($q) => $q->whereDate('created_at', '>=', $this->startDate))
            ->when($this->endDate, fn ($q) => $q->whereDate('created_at', '<=', $this->endDate))
            ->count();

        $rows = [
            ['Metrik', 'Nilai'],
            ['Total Responden', $respondents],
            ['', ''],
        ];

        foreach (\App\Models\Survey::RATED as $type => $info) {
            $results = $reports->forType($type)['results'];
            $converted = $results['converted'] ?? null;
            $this->headingRows[] = count($rows) + 2; // +1 heading row, +1 one-based
            $rows[] = [mb_strtoupper($info['title']), ''];
            $rows[] = ["Nilai Indeks {$info['index']} (1-4)", $converted !== null ? number_format($converted / 25, 3, ',', '.') : '-'];
            $rows[] = ["Nilai Konversi {$info['index']} (25-100)", $converted !== null ? number_format($converted, 2, ',', '.') : '-'];
            $rows[] = ['Mutu Pelayanan', \App\Support\ServiceMetrics::grade($converted) ?? 'Belum ada data'];
            $rows[] = ['Responden', $results['total_respondents'] ?? 0];
            $rows[] = ['', ''];
        }

        $this->headingRows[] = count($rows) + 2;
        $rows[] = ['Periode Data', ''];
        $rows[] = ['Tanggal Mulai', $this->startDate ?? 'Semua'];
        $rows[] = ['Tanggal Akhir', $this->endDate ?? 'Semua'];
        $rows[] = ['Metode', 'Permenpan RB No. 14 Tahun 2017: indeks = Σ (NRR per unsur × 1/jumlah unsur), konversi = indeks × 25'];
        $rows[] = ['Tanggal Export', \App\Support\Formats::date(now()) . ' ' . now()->format('H:i:s')];

        return collect($rows);
    }

    public function headings(): array
    {
        return ['RINGKASAN HASIL SURVEY', ''];
    }

    public function title(): string
    {
        return 'Ringkasan';
    }

    public function styles(Worksheet $sheet)
    {
        $styles = [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['bold' => true]],
        ];
        foreach ($this->headingRows as $row) {
            $styles[$row] = ['font' => ['bold' => true, 'color' => ['rgb' => '047857']]];
        }

        return $styles;
    }
}

// Per-unsur Sheet: NRR (Nilai Indeks 1-4) and Nilai Konversi (25-100) of every question
class UnsurScoresSheet implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(protected $startDate, protected $endDate, protected $editionId)
    {
    }

    public function collection()
    {
        $reports = SurveySummarySheet::reports($this->startDate, $this->endDate, $this->editionId);
        $rows = collect();

        foreach (\App\Models\Survey::RATED as $type => $info) {
            $results = $reports->forType($type)['results'];
            foreach ($results['scores'] ?? [] as $i => $score) {
                $rows->push([$info['short'], $i + 1, $score['unsur'] ?? '-', $score['question'], $score['total_responses'],
                    number_format($score['average_score'], 2, ',', '.'), number_format($score['converted_score'] ?? $score['average_score'] * 25, 2, ',', '.')]);
            }
            if (($results['converted'] ?? null) !== null) {
                $rows->push([$info['short'], '', 'TOTAL ' . $info['index'], '', $results['total_respondents'] ?? 0,
                    number_format($results['converted'] / 25, 3, ',', '.'), number_format($results['converted'], 2, ',', '.')]);
            }
        }

        return $rows;
    }

    public function headings(): array
    {
        return ['Survei', 'No', 'Unsur', 'Pertanyaan', 'Responden', 'Nilai Indeks (1-4)', 'Nilai Konversi (25-100)'];
    }

    public function title(): string
    {
        return 'Nilai per Unsur';
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}

// Identity Responses Sheet
class IdentityResponsesSheet implements FromCollection, WithHeadings, WithMapping, WithTitle, ShouldAutoSize, WithStyles
{
    protected $startDate;
    protected $endDate;
    protected $editionId;

    public function __construct($startDate, $endDate, $editionId)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->editionId = $editionId;
    }

    public function collection()
    {
        $query = SurveyResponse::query();

        if ($this->editionId) {
            $query->where('survey_edition_id', $this->editionId);
        }
        if ($this->startDate) {
            $query->whereDate('completed_at', '>=', $this->startDate);
        }
        if ($this->endDate) {
            $query->whereDate('completed_at', '<=', $this->endDate);
        }

        return $query->with(['answers.question' => function ($query) {
            $query->where('type', 'identity')->orderBy('order');
        }])->get();
    }

    public function headings(): array
    {
        $identityQuestions = SurveyQuestion::where('type', 'identity')
            ->orderBy('order')
            ->pluck('question')
            ->toArray();

        return array_merge(['No', 'Tanggal Mengisi', 'IP Address'], $identityQuestions);
    }

    public function map($response): array
    {
        $row = [
            $response->id,
            $response->completed_at->format('d/m/Y H:i'),
            $response->ip_address ?? '-',
        ];

        $identityAnswers = $response->answers->filter(function ($answer) {
            return $answer->question && $answer->question->type === 'identity';
        })->sortBy('question.order');

        foreach ($identityAnswers as $answer) {
            $row[] = $answer->selected_option ?? $answer->answer_text ?? '-';
        }

        return $row;
    }

    public function title(): string
    {
        return 'Data Identitas';
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '3B82F6']]],
        ];
    }
}

// SKM Responses Sheet
class SKMResponsesSheet implements FromCollection, WithHeadings, WithMapping, WithTitle, ShouldAutoSize, WithStyles
{
    protected $startDate;
    protected $endDate;
    protected $editionId;

    public function __construct($startDate, $endDate, $editionId)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->editionId = $editionId;
    }

    public function collection()
    {
        $query = SurveyResponse::query();

        if ($this->editionId) {
            $query->where('survey_edition_id', $this->editionId);
        }
        if ($this->startDate) {
            $query->whereDate('completed_at', '>=', $this->startDate);
        }
        if ($this->endDate) {
            $query->whereDate('completed_at', '<=', $this->endDate);
        }

        return $query->with(['answers.question' => function ($query) {
            $query->where('type', 'skm')->orderBy('order');
        }])->get();
    }

    public function headings(): array
    {
        $skmQuestions = SurveyQuestion::where('type', 'skm')
            ->orderBy('order')
            ->pluck('question')
            ->toArray();

        return array_merge(['No', 'Tanggal'], $skmQuestions);
    }

    public function map($response): array
    {
        $row = [
            $response->id,
            $response->completed_at->format('d/m/Y H:i'),
        ];

        $skmAnswers = $response->answers->filter(function ($answer) {
            return $answer->question && $answer->question->type === 'skm';
        })->sortBy('question.order');

        foreach ($skmAnswers as $answer) {
            $row[] = $answer->selected_option ?? '-';
        }

        return $row;
    }

    public function title(): string
    {
        return 'Data SKM';
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '10B981']]],
        ];
    }
}

// SPAK Responses Sheet
class SPAKResponsesSheet implements FromCollection, WithHeadings, WithMapping, WithTitle, ShouldAutoSize, WithStyles
{
    protected $startDate;
    protected $endDate;
    protected $editionId;

    /** survey_questions.type shown on this sheet */
    protected string $type = 'spak';

    public function __construct($startDate, $endDate, $editionId)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->editionId = $editionId;
    }

    public function collection()
    {
        $query = SurveyResponse::query();

        if ($this->editionId) {
            $query->where('survey_edition_id', $this->editionId);
        }
        if ($this->startDate) {
            $query->whereDate('completed_at', '>=', $this->startDate);
        }
        if ($this->endDate) {
            $query->whereDate('completed_at', '<=', $this->endDate);
        }

        return $query->with(['answers.question' => function ($query) {
            $query->where('type', $this->type)->orderBy('order');
        }])->get();
    }

    public function headings(): array
    {
        $spakQuestions = SurveyQuestion::where('type', $this->type)
            ->orderBy('order')
            ->pluck('question')
            ->toArray();

        return array_merge(['No', 'Tanggal'], $spakQuestions);
    }

    public function map($response): array
    {
        $row = [
            $response->id,
            $response->completed_at->format('d/m/Y H:i'),
        ];

        $spakAnswers = $response->answers->filter(function ($answer) {
            return $answer->question && $answer->question->type === $this->type;
        })->sortBy('question.order');

        foreach ($spakAnswers as $answer) {
            $row[] = $answer->selected_option ?? '-';
        }

        return $row;
    }

    public function title(): string
    {
        return 'Data SPAK';
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FBBF24']]],
        ];
    }
}

// SPKP Responses Sheet: same layout as SPAK, own questions
class SPKPResponsesSheet extends SPAKResponsesSheet
{
    protected string $type = 'spkp';

    public function title(): string
    {
        return 'Data SPKP';
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '3B82F6']]],
        ];
    }
}
