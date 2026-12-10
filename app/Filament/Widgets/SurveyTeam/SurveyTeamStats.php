<?php

namespace App\Filament\Widgets\SurveyTeam;

use App\Filament\Pages\Reports\SurveyReport;
use App\Filament\Pages\Reports\SurveyRespondents;
use App\Filament\Resources\SurveyEditionResource;
use App\Models\SurveyEdition;
use App\Support\ActiveRoles;
use App\Support\ServiceMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard Tim Survei: the open edition and this month's IKM (SKM),
 * IPKP (SPKP) and IPAK (SPAK), each linking to its report.
 */
class SurveyTeamStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 36;

    protected static ?string $pollingInterval = null;

    protected ?string $heading = 'Survei Bulan Ini';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ActiveRoles::hasRole($user, 'tim_survei') && SurveyReport::canAccess();
    }

    protected function getDescription(): ?string
    {
        return now()->translatedFormat('F Y') . ' · indeks 0–100 (Permenpan RB 14/2017)';
    }

    protected function getStats(): array
    {
        $survey = ServiceMetrics::survey(now()->startOfMonth());
        $edition = SurveyEdition::current();
        $index = fn (?float $value) => $value !== null ? number_format($value, 2, ',', '.') : '–';
        $report = fn (string $type) => SurveyReport::getUrl(['type' => $type]);

        return [
            Stat::make('Edisi aktif', $edition?->name ?? 'Tidak ada')
                ->description($edition ? ($edition->dateRange() ?? 'Survei publik dibuka') : 'Survei publik sedang ditutup')
                ->descriptionIcon($edition ? 'heroicon-m-calendar-days' : 'heroicon-m-lock-closed')
                ->color($edition ? 'success' : 'danger')
                ->url(SurveyEditionResource::canViewAny() ? SurveyEditionResource::getUrl('index') : null),
            Stat::make('Responden bulan ini', number_format($survey['respondents'], 0, ',', '.'))
                ->description('Lihat daftar responden')
                ->descriptionIcon('heroicon-m-users')
                ->color('primary')
                ->url(SurveyRespondents::canAccess() ? SurveyRespondents::getUrl() : null),
            Stat::make('IKM (SKM)', $index($survey['ikm']))
                ->description($survey['ikm_grade'] ?? 'Belum ada jawaban')
                ->descriptionIcon('heroicon-m-face-smile')
                ->color('success')
                ->url($report('skm')),
            Stat::make('IPKP (SPKP)', $index($survey['ipkp']))
                ->description($survey['ipkp_grade'] ?? 'Belum ada jawaban')
                ->descriptionIcon('heroicon-m-star')
                ->color('info')
                ->url($report('spkp')),
            Stat::make('IPAK (SPAK)', $index($survey['ipak']))
                ->description($survey['ipak_grade'] ?? 'Belum ada jawaban')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('warning')
                ->url($report('spak')),
        ];
    }
}
