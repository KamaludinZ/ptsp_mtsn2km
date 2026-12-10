<?php

namespace App\Support;

use App\Filament\Pages\Reports\SurveyReport;
use App\Models\Survey;
use App\Models\SurveyEdition;

/**
 * One survey report (SKM → IKM, SPKP → IPKP or SPAK → IPAK) for a period and edition,
 * as shown on the report page, returned by the API and printed to PDF.
 */
class SurveyReportData
{
    public const DEMOGRAPHICS = [
        'age_groups' => 'Usia',
        'genders' => 'Jenis kelamin',
        'education_levels' => 'Pendidikan',
        'job_types' => 'Pekerjaan',
        'service_types' => 'Jenis layanan',
    ];

    public static function build(string $type, string $period = 'month', ?int $editionId = null): array
    {
        [$from, $to] = SurveyReport::rangeFor($period);
        $reports = new SurveyReports($from, $to, $editionId);
        $type = array_key_exists($type, Survey::RATED) ? $type : 'skm';
        $report = $reports->forType($type);
        $results = $report['results'];
        // Nilai konversi (25-100) from the unrounded nilai indeks (1-4).
        $index = $results['converted'] ?? ($results['average'] ? round($results['average'] * 25, 2) : null);

        return [
            'type' => $type,
            'label' => Survey::RATED[$type]['index'],
            'title' => Survey::RATED[$type]['title'],
            'from' => $from,
            'to' => $to,
            'edition' => $editionId ? SurveyEdition::find($editionId)?->name : null,
            // Permenpan RB 14/2017: nilai indeks (1-4) and nilai konversi (25-100)
            'index' => $index,
            'index_value' => $index !== null ? round($index / 25, 3) : null,
            'grade' => ServiceMetrics::grade($index),
            'average' => $results['average'],
            'respondents' => $results['total_respondents'] ?? 0,
            'answers' => $report['responses_count'] ?? 0,
            'scores' => $results['scores'] ?? [],
            'demographics' => $report['demographics'] ?? [],
        ];
    }
}
