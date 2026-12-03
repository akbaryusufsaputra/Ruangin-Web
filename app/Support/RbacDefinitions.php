<?php

namespace App\Support;

class RbacDefinitions
{
    /**
     * All system permissions with human-friendly Indonesian labels and descriptions.
     *
     * @return array<string, array{label: string, description: string}>
     */
    public static function permissions(): array
    {
        return [
            'access_admin_panel' => [
                'label' => 'Akses Web Admin Panel',
                'description' => 'Mengizinkan user login ke dashboard web (/admin).',
            ],
            'users.view' => [
                'label' => 'Lihat Daftar Pengguna',
                'description' => 'Melihat daftar akun pengguna dan status aktifnya.',
            ],
            'users.create' => [
                'label' => 'Tambah Pengguna Baru',
                'description' => 'Membuat akun baru untuk anggota tim / pengguna.',
            ],
            'users.update' => [
                'label' => 'Edit Pengguna & Kill-Switch Akun',
                'description' => 'Mengubah profil, reset password, dan mengaktifkan/menonaktifkan akun.',
            ],
            'users.delete' => [
                'label' => 'Hapus Pengguna Admin',
                'description' => 'Menghapus akun admin/operator secara permanen.',
            ],
            'mobile_users.view' => [
                'label' => 'Lihat Daftar User Mobile',
                'description' => 'Melihat daftar pengguna yang mendaftar dari aplikasi Mobile.',
            ],
            'mobile_users.create' => [
                'label' => 'Tambah User Mobile',
                'description' => 'Menambahkan akun pengguna Mobile secara manual dari Admin Panel.',
            ],
            'mobile_users.update' => [
                'label' => 'Edit User Mobile & Status Aktif',
                'description' => 'Mengubah data profil, paket, dan status aktif user Mobile.',
            ],
            'mobile_users.delete' => [
                'label' => 'Hapus User Mobile',
                'description' => 'Menghapus akun pengguna yang terdaftar dari Mobile.',
            ],
            'roles.view' => [
                'label' => 'Lihat Role & Hak Akses',
                'description' => 'Melihat daftar role beserta pembagian permission-nya.',
            ],
            'roles.manage' => [
                'label' => 'Kelola Role & Hak Akses',
                'description' => 'Membuat role baru dan mengatur centang hak akses tiap role.',
            ],
            'packages.view' => [
                'label' => 'Lihat Master Package',
                'description' => 'Melihat daftar paket langganan (Free, Pro Bulanan/Tahunan/Lifetime).',
            ],
            'packages.manage' => [
                'label' => 'Kelola Package & Upgrade Manual User',
                'description' => 'Mengatur master paket & mengubah paket langganan user via konfirmasi WA.',
            ],
            'pricebook.view' => [
                'label' => 'Lihat Master Harga Material',
                'description' => 'Melihat & menarik daftar harga material terbaru.',
            ],
            'pricebook.manage' => [
                'label' => 'Kelola Master Harga Material',
                'description' => 'Menambah dan memperbarui harga satuan material untuk disinkronkan ke HP.',
            ],
            'projects.view_all' => [
                'label' => 'Pantau Semua Proyek Tim',
                'description' => 'Melihat seluruh proyek & kalkulasi RAB yang disinkronkan oleh semua user.',
            ],
            'projects.manage' => [
                'label' => 'Kelola Data Proyek Tim',
                'description' => 'Mengedit catatan atau menghapus data proyek yang tersimpan di server.',
            ],
            'projects.sync_own' => [
                'label' => 'Sync Proyek Pribadi (Mobile App)',
                'description' => 'Menyimpan dan menyinkronkan proyek milik sendiri dari aplikasi Flutter.',
            ],
            'activity_logs.view' => [
                'label' => 'Lihat Log Aktivitas',
                'description' => 'Memantau riwayat login, perubahan paket, update harga, dan sinkronisasi.',
            ],
            'features.manage' => [
                'label' => 'Kelola Feature Master',
                'description' => 'Mengatur katalog fitur Free/Pro & mapping fitur ke paket (BRD FR-04/06).',
            ],
            'app_configs.manage' => [
                'label' => 'Kelola App Config & Versioning',
                'description' => 'Mengatur parameter remote aplikasi, versi minimum & rollback (BRD FR-08).',
            ],
            'content.manage' => [
                'label' => 'Kelola Konten, FAQ & Banner',
                'description' => 'Membuat, menerbitkan, dan mengarsipkan FAQ, pengumuman & release notes (BRD FR-09).',
            ],
            'analytics.view' => [
                'label' => 'Lihat Devices & Analytics Events',
                'description' => 'Memantau instalasi perangkat & event funnel penggunaan aplikasi (BRD FR-13).',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            'super_admin' => 'Super Admin (Owner)',
            'admin' => 'Admin / Koordinator',
            'product_manager' => 'Product Manager',
            'finance_monetization' => 'Finance / Monetization',
            'marketing' => 'Marketing',
            'customer_support' => 'Customer Support',
            'analyst_viewer' => 'Analyst / Viewer',
            'staff' => 'Staff / Pengguna Mobile',
        ];
    }

    public static function formatRoleName(string $name): string
    {
        return self::roleLabels()[$name] ?? ucwords(str_replace('_', ' ', $name));
    }

    public static function permissionLabel(string $name): string
    {
        return self::permissions()[$name]['label'] ?? $name;
    }

    public static function permissionDescription(string $name): string
    {
        return self::permissions()[$name]['description'] ?? '';
    }
}
