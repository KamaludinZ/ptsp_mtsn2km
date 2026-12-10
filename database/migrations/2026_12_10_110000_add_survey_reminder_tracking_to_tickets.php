<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengiriman link survei per permohonan, tersimpan permanen (sebelumnya
 * hanya di cache): survey_sent_at = link survei pertama dikirim (kolom yang
 * sudah ada), survey_last_sent_at = pesan terakhir, survey_reminder_count =
 * pengingat sesudah link pertama (paling banyak 3, tiap 3 hari).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('tickets', 'survey_last_sent_at')) {
                $table->timestamp('survey_last_sent_at')->nullable();
            }
            if (! Schema::hasColumn('tickets', 'survey_reminder_count')) {
                $table->unsignedSmallInteger('survey_reminder_count')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['survey_last_sent_at', 'survey_reminder_count']);
        });
    }
};
