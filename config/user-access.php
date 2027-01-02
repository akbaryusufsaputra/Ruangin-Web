<?php

/*
 * What an Administrator role may be granted (med-expo format).
 *
 * Read through user_access_tree() / user_access_permissions(). Each value is
 * checked by the `has_access:` route middleware and by hasAccess() in Vue.
 * Values are stored on roles.permissions, so renaming one here orphans it on
 * existing roles. The super-admin role holds every value (RoleSeeder).
 */

$crud = fn (string $key, string $name, array $only = ['index', 'create', 'edit', 'delete']) => array_values(array_filter([
    in_array('index', $only, true) ? ['label' => "Menu {$name}", 'value' => "module.{$key}.index"] : null,
    in_array('create', $only, true) ? ['label' => "Tambah {$name}", 'value' => "module.{$key}.create"] : null,
    in_array('edit', $only, true) ? ['label' => "Edit {$name}", 'value' => "module.{$key}.edit"] : null,
    in_array('delete', $only, true) ? ['label' => "Hapus {$name}", 'value' => "module.{$key}.delete"] : null,
]));

return [
    'access' => [
        [
            'module' => 'Overview',
            'sub_module' => [
                ['module' => 'Dashboard', 'activities' => [
                    ['label' => 'Menu Dashboard', 'value' => 'module.dashboard.index'],
                ]],
            ],
        ],
        [
            'module' => 'User & Device',
            'sub_module' => [
                ['module' => 'User Mobile', 'activities' => $crud('mobile-users', 'User Mobile')],
                ['module' => 'Installation', 'activities' => $crud('installations', 'Installation', ['index', 'delete'])],
                ['module' => 'Analytics Event', 'activities' => $crud('analytics-events', 'Analytics Event', ['index'])],
            ],
        ],
        [
            'module' => 'Monetization',
            'sub_module' => [
                ['module' => 'Package', 'activities' => [
                    ...$crud('packages', 'Package'),
                    ['label' => 'Upgrade Paket User Manual', 'value' => 'module.packages.assign'],
                    ['label' => 'Jalankan Cron Expire Paket', 'value' => 'module.packages.run-expire'],
                ]],
                ['module' => 'Feature', 'activities' => $crud('features', 'Feature')],
                ['module' => 'Transaksi', 'activities' => [
                    ['label' => 'Menu Transaksi & Pendapatan', 'value' => 'module.transactions.index'],
                ]],
                ['module' => 'Kode Undangan', 'activities' => $crud('referral-codes', 'Kode Undangan', ['index', 'create', 'edit'])],
            ],
        ],
        [
            'module' => 'App Management',
            'sub_module' => [
                ['module' => 'App Config', 'activities' => [
                    ...$crud('app-configs', 'App Config'),
                    ['label' => 'Publish Versi & Rollback', 'value' => 'module.app-configs.publish'],
                ]],
                ['module' => 'Versi Aplikasi', 'activities' => [
                    ['label' => 'Menu Versi Aplikasi', 'value' => 'module.app-version.index'],
                    ['label' => 'Ubah Build Minimum & Tolak Sinkron', 'value' => 'module.app-version.edit'],
                ]],
                ['module' => 'Content', 'activities' => $crud('content-items', 'Content')],
                ['module' => 'Lomba Desain', 'activities' => [
                    ['label' => 'Menu Lomba Desain', 'value' => 'module.contest.index'],
                    ['label' => 'Mulai, Tutup, Koreksi Nilai & Bagikan Hadiah', 'value' => 'module.contest.edit'],
                ]],
                ['module' => 'Masukan & Lapor Bug', 'activities' => [
                    ['label' => 'Menu Masukan & Bug dan Tiket', 'value' => 'module.feedback.index'],
                    ['label' => 'Ubah Status, Balas & Sembunyikan Masukan/Tiket', 'value' => 'module.feedback.edit'],
                    ['label' => 'Hapus Masukan/Tiket', 'value' => 'module.feedback.delete'],
                ]],
                ['module' => 'Laporan Error', 'activities' => [
                    ['label' => 'Menu Laporan Error Aplikasi', 'value' => 'module.app-errors.index'],
                ]],
            ],
        ],
        [
            'module' => 'Master Data',
            'sub_module' => [
                ['module' => 'Project', 'activities' => $crud('projects', 'Project', ['index', 'delete'])],
                ['module' => 'Pricebook', 'activities' => $crud('pricebook', 'Pricebook')],
                ['module' => 'Usulan Material', 'activities' => [
                    ['label' => 'Menu Usulan Material', 'value' => 'module.material-suggestions.index'],
                    ['label' => 'Setujui / Tolak Usulan Material', 'value' => 'module.material-suggestions.edit'],
                ]],
                ['module' => 'Wilayah', 'activities' => [
                    ['label' => 'Menu Wilayah', 'value' => 'module.regions.index'],
                    ['label' => 'Aktif / Nonaktifkan Wilayah', 'value' => 'module.regions.edit'],
                ]],
                ['module' => 'Pustaka AHSP', 'activities' => [
                    ...$crud('ahsp', 'Pustaka AHSP'),
                    ['label' => 'Terbitkan Pustaka AHSP', 'value' => 'module.ahsp.publish'],
                ]],
                ['module' => 'Daftar Harga (HSPK)', 'activities' => [
                    ...$crud('price-lists', 'Daftar Harga'),
                    ['label' => 'Terbitkan Daftar Harga', 'value' => 'module.price-lists.publish'],
                ]],
            ],
        ],
        [
            'module' => 'System',
            'sub_module' => [
                ['module' => 'User Admin', 'activities' => $crud('users', 'User Admin')],
                ['module' => 'Role', 'activities' => $crud('roles', 'Role')],
                ['module' => 'Log Activity', 'activities' => $crud('log-activity', 'Log Activity', ['index'])],
                ['module' => 'WhatsApp & Email Settings', 'activities' => [
                    ['label' => 'Menu WhatsApp Settings', 'value' => 'module.whatsapp-settings.index'],
                    ['label' => 'Edit WhatsApp Settings', 'value' => 'module.whatsapp-settings.edit'],
                ]],
            ],
        ],
    ],
];
