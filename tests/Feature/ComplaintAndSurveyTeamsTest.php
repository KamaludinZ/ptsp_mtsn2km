<?php

namespace Tests\Feature;

use App\Filament\Widgets\ComplaintTeam\ComplaintTeamStats;
use App\Filament\Widgets\SurveyTeam\SurveyTeamStats;
use App\Models\Complaint;
use App\Models\SurveyAnswer;
use App\Models\SurveyQuestion;
use App\Models\SurveyUnsur;
use App\Models\User;
use App\Support\RoleAccess;
use App\Support\SpkpDefaults;
use App\Support\SurveyReportData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Tim Pengaduan, Tim Survei, and the SPKP survey kept apart from SKM. */
class ComplaintAndSurveyTeamsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Mail::fake();
        $this->seed();
    }

    private function member(string $role): User
    {
        return User::factory()->create(['user_type' => 'pegawai'])->assignRole($role);
    }

    public function test_both_teams_are_staff_roles_with_their_own_permissions(): void
    {
        foreach (['tim_pengaduan' => 'Tim Pengaduan', 'tim_survei' => 'Tim Survei'] as $role => $label) {
            $this->assertSame($label, RoleAccess::roleLabel($role));
            $this->assertTrue($this->member($role)->isStaff(), $role);
        }

        $this->assertContains('tim_pengaduan', RoleAccess::COMPLAINT_HANDLERS);
        $this->assertContains('tim_survei', RoleAccess::SURVEY_READERS);
        $this->assertContains('tim_survei', RoleAccess::SURVEY_MANAGERS);
    }

    public function test_complaint_team_gets_its_dashboard_and_report_menus(): void
    {
        $this->actingAs($this->member('tim_pengaduan'));

        $this->get('/cp')->assertOk()
            ->assertSee('Dashboard Tim Pengaduan')
            ->assertSee('Pengaduan &amp; WBS', false)
            ->assertSee('Saran')
            ->assertDontSee('Pertanyaan Survei');

        $this->get('/cp/pengaduan')->assertOk();
        $this->get('/cp/saran')->assertOk();
        $this->get('/cp/survei/pertanyaan')->assertForbidden();
        // Not the supervisor's pages (performance, disposition and service history).
        $this->assertFalse(\App\Filament\Pages\Reports\Performance::canAccess());
        $this->assertFalse(\App\Filament\Pages\Leadership\DispositionHistory::canAccess());

        Complaint::where('complaint_type', 'whistleblowing')->orderBy('id')->firstOrFail()->update(['status' => 'submitted']);
        Livewire::test(ComplaintTeamStats::class)
            ->assertOk()
            ->assertSee('Pengaduan masyarakat baru')
            ->assertSee('Whistleblowing baru')
            ->assertSee('Saran belum dibaca');
    }

    public function test_survey_team_manages_the_survey_but_not_reports_from_the_public(): void
    {
        $this->actingAs($this->member('tim_survei'));

        $this->get('/cp')->assertOk()
            ->assertSee('Dashboard Tim Survei')
            ->assertSee('Pertanyaan Survei')
            ->assertSee('Laporan Survei')
            ->assertDontSee('Pengaduan &amp; WBS', false);

        $this->get('/cp/pengaduan')->assertForbidden();
        $this->get('/cp/saran')->assertForbidden();

        Livewire::test(SurveyTeamStats::class)
            ->assertOk()
            ->assertSee('IKM (SKM)')
            ->assertSee('IPKP (SPKP)')
            ->assertSee('IPAK (SPAK)');
    }

    public function test_spkp_has_nine_default_questions_on_a_four_point_scale(): void
    {
        $questions = SurveyQuestion::byType('spkp')->ordered()->with('unsur')->get();

        $this->assertCount(9, $questions);
        $this->assertSame('Informasi Pelayanan', $questions->first()->unsur->name);
        $this->assertSame('Layanan Konsultasi dan Pengaduan', $questions->last()->unsur->name);
        $this->assertSame(SpkpDefaults::OPTIONS, $questions->first()->options);
        $this->assertSame(9, SurveyUnsur::where('survey_type', 'spkp')->count());

        // Running the defaults again adds nothing.
        SpkpDefaults::install();
        $this->assertSame(9, SurveyQuestion::byType('spkp')->count());
    }

    public function test_spkp_answers_are_scored_and_reported_apart_from_skm(): void
    {
        $answers = fn (string $type, string $pick) => SurveyQuestion::active()->byType($type)->get()
            ->mapWithKeys(fn (SurveyQuestion $q) => [$q->id => $pick === 'last' ? last((array) $q->options) : ((array) $q->options)[0]])->all();
        $identity = SurveyQuestion::active()->byType('identity')->get()->mapWithKeys(fn (SurveyQuestion $q) => [
            $q->id => match (true) {
                (bool) $q->options => ((array) $q->options)[0],
                $q->field_type === 'email' => 'responden@example.test',
                $q->field_type === 'tel' => '081234567890',
                $q->field_type === 'number' => '30',
                stripos($q->question, 'tiket') !== false => null,
                default => 'Jawaban',
            },
        ])->filter(fn ($v) => $v !== null)->all();

        // SKM best everywhere, SPKP worst everywhere: the two indexes must not mix.
        $this->postJson('/api/publik/survei', [
            'identitas' => $identity,
            'skm' => $answers('skm', 'last'),
            'spkp' => $answers('spkp', 'first'),
            'spak' => $answers('spak', 'last'),
        ])->assertCreated();

        $spkpAnswers = SurveyAnswer::whereHas('question', fn ($q) => $q->where('type', 'spkp'))->latest('id')->take(9)->get();
        $this->assertCount(9, $spkpAnswers);
        $this->assertSame([1], $spkpAnswers->pluck('rating_value')->unique()->values()->all());
        $this->assertSame('Sangat Tidak Setuju', $spkpAnswers->first()->selected_option);

        $spkp = SurveyReportData::build('spkp', 'month');
        $this->assertSame('IPKP', $spkp['label']);
        $this->assertSame('Survei Persepsi Kualitas Pelayanan (SPKP)', $spkp['title']);
        $this->assertSame(1, $spkp['respondents']);
        $this->assertEquals(25.0, $spkp['index']);
        $this->assertCount(9, $spkp['scores']);

        // SPKP is required in the API while it has questions.
        $this->postJson('/api/publik/survei', ['identitas' => $identity, 'skm' => $answers('skm', 'last'), 'spak' => $answers('spak', 'last')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spkp');
    }

    public function test_survey_report_page_has_an_spkp_tab(): void
    {
        $this->actingAs($this->member('tim_survei'));

        $this->get('/cp/laporan-survei?survei=spkp')->assertOk()
            ->assertSee('SPKP (Persepsi Kualitas Pelayanan)')
            ->assertSee('Indeks IPKP');
    }

    public function test_demographics_keep_gender_apart_from_the_service_type(): void
    {
        $this->assertSame('genders', \App\Support\SurveyReports::demographicOf('Jenis Kelamin'));
        $this->assertSame('service_types', \App\Support\SurveyReports::demographicOf('Pilih Jenis Pelayanan'));
        $this->assertNull(\App\Support\SurveyReports::demographicOf('Nama Lengkap'));
        $this->assertNull(\App\Support\SurveyReports::demographicOf('Kode Tiket Layanan'));

        $demographics = (new \App\Support\SurveyReports(now()->subYears(5), now()->addDay()))->demographics();
        $this->assertSame(array_keys(SurveyReportData::DEMOGRAPHICS), array_keys($demographics));
        foreach (['Laki-laki', 'Perempuan'] as $gender) {
            $this->assertArrayNotHasKey($gender, $demographics['service_types']);
        }
    }

    public function test_report_shows_index_and_converted_values(): void
    {
        $this->actingAs($this->member('tim_survei'));

        $this->get('/cp/laporan-survei?survei=skm&periode=all')->assertOk()
            ->assertSee('Nilai Konversi IKM (25–100)')
            ->assertSee('Nilai Indeks IKM (1–4)');

        $data = SurveyReportData::build('skm', 'all');
        if ($data['index'] !== null) {
            $this->assertEqualsWithDelta($data['index'] / 25, $data['index_value'], 0.001);
            $this->assertGreaterThanOrEqual(25, $data['index']);
            $this->assertLessThanOrEqual(100, $data['index']);
        }
    }

    public function test_excel_lists_index_and_converted_values_for_each_survey(): void
    {
        $raw = \Maatwebsite\Excel\Facades\Excel::raw(new \App\Exports\SurveyResponsesExport(null, null, null), \Maatwebsite\Excel\Excel::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'survei') . '.xlsx';
        file_put_contents($file, $raw);
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);

        $this->assertSame(['Ringkasan', 'Nilai per Unsur', 'Data Identitas', 'Data SKM', 'Data SPKP', 'Data SPAK'], $book->getSheetNames());
        $summary = collect($book->getSheetByName('Ringkasan')->toArray())->pluck(0)->filter()->values();
        foreach (['IKM', 'IPKP', 'IPAK'] as $index) {
            $this->assertContains("Nilai Indeks {$index} (1-4)", $summary);
            $this->assertContains("Nilai Konversi {$index} (25-100)", $summary);
        }
        $this->assertSame(['Survei', 'No', 'Unsur', 'Pertanyaan', 'Responden', 'Nilai Indeks (1-4)', 'Nilai Konversi (25-100)'], $book->getSheetByName('Nilai per Unsur')->toArray()[0]);
        @unlink($file);
    }
}
