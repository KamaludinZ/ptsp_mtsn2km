<?php

if (!function_exists('get_dashboard_route_for_user')) {
    /**
     * Landing page after sign-in (single source of truth, also used by
     * DashboardController): staff work in the control panel, applicants
     * (guru, pegawai, siswa, wali murid, alumni, instansi, umum) in the portal.
     */
    function get_dashboard_route_for_user(\App\Models\User $user): string
    {
        return $user->isStaff() ? '/cp' : '/portal';
    }
}

if (!function_exists('app_brand_name')) {
    /**
     * Application name shown in headers, footers and titles. Editable by
     * admins through the "app_name" setting (Panel Kontrol > Pengaturan).
     */
    function app_brand_name(): string
    {
        return trim((string) config('app.app_name')) ?: 'PTSP MTsN 2 KOTA MALANG';
    }
}

if (!function_exists('site_contact')) {
    /**
     * Public contact details and service hours, managed in
     * Panel Kontrol > Pengaturan > Kontak & Jam Layanan. Every public page
     * (header, footer, WhatsApp button, contact page) reads them from here so
     * a change in Settings shows everywhere. A blank setting falls back to
     * the institution's default.
     */
    function site_contact(): array
    {
        $get = function (string $key, string $default): string {
            try {
                $value = trim((string) \App\Models\AppSetting::get($key));
            } catch (\Throwable) {
                $value = '';
            }

            return $value !== '' ? $value : $default;
        };

        // WhatsApp numbers: wa.me needs 62xxxx; people read 08xx.
        $wa = function (string $number): array {
            $digits = preg_replace('/\D+/', '', $number);
            if (str_starts_with($digits, '0')) {
                $digits = '62' . substr($digits, 1);
            }

            return [
                'link' => $digits,
                'display' => preg_replace('/^62/', '0', $digits),
            ];
        };

        return [
            'address' => $get('contact_address', 'Jl. Raya Cemorokandang 77 Kota Malang, Jawa Timur'),
            'phone' => $get('contact_phone', '(0341) 711500'),
            'email' => $get('contact_email', 'mtsnmalang2adm@gmail.com'),
            'website' => $get('contact_website', 'www.mtsn2kotamalang.sch.id'),
            'whatsapp_ptsp' => $wa($get('contact_whatsapp_ptsp', '6285183367500')),
            'whatsapp_pengaduan' => $wa($get('contact_whatsapp_pengaduan', '6285183375008')),
            'whatsapp_komite' => $wa($get('contact_whatsapp_komite', '6285156631610')),
            'hours_weekday' => $get('operating_hours_weekday', '07.00 - 15.00 WIB'),
            'hours_friday' => $get('operating_hours_friday', '07.00 - 11.00 WIB'),
            'hours_weekend' => $get('operating_hours_weekend', 'Tutup'),
        ];
    }
}
