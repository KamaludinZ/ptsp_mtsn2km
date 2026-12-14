<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicChromeTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_has_no_language_switcher_and_brand_is_admin_editable(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('changeLanguage')
            ->assertDontSee('set-locale')
            ->assertSee('PTSP MTsN 2 KOTA MALANG');

        AppSetting::updateOrCreate(['key' => 'app_name'], ['value' => 'Nama Baru Uji', 'type' => 'text', 'category' => 'branding']);

        // Settings are mapped into config at boot; a real request boots fresh.
        (new \App\Providers\AppSettingsServiceProvider($this->app))->boot();

        $this->get('/')->assertOk()->assertSee('Nama Baru Uji');
    }

    public function test_footer_shows_visitor_statistics_and_counts_unique_visitors_per_day(): void
    {
        Cache::flush();
        $headers = ['User-Agent' => 'Mozilla/5.0 (X11; Linux) Firefox/130.0'];

        $this->withHeaders($headers)->get('/')->assertOk();
        $this->withHeaders($headers)->get('/')->assertOk();

        $this->assertSame(1, DB::table('site_visits')->count());
        $this->get('/')->assertSee('Statistik Pengunjung');
    }

    public function test_bots_are_not_counted(): void
    {
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/')->assertOk();
        $this->assertSame(0, DB::table('site_visits')->count());
    }

    public function test_footer_markup_is_balanced(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $footer = substr($html, strpos($html, '<footer'), strpos($html, '</footer>') - strpos($html, '<footer'));

        $this->assertSame(substr_count($footer, '<div'), substr_count($footer, '</div>'));
        $this->assertSame(4, preg_match_all('#<div class="col-span-1 md:col-span-2 lg:col-span-1">|<nav class="bg-transparent">#', $footer));
    }

    public function test_footer_contact_and_hours_follow_settings(): void
    {
        AppSetting::updateOrCreate(['key' => 'contact_whatsapp_pengaduan'], ['value' => '081299887766', 'type' => 'text', 'category' => 'contact']);
        AppSetting::updateOrCreate(['key' => 'contact_whatsapp_ptsp'], ['value' => '6281211112222', 'type' => 'text', 'category' => 'contact']);
        AppSetting::updateOrCreate(['key' => 'contact_whatsapp_komite'], ['value' => '081233334444', 'type' => 'text', 'category' => 'contact']);
        AppSetting::updateOrCreate(['key' => 'operating_hours_friday'], ['value' => '07.30 - 10.30 WIB', 'type' => 'text', 'category' => 'operating_hours']);

        $this->get('/')->assertOk()
            ->assertSee('081299887766 (Pengaduan)')
            ->assertSee('https://wa.me/6281299887766', false)
            ->assertSee('081211112222 (PTSP)')
            ->assertSee('https://wa.me/6281211112222', false)
            ->assertSee('Komite (081233334444)')
            ->assertSee('https://wa.me/6281233334444', false)
            ->assertSee('07.30 - 10.30 WIB')
            ->assertDontSee('0851 8337 5008')
            ->assertDontSee('085183375008');
    }
}
