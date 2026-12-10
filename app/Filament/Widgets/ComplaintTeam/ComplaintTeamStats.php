<?php

namespace App\Filament\Widgets\ComplaintTeam;

use App\Filament\Resources\ComplaintResource;
use App\Filament\Resources\SuggestionResource;
use App\Models\Complaint;
use App\Support\ActiveRoles;
use App\Support\ServiceMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard Tim Pengaduan: pengaduan masyarakat, whistleblowing and
 * saran waiting for the team, each linking to its menu.
 */
class ComplaintTeamStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 35;

    protected static ?string $pollingInterval = '60s';

    protected ?string $heading = 'Pengaduan, Saran & Whistleblowing';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ActiveRoles::hasRole($user, 'tim_pengaduan') && ComplaintResource::canViewAny();
    }

    protected function getDescription(): ?string
    {
        return 'Laporan dari halaman pengaduan publik yang perlu ditindaklanjuti.';
    }

    protected function getStats(): array
    {
        $open = ServiceMetrics::complaints();
        $count = fn (string $type, array $statuses) => Complaint::where('complaint_type', $type)->whereIn('status', $statuses)->count();
        $complaintsNew = $count('complaint', ['submitted']);
        $complaintsOpen = $count('complaint', ['in_review', 'in_progress']);
        $suggestionsNew = $count('suggestion', ['submitted']);
        $month = ServiceMetrics::complaints(now()->startOfMonth());
        $doneThisMonth = $month['dumas']['resolved'] + $month['whistleblowing']['resolved'];
        $receivedThisMonth = $month['dumas']['total'] + $month['whistleblowing']['total'];

        return [
            Stat::make('Pengaduan masyarakat baru', $complaintsNew)
                ->description($complaintsOpen . ' sedang ditelaah/ditindaklanjuti')
                ->descriptionIcon('heroicon-m-chat-bubble-left-right')
                ->color($complaintsNew ? 'warning' : 'gray')
                ->url(ComplaintResource::getUrl('index', ['activeTab' => 'pengaduan'])),
            Stat::make('Whistleblowing baru', $open['whistleblowing']['new'])
                ->description($open['whistleblowing']['in_progress'] . ' sedang ditindaklanjuti · rahasia')
                ->descriptionIcon('heroicon-m-shield-exclamation')
                ->color($open['whistleblowing']['new'] ? 'danger' : 'gray')
                ->url(ComplaintResource::getUrl('index', ['activeTab' => 'whistleblowing'])),
            Stat::make('Saran belum dibaca', $suggestionsNew)
                ->description('Saran masuk dari masyarakat')
                ->descriptionIcon('heroicon-m-light-bulb')
                ->color($suggestionsNew ? 'info' : 'gray')
                ->url(SuggestionResource::canViewAny() ? SuggestionResource::getUrl('index') : null),
            Stat::make('Selesai bulan ini', $doneThisMonth)
                ->description($receivedThisMonth . ' laporan masuk bulan ini')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success'),
        ];
    }
}
