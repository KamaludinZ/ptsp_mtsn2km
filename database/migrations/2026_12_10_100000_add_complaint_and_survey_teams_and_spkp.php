<?php

use App\Support\RoleAccess;
use App\Support\SpkpDefaults;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Peran Tim Pengaduan dan Tim Survei, serta Survei Persepsi Kualitas
 * Pelayanan (SPKP) sebagai bagian survei tersendiri di samping SKM dan SPAK:
 * unsur boleh bertipe "spkp" dan sembilan pertanyaan bawaannya dipasang
 * bila belum ada. Aman dijalankan ulang; izin yang diberikan admin tetap.
 */
return new class extends Migration
{
    public function up(): void
    {
        RoleAccess::sync();

        foreach (['tim_pengaduan', 'tim_survei'] as $role) {
            Role::findOrCreate($role, 'web')->givePermissionTo(RolePermissionSeeder::permissionsFor($role));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // survey_unsur.survey_type was created as an enum (a CHECK constraint on PostgreSQL).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE survey_unsur DROP CONSTRAINT IF EXISTS survey_unsur_survey_type_check');
            DB::statement("ALTER TABLE survey_unsur ADD CONSTRAINT survey_unsur_survey_type_check CHECK (survey_type IN ('identity', 'skm', 'spkp', 'spak'))");
        }

        SpkpDefaults::install();
    }

    public function down(): void
    {
        // Peran dan jawaban SPKP bisa sudah dipakai: tidak dihapus.
    }
};
