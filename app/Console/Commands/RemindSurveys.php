<?php

namespace App\Console\Commands;

use App\Exceptions\TicketActionException;
use App\Support\SurveyReminders;
use Illuminate\Console\Command;

/**
 * Link survei dan pengingat otomatis (setiap pagi) untuk permohonan selesai
 * yang belum dinilai (SKM/SPKP/SPAK):
 * - link survei dikirim sehari setelah selesai bila petugas belum
 *   mengirimnya (hanya permohonan yang selesai dalam INTERVAL_DAYS hari
 *   terakhir, agar permohonan lama tidak tiba-tiba dikirimi);
 * - bila belum diisi, pengingat tiap SurveyReminders::INTERVAL_DAYS hari
 *   sejak pesan terakhir, paling banyak SurveyReminders::MAX_REMINDERS kali.
 */
class RemindSurveys extends Command
{
    protected $signature = 'surveys:remind';

    protected $description = 'Kirim link survei SKM/SPKP/SPAK dan pengingatnya (tiap 3 hari, maksimal 3 kali)';

    public function handle(): int
    {
        $sent = 0;
        $newSince = today()->subDays(SurveyReminders::INTERVAL_DAYS);

        // First link: completed yesterday or a few days ago, not sent yet.
        $fresh = SurveyReminders::unrated()
            ->whereNull('survey_sent_at')
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereDate('actual_completion_date', '>=', $newSince)->whereDate('actual_completion_date', '<', today()))
                ->orWhere(fn ($q) => $q->whereNull('actual_completion_date')->whereDate('updated_at', '>=', $newSince)->whereDate('updated_at', '<', today())));

        // Reminders: last message INTERVAL_DAYS or more days ago, reminders left.
        $due = SurveyReminders::unrated()
            ->whereNotNull('survey_sent_at')
            ->where('survey_reminder_count', '<', SurveyReminders::MAX_REMINDERS)
            ->whereDate('survey_last_sent_at', '<=', today()->subDays(SurveyReminders::INTERVAL_DAYS));

        foreach ([$fresh, $due] as $query) {
            foreach ($query->with(['service', 'user'])->get() as $ticket) {
                try {
                    $sent += SurveyReminders::remind($ticket, null) ? 1 : 0;
                } catch (TicketActionException) {
                    // Sent within the cooldown, all reminders used, or rated meanwhile.
                }
            }
        }

        $this->info("{$sent} pengingat survei dikirim.");

        return self::SUCCESS;
    }
}
