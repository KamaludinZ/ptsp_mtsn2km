<?php

namespace App\Support;

use App\Models\SurveyQuestion;
use App\Models\SurveyUnsur;
use Illuminate\Support\Facades\DB;

/**
 * Isi bawaan Survei Persepsi Kualitas Pelayanan (SPKP): sembilan indikator
 * dan satu pertanyaan per indikator, skala 1-4 (Sangat Tidak Setuju sampai
 * Sangat Setuju). Pertanyaannya bertipe "spkp" sendiri, jadi jawabannya
 * tersimpan dan dilaporkan terpisah dari SKM. Tim Survei bisa mengubahnya
 * di menu Manajemen Survey.
 */
class SpkpDefaults
{
    /** Disimpan dari nilai terendah (1) ke tertinggi (4), seperti SKM. */
    public const OPTIONS = ['Sangat Tidak Setuju', 'Tidak Setuju', 'Setuju', 'Sangat Setuju'];

    /** indikator => pertanyaan */
    public const QUESTIONS = [
        'Informasi Pelayanan' => 'Informasi pelayanan (jenis layanan, persyaratan, alur, waktu, dan biaya) tersedia dengan jelas di ruang PTSP, website, atau media sosial madrasah.',
        'Persyaratan Pelayanan' => 'Persyaratan yang diminta petugas sesuai dengan yang diumumkan dan mudah dipenuhi.',
        'Prosedur Pelayanan' => 'Alur atau prosedur pelayanan di MTsN 2 Kota Malang mudah dipahami dan diikuti.',
        'Waktu Pelayanan' => 'Layanan diselesaikan tepat waktu sesuai dengan waktu yang dijanjikan atau diumumkan.',
        'Biaya Pelayanan' => 'Saya tidak dimintai biaya untuk layanan administrasi di PTSP, atau biaya yang dikenakan sesuai ketentuan resmi yang diumumkan.',
        'Produk Pelayanan' => 'Hasil layanan yang saya terima (surat, dokumen, atau informasi) sesuai dengan yang saya ajukan dan tidak ada kesalahan.',
        'Sarana dan Prasarana' => 'Sarana dan prasarana pelayanan (ruang tunggu, tempat duduk, kebersihan, toilet, akses bagi penyandang disabilitas) nyaman dan memadai.',
        'Kompetensi dan Respons Petugas' => 'Petugas pelayanan menguasai tugasnya, cepat tanggap, ramah, dan sopan dalam melayani.',
        'Layanan Konsultasi dan Pengaduan' => 'Tersedia sarana konsultasi dan pengaduan (kotak saran, WhatsApp, SP4N-LAPOR!), dan pengaduan ditindaklanjuti dengan baik.',
    ];

    /**
     * Pasang indikator dan pertanyaan bawaan bila SPKP belum punya
     * pertanyaan sama sekali (aman dijalankan ulang; isi yang sudah diubah
     * Tim Survei tidak disentuh).
     */
    public static function install(): void
    {
        if (SurveyQuestion::where('type', 'spkp')->exists()) {
            return;
        }

        DB::transaction(function () {
            $order = 0;
            foreach (self::QUESTIONS as $indicator => $question) {
                $order++;
                $unsur = SurveyUnsur::firstOrCreate(
                    ['code' => 'spkp-' . $order],
                    ['name' => $indicator, 'survey_type' => 'spkp', 'order' => $order, 'is_active' => true],
                );

                SurveyQuestion::create([
                    'type' => 'spkp',
                    'survey_type' => 'spkp',
                    'question' => $question,
                    'options' => self::OPTIONS,
                    'field_type' => 'radio',
                    'order' => $order,
                    'is_required' => true,
                    'is_active' => true,
                    'unsur_id' => $unsur->id,
                ]);
            }
        });
    }
}
