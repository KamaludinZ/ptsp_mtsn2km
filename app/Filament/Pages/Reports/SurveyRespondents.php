<?php

namespace App\Filament\Pages\Reports;

use App\Exceptions\TicketActionException;
use App\Models\Survey;
use App\Models\SurveyEdition;
use App\Models\SurveyResponse;
use App\Models\Ticket;
use App\Support\RoleAccess;
use App\Support\SurveyReminders;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/**
 * Responden survei SKM/SPKP/SPAK: who rated which request, and the completed
 * requests still waiting for a rating, with a reminder to their applicant.
 */
class SurveyRespondents extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Pengawasan';

    protected static ?string $navigationLabel = 'Responden Survei';

    protected static ?string $title = 'Responden Survei';

    protected static ?string $slug = 'responden-survei';

    protected static ?int $navigationSort = 4;

    protected static string $view = 'filament.pages.survey-respondents';

    #[Url]
    public string $tab = 'responden';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(RoleAccess::SURVEY_READERS);
    }

    public function getSubheading(): ?string
    {
        return $this->tab === 'belum'
            ? 'Permohonan selesai yang belum dinilai pemohonnya. Kirim link survei langsung dari sini; bila belum diisi, pengingat dikirim otomatis tiap ' . SurveyReminders::INTERVAL_DAYS . ' hari sejak pesan terakhir, paling banyak ' . SurveyReminders::MAX_REMINDERS . ' kali.'
            : 'Setiap pengisian survei kepuasan beserta permohonan yang dinilai.';
    }

    public function updatedTab(): void
    {
        $this->tab = in_array($this->tab, ['responden', 'belum'], true) ? $this->tab : 'responden';
        $this->resetTable();
    }

    public function unratedCount(): int
    {
        return SurveyReminders::unrated()->count();
    }

    public function table(Table $table): Table
    {
        return $this->tab === 'belum' ? $this->unratedTable($table) : $this->respondentsTable($table);
    }

    private function respondentsTable(Table $table): Table
    {
        return $table
            ->query(SurveyResponse::query()->whereNotNull('completed_at')->with(['survey:id,name,type', 'edition:id,name', 'ticket:id,ticket_number,service_id', 'ticket.service:id,name', 'user:id,name']))
            ->defaultSort('completed_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('completed_at')->label('Diisi')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('survey.type')->label('Survei')->badge()
                    ->formatStateUsing(fn (?string $state) => strtoupper((string) $state)),
                Tables\Columns\TextColumn::make('edition.name')->label('Edisi')->placeholder('–')->toggleable(),
                Tables\Columns\TextColumn::make('responden')->label('Responden')
                    ->state(fn (SurveyResponse $record) => $record->user?->name ?? $record->respondent_email ?? 'Anonim'),
                Tables\Columns\TextColumn::make('ticket.ticket_number')->label('Tiket')->placeholder('–')->searchable()
                    ->description(fn (SurveyResponse $record) => $record->ticket?->service?->name),
                Tables\Columns\TextColumn::make('comments')->label('Saran')->limit(60)->wrap()->placeholder('–')->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('survey_type')->label('Survei')
                    ->options(fn () => Survey::query()->distinct()->pluck('type', 'type')->mapWithKeys(fn ($t) => [$t => strtoupper($t)])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $type) => $q->whereHas('survey', fn (Builder $s) => $s->where('type', $type)))),
                Tables\Filters\SelectFilter::make('survey_edition_id')->label('Edisi')
                    ->options(fn () => SurveyEdition::query()->orderByDesc('id')->pluck('name', 'id')->all()),
                Tables\Filters\Filter::make('tanggal')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Dari tanggal'),
                        Forms\Components\DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'], fn (Builder $q, $date) => $q->whereDate('completed_at', '>=', $date))
                        ->when($data['until'], fn (Builder $q, $date) => $q->whereDate('completed_at', '<=', $date)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        $data['from'] ? 'Dari ' . Carbon::parse($data['from'])->translatedFormat('j M Y') : null,
                        $data['until'] ? 'Sampai ' . Carbon::parse($data['until'])->translatedFormat('j M Y') : null,
                    ])),
            ])
            ->emptyStateIcon('heroicon-o-users')
            ->emptyStateHeading('Belum ada responden')
            ->emptyStateDescription('Pengisian survei kepuasan akan tampil di sini.');
    }

    private function unratedTable(Table $table): Table
    {
        return $table
            ->query(SurveyReminders::unrated()->with(['service:id,name', 'user:id,name,email,whatsapp_number']))
            ->defaultSort('actual_completion_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('ticket_number')->label('Tiket')->weight('semibold')->searchable(),
                Tables\Columns\TextColumn::make('service.name')->label('Layanan')->wrap(),
                Tables\Columns\TextColumn::make('user.name')->label('Pemohon')->searchable()
                    ->description(fn (Ticket $record) => collect([$record->user?->email, $record->user?->whatsapp_number])->filter()->join(' · ') ?: 'Tanpa kontak'),
                Tables\Columns\TextColumn::make('actual_completion_date')->label('Selesai')->since()->sortable(),
                Tables\Columns\TextColumn::make('pengiriman')->label('Link & pengingat')
                    ->state(fn (Ticket $record) => SurveyReminders::status($record))
                    ->badge()
                    ->color(fn (Ticket $record) => match (true) {
                        $record->survey_sent_at === null => 'gray',
                        SurveyReminders::exhausted($record) => 'danger',
                        default => 'info',
                    }),
                Tables\Columns\TextColumn::make('survey_last_sent_at')->label('Pesan terakhir')->since()->sortable()
                    ->placeholder('Belum dikirim')
                    ->description(fn (Ticket $record) => ($due = SurveyReminders::nextDueOn($record))
                        ? 'Pengingat berikutnya ' . $due->translatedFormat('j M Y') : null),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('pengiriman')->label('Pengiriman')
                    ->options(['belum' => 'Link belum dikirim', 'berjalan' => 'Pengingat berjalan', 'selesai' => 'Pengingat selesai (3 kali)'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'belum' => $query->whereNull('survey_sent_at'),
                        'berjalan' => $query->whereNotNull('survey_sent_at')->where('survey_reminder_count', '<', SurveyReminders::MAX_REMINDERS),
                        'selesai' => $query->whereNotNull('survey_sent_at')->where('survey_reminder_count', '>=', SurveyReminders::MAX_REMINDERS),
                        default => $query,
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('remind')
                    ->label(fn (Ticket $record) => $record->survey_sent_at ? 'Kirim pengingat' : 'Kirim link survei')
                    ->icon(fn (Ticket $record) => $record->survey_sent_at ? 'heroicon-m-bell-alert' : 'heroicon-m-paper-airplane')
                    ->hidden(fn (Ticket $record) => SurveyReminders::exhausted($record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Ticket $record) => 'Pemohon ' . $record->user?->name . ' menerima link survei untuk menilai layanan ' . $record->service?->name . ' lewat kanal notifikasi aktif.')
                    ->action(fn (Ticket $record) => $this->remind(new Collection([$record]))),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('remindSelected')
                    ->label('Kirim link / pengingat')
                    ->icon('heroicon-m-bell-alert')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $this->remind($records))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateIcon('heroicon-o-check-badge')
            ->emptyStateHeading('Semua permohonan selesai sudah dinilai')
            ->emptyStateDescription('Tidak ada pemohon yang perlu diingatkan.');
    }

    /** @param  Collection<int, Ticket>  $tickets */
    private function remind(Collection $tickets): void
    {
        $sent = 0;
        $problems = [];

        foreach ($tickets as $ticket) {
            try {
                SurveyReminders::remind($ticket, auth()->user()) ? $sent++ : $problems[] = "{$ticket->ticket_number}: tidak ada kanal aktif atau kontak pemohon.";
            } catch (TicketActionException $e) {
                $problems[] = $e->getMessage();
            }
        }

        Notification::make()
            ->title($sent ? "{$sent} pesan survei dikirim" : 'Tidak ada pesan survei yang dikirim')
            ->body($problems ? implode('<br>', array_map('e', $problems)) : null)
            ->{$sent ? 'success' : 'warning'}()
            ->send();
    }
}
