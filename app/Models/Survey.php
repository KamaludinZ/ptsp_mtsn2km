<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Survey extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'type',
        'is_active',
        'start_date',
        'end_date'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    // Relationship with survey questions (matched by survey type, since
    // survey_questions is shared across surveys of the same type rather
    // than owned by a single survey via foreign key).
    public function questions()
    {
        return $this->hasMany(SurveyQuestion::class, 'survey_type', 'type');
    }

    // Relationship with survey responses
    public function responses()
    {
        return $this->hasMany(SurveyResponse::class);
    }

    // Constants for survey types
    const TYPE_SKM = 'skm';  // Survei Kepuasan Masyarakat
    const TYPE_SPKP = 'spkp'; // Survei Persepsi Kualitas Pelayanan
    const TYPE_SPAK = 'spak'; // Survei Persepsi Anti Korupsi
    const TYPE_OTHER = 'other';

    /**
     * The rated parts of the public survey, in the order respondents fill
     * them in. Each has its own questions (survey_questions.type), so its
     * answers are kept and reported apart from the others.
     */
    public const RATED = [
        'skm' => ['short' => 'SKM', 'index' => 'IKM', 'title' => 'Survei Kepuasan Masyarakat (SKM)'],
        'spkp' => ['short' => 'SPKP', 'index' => 'IPKP', 'title' => 'Survei Persepsi Kualitas Pelayanan (SPKP)'],
        'spak' => ['short' => 'SPAK', 'index' => 'IPAK', 'title' => 'Survei Persepsi Anti Korupsi (SPAK)'],
    ];

    /** @return list<string> skm, spkp, spak */
    public static function ratedTypes(): array
    {
        return array_keys(self::RATED);
    }
}