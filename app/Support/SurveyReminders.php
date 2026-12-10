<?php

namespace App\Support;

use App\Exceptions\TicketActionException;
use App\Models\Ticket;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Link survei dan pengingatnya untuk permohonan selesai yang belum dinilai
 * pemohonnya (SKM/SPKP/SPAK):
 * - link survei bisa langsung dikirim petugas begitu layanan selesai
 *   (atau otomatis keesokan harinya);
 * - bila belum diisi, pengingat dikirim lagi tiap INTERVAL_DAYS hari sejak
 *   pesan terakhir, paling banyak MAX_REMINDERS kali, lalu berhenti.
 * Petugas tidak bisa mengirim dua kali dalam COOLDOWN_HOURS.
 */
class SurveyReminders
{
    public const COOLDOWN_HOURS = 24;

    /** Days between the last message and the next reminder. */
    public const INTERVAL_DAYS = 3;

    /** Reminders after the first survey link. */
    public const MAX_REMINDERS = 3;

    /** Completed requests of a registered applicant without a survey response. */
    public static function unrated(): Builder
    {
        return Ticket::query()
            ->where('status', 'completed')
            ->whereNotNull('user_id')
            ->whereDoesntHave('surveyResponses');
    }

    public static function lastSentAt(Ticket $ticket): ?string
    {
        return $ticket->survey_last_sent_at?->toIso8601String();
    }

    /** The survey link went out, and every reminder after it. */
    public static function exhausted(Ticket $ticket): bool
    {
        return $ticket->survey_sent_at !== null && (int) $ticket->survey_reminder_count >= self::MAX_REMINDERS;
    }

    /** Day the next automatic reminder is due, or null when none is left. */
    public static function nextDueOn(Ticket $ticket): ?Carbon
    {
        if ($ticket->survey_sent_at === null || self::exhausted($ticket)) {
            return null;
        }

        return ($ticket->survey_last_sent_at ?? $ticket->survey_sent_at)->copy()->startOfDay()->addDays(self::INTERVAL_DAYS);
    }

    /** "Belum dikirim", "Link terkirim · pengingat 1 dari 3", "Pengingat selesai (3 dari 3)". */
    public static function status(Ticket $ticket): string
    {
        if ($ticket->survey_sent_at === null) {
            return 'Link survei belum dikirim';
        }

        $count = (int) $ticket->survey_reminder_count;
        if (self::exhausted($ticket)) {
            return 'Pengingat selesai (' . self::MAX_REMINDERS . ' dari ' . self::MAX_REMINDERS . ')';
        }

        return 'Link terkirim · pengingat ' . $count . ' dari ' . self::MAX_REMINDERS;
    }

    /**
     * Send the survey link (first time) or a reminder on the active channels
     * ($actor: the staff member, or null for the scheduler).
     *
     * @return array<int, string> the channels it went out on
     */
    public static function remind(Ticket $ticket, ?User $actor): array
    {
        // Decide on the stored state (another staff member or the scheduler may just have sent one).
        $ticket->refresh();

        if ($ticket->status !== 'completed' || $ticket->hasSurveyCompleted()) {
            throw new TicketActionException("Permohonan {$ticket->ticket_number} tidak perlu diingatkan.");
        }

        if (self::exhausted($ticket)) {
            throw new TicketActionException("Pengingat survei {$ticket->ticket_number} sudah dikirim " . self::MAX_REMINDERS . ' kali.');
        }

        if ($ticket->survey_last_sent_at && $ticket->survey_last_sent_at->gt(now()->subHours(self::COOLDOWN_HOURS))) {
            throw new TicketActionException("Pesan survei untuk {$ticket->ticket_number} sudah dikirim dalam " . self::COOLDOWN_HOURS . ' jam terakhir.');
        }

        $first = $ticket->survey_sent_at === null;
        $channels = app(NotificationDispatcher::class)->send('survey_reminder', $ticket->loadMissing(['service', 'user']), null, [
            'tautan' => route('survey.form', ['tiket' => $ticket->ticket_number]),
        ]);

        if ($channels) {
            $ticket->forceFill([
                'survey_sent' => true,
                'survey_sent_at' => $ticket->survey_sent_at ?? now(),
                'survey_last_sent_at' => now(),
                'survey_reminder_count' => $first ? 0 : (int) $ticket->survey_reminder_count + 1,
            ])->saveQuietly();

            // $actor null: the automatic daily run (surveys:remind).
            $what = $first ? 'link survei' : 'pengingat survei ke-' . $ticket->survey_reminder_count;
            activity('audit')->causedBy($actor)->performedOn($ticket)
                ->withProperties(['kanal' => $channels, 'otomatis' => $actor === null, 'pengingat_ke' => $first ? 0 : $ticket->survey_reminder_count])
                ->log($actor ? 'Mengirim ' . $what : 'Mengirim ' . $what . ' otomatis');
        }

        return $channels;
    }
}
