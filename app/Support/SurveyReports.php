<?php

namespace App\Support;

use App\Models\SurveyArchive;
use App\Models\SurveyQuestion;
use Carbon\CarbonInterface;

/**
 * SKM (IKM), SPKP (IPKP) and SPAK (IPAK) reports for a period (the current month unless
 * given) and optionally one survey edition, following the Permenpan RB
 * 14/2017 methodology, plus the respondent demographics.
 */
class SurveyReports
{
    private CarbonInterface $from;

    private CarbonInterface $to;

    public function __construct(?CarbonInterface $from = null, ?CarbonInterface $to = null, private ?int $editionId = null)
    {
        $this->from = $from ?? now()->startOfMonth();
        $this->to = $to ?? now()->endOfMonth();
    }

    public function skm(): array
    {
        return $this->getCurrentMonthSkmData();
    }

    public function spak(): array
    {
        return $this->getCurrentMonthSpakData();
    }

    /** Survei Persepsi Kualitas Pelayanan: same 1-4 method as SKM, own questions. */
    public function spkp(): array
    {
        return $this->ratedData('spkp');
    }

    /** The report of one rated survey part (skm, spkp or spak). */
    public function forType(string $type): array
    {
        return match ($type) {
            'spak' => $this->spak(),
            'spkp' => $this->spkp(),
            default => $this->skm(),
        };
    }

    /** Quarterly archives of one survey type, newest year first. */
    public function archives(string $type)
    {
        return SurveyArchive::where('type', $type)
            ->where('is_quarterly_archive', true)
            ->orderBy('year', 'desc')
            ->orderByRaw("CASE quarter WHEN 'Q1' THEN 1 WHEN 'Q2' THEN 2 WHEN 'Q3' THEN 3 WHEN 'Q4' THEN 4 END")
            ->get();
    }

    public function getCurrentMonthSkmData()
    {
        return $this->ratedData('skm');
    }

    private function ratedData(string $type): array
    {
        // Get the questions of this survey part
        $skmQuestions = SurveyQuestion::where('survey_type', $type)
            ->with('unsur')
            ->get();

        // Get current month's responses
        $currentResponses = \DB::table('survey_responses as sr')
            ->join('survey_answers as sa', 'sr.id', '=', 'sa.survey_response_id')
            ->join('survey_questions as sq', 'sa.survey_question_id', '=', 'sq.id')
            ->where('sq.survey_type', $type)
            ->whereBetween('sr.created_at', [$this->from, $this->to])
            ->when($this->editionId, fn ($q) => $q->where('sr.survey_edition_id', $this->editionId))
            ->select('sr.id as response_id', 'sr.created_at', 'sq.id as question_id', 'sq.question', 'sq.type', 'sq.category', 'sa.answer_text', 'sa.rating_value', 'sa.selected_option')
            ->get();

        // Calculate current month's results using Permenpan No. 14 2017 methodology
        $calculatedResults = $this->calculateSkmResultsPermenpan142017($currentResponses, $skmQuestions);

        // Aggregate demographic data for current month
        $demographics = $this->getSkmDemographicDataForCurrentMonth();

        return [
            'results' => $calculatedResults,
            'demographics' => $demographics,
            'responses_count' => $currentResponses->count()
        ];
    }

    public function calculateSkmResultsPermenpan142017($responses, $questions)
    {
        // Permenpan RB No. 14 Year 2017 methodology for calculating survey results
        $results = [
            'total_respondents' => $responses->pluck('response_id')->unique()->count(),
            'scores' => [],
            'average' => 0,
            'converted' => null,
            'percentage' => 0
        ];

        // Group responses by question ID
        $responsesByQuestion = $responses->groupBy('question_id');
        
        $totalScore = 0;
        $totalQuestions = 0;

        foreach ($questions as $question) {
            $questionResponses = $responsesByQuestion->get($question->id, collect());

            if ($questionResponses->isEmpty()) {
                continue;
            }

            // Calculate average score for each question
            $questionScores = $questionResponses->pluck('rating_value')
                ->filter(fn($score) => !is_null($score))
                ->values();

            if ($questionScores->isNotEmpty()) {
                $avgScore = $questionScores->avg() ?? 0;
                
                $results['scores'][] = [
                    'unsur' => $question->unsur?->name,
                    'question' => $question->question,
                    // NRR unsur (1-4) and its conversion (25-100)
                    'average_score' => round($avgScore, 2),
                    'converted_score' => round($avgScore * 25, 2),
                    'total_responses' => $questionScores->count()
                ];
                
                $totalScore += $avgScore;
                $totalQuestions++;
            }
        }

        if ($totalQuestions > 0) {
            // Nilai indeks (1-4): sum of NRR x 1/number of unsur; nilai konversi = indeks x 25 (25-100).
            $results['converted'] = round($totalScore / $totalQuestions * 25, 2);
            $results['average'] = round($totalScore / $totalQuestions, 2);
            
            // Convert to percentage based on 4-scale (minimum 1, maximum 4) according to Permenpan RB No. 14/2017
            // Range: (average - 1) / (4 - 1) * 100 = (average - 1) / 3 * 100
            $results['percentage'] = round((($results['average'] - 1) / 3) * 100, 2);
        } else {
            $results['average'] = 0;
            $results['percentage'] = 0;
        }

        return $results;
    }

    public function getSkmDemographicDataForCurrentMonth()
    {
        return $this->demographics();
    }

    public function getCurrentMonthSpakData()
    {
        // Get SPAK questions
        $spakQuestions = SurveyQuestion::where('survey_type', 'spak')
            ->with('unsur')
            ->get();

        // Get current month's responses
        $currentResponses = \DB::table('survey_responses as sr')
            ->join('survey_answers as sa', 'sr.id', '=', 'sa.survey_response_id')
            ->join('survey_questions as sq', 'sa.survey_question_id', '=', 'sq.id')
            ->where('sq.survey_type', 'spak')
            ->whereBetween('sr.created_at', [$this->from, $this->to])
            ->when($this->editionId, fn ($q) => $q->where('sr.survey_edition_id', $this->editionId))
            ->select('sr.id as response_id', 'sr.created_at', 'sq.id as question_id', 'sq.question', 'sq.type', 'sq.category', 'sa.answer_text', 'sa.rating_value', 'sa.selected_option')
            ->get();

        // Calculate current month's results using Permenpan No. 14 2017 methodology
        $calculatedResults = $this->calculateSpakResultsPermenpan142017($currentResponses, $spakQuestions);

        // Aggregate demographic data for current month
        $demographics = $this->getDemographicDataForCurrentMonth();

        return [
            'results' => $calculatedResults,
            'demographics' => $demographics,
            'responses_count' => $currentResponses->count()
        ];
    }

    public function calculateSpakResultsPermenpan142017($responses, $questions)
    {
        // Permenpan RB No. 14 Year 2017 methodology for calculating survey results
        $results = [
            'total_respondents' => $responses->pluck('response_id')->unique()->count(),
            'scores' => [],
            'average' => 0,
            'converted' => null,
            'percentage' => 0
        ];

        // Group responses by question ID
        $responsesByQuestion = $responses->groupBy('question_id');
        
        $totalScore = 0;
        $totalQuestions = 0;

        foreach ($questions as $question) {
            $questionResponses = $responsesByQuestion->get($question->id, collect());

            if ($questionResponses->isEmpty()) {
                continue;
            }

            // Calculate average score for each question
            $questionScores = $questionResponses->pluck('rating_value')
                ->filter(fn($score) => !is_null($score))
                ->values();

            if ($questionScores->isNotEmpty()) {
                $avgScore = $questionScores->avg() ?? 0;
                
                $results['scores'][] = [
                    'unsur' => $question->unsur?->name,
                    'question' => $question->question,
                    // NRR unsur (1-4) and its conversion (25-100)
                    'average_score' => round($avgScore, 2),
                    'converted_score' => round($avgScore * 25, 2),
                    'total_responses' => $questionScores->count()
                ];
                
                $totalScore += $avgScore;
                $totalQuestions++;
            }
        }

        if ($totalQuestions > 0) {
            // Nilai indeks (1-4): sum of NRR x 1/number of unsur; nilai konversi = indeks x 25 (25-100).
            $results['converted'] = round($totalScore / $totalQuestions * 25, 2);
            $results['average'] = round($totalScore / $totalQuestions, 2);
            
            // Convert to percentage based on 4-scale (minimum 1, maximum 4) according to Permenpan RB No. 14/2017
            // Range: (average - 1) / (4 - 1) * 100 = (average - 1) / 3 * 100
            $results['percentage'] = round((($results['average'] - 1) / 3) * 100, 2);
        } else {
            $results['average'] = 0;
            $results['percentage'] = 0;
        }

        return $results;
    }

    public function getDemographicDataForCurrentMonth()
    {
        return $this->demographics();
    }

    /**
     * Which demographic an identity question describes, or null for one
     * that is not a demographic (name, phone, e-mail, ticket number).
     * Only questions with answer options count (free text is no demographic).
     * "Jenis kelamin" is checked before "jenis layanan".
     */
    public static function demographicOf(string $question): ?string
    {
        $q = mb_strtolower($question);

        return match (true) {
            str_contains($q, 'tiket') || str_contains($q, 'nama') || str_contains($q, 'email') || str_contains($q, 'telepon') => null,
            str_contains($q, 'kelamin') || str_contains($q, 'gender') => 'genders',
            str_contains($q, 'usia') || str_contains($q, 'umur') || preg_match('/\bage\b/', $q) === 1 => 'age_groups',
            str_contains($q, 'pendidikan') || str_contains($q, 'education') => 'education_levels',
            str_contains($q, 'pekerjaan') || str_contains($q, 'profesi') || str_contains($q, 'job') => 'job_types',
            str_contains($q, 'layanan') || str_contains($q, 'pelayanan') => 'service_types',
            default => null,
        };
    }

    /**
     * Respondents per answer for each demographic (usia, jenis kelamin,
     * pendidikan, pekerjaan, jenis layanan), counted from the identity
     * questions in the period, in the order of each question's options.
     *
     * @return array<string, array<string, int>>
     */
    public function demographics(): array
    {
        $groups = array_fill_keys(array_keys(SurveyReportData::DEMOGRAPHICS), []);

        $questions = SurveyQuestion::where('type', 'identity')->get(['id', 'question', 'options'])
            ->mapWithKeys(fn (SurveyQuestion $q) => [$q->id => ['group' => self::demographicOf($q->question), 'options' => (array) $q->options]])
            ->filter(fn (array $q) => $q['group'] !== null && $q['options'] !== []);

        if ($questions->isEmpty()) {
            return $groups;
        }

        $answers = \DB::table('survey_responses as sr')
            ->join('survey_answers as sa', 'sr.id', '=', 'sa.survey_response_id')
            ->whereIn('sa.survey_question_id', $questions->keys())
            ->whereBetween('sr.created_at', [$this->from, $this->to])
            ->when($this->editionId, fn ($q) => $q->where('sr.survey_edition_id', $this->editionId))
            ->selectRaw('sa.survey_question_id as question_id, coalesce(sa.selected_option, sa.answer_text) as value, count(distinct sr.id) as total')
            ->groupBy('sa.survey_question_id', 'value')
            ->get();

        foreach ($answers as $row) {
            $value = trim((string) $row->value);
            if ($value === '') {
                continue;
            }
            $group = $questions[$row->question_id]['group'];
            $groups[$group][$value] = ($groups[$group][$value] ?? 0) + (int) $row->total;
        }

        // Listed in the order the respondent saw the options; other answers after them.
        foreach ($questions->groupBy('group') as $group => $qs) {
            $order = $qs->flatMap(fn (array $q) => $q['options'])->unique()->values()->flip();
            uksort($groups[$group], fn ($a, $b) => [$order[$a] ?? PHP_INT_MAX, $a] <=> [$order[$b] ?? PHP_INT_MAX, $b]);
        }

        return $groups;
    }
}
