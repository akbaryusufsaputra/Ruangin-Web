<?php

/*
 * Sidebar navigation (med-expo format), rendered by resources/js/Layouts/MainMenu.vue
 * after prepare_main_menu() marks the active branch.
 *
 *   type = 'section'  group heading; hides itself when nothing below is visible.
 *   type = 'menu'     a link (children null) or a collapsible group (children array,
 *                     `access` = union of the children's permissions).
 *
 * Every top-level uniqid needs an icon in Components/MenuIcon.vue (or its ICON_ALIAS).
 */

$item = fn (string $uniqid, string $text, string $route, string|array $access) => [
    'uniqid' => $uniqid,
    'type' => 'menu',
    'text' => $text,
    'route' => $route,
    'access' => $access,
    'active' => false,
    'open' => false,
    'children' => null,
];
$section = fn (string $uniqid, string $text) => ['uniqid' => $uniqid, 'type' => 'section', 'text' => $text];

return [
    'menu' => [
        $section('sectionOverview', 'Overview'),
        $item('menuDashboard', 'Dashboard', 'admin.dashboard.index', 'module.dashboard.index'),

        $section('sectionUserDevice', 'User & Device'),
        $item('menuMobileUser', 'User Mobile', 'admin.mobile-users.index', 'module.mobile-users.index'),
        $item('menuInstallation', 'Installations', 'admin.installations.index', 'module.installations.index'),
        $item('menuAnalyticsEvent', 'Analytics Events', 'admin.analytics-events.index', 'module.analytics-events.index'),

        $section('sectionMonetization', 'Monetization'),
        $item('menuPackage', 'Packages', 'admin.packages.index', 'module.packages.index'),
        $item('menuFeature', 'Features', 'admin.features.index', 'module.features.index'),
        $item('menuTransaction', 'Transaksi', 'admin.transactions.index', 'module.transactions.index'),
        $item('menuReferralCode', 'Kode Undangan', 'admin.referral-codes.index', 'module.referral-codes.index'),

        $section('sectionAppManagement', 'App Management'),
        $item('menuAppConfig', 'App Configs', 'admin.app-configs.index', 'module.app-configs.index'),
        $item('menuAppVersion', 'Versi Aplikasi', 'admin.app-version.index', 'module.app-version.index'),
        $item('menuAnnouncement', 'Pengumuman', 'admin.announcements.index', 'module.content-items.index'),
        $item('menuContent', 'Content', 'admin.content-items.index', 'module.content-items.index'),
        $item('menuContest', 'Lomba Desain', 'admin.contest.index', 'module.contest.index'),
        $item('menuTicket', 'Tiket', 'admin.tickets.index', 'module.feedback.index'),
        $item('menuFeedback', 'Masukan & Bug', 'admin.feedback.index', 'module.feedback.index'),
        $item('menuAppError', 'Laporan Error', 'admin.app-errors.index', 'module.app-errors.index'),

        $section('sectionMasterData', 'Master Data'),
        $item('menuProject', 'Projects', 'admin.projects.index', 'module.projects.index'),
        $item('menuPricebook', 'Pricebook', 'admin.pricebook.index', 'module.pricebook.index'),
        $item('menuMaterialSuggestion', 'Usulan Material', 'admin.material-suggestions.index', 'module.material-suggestions.index'),
        $item('menuAhsp', 'Pustaka AHSP', 'admin.ahsp.index', 'module.ahsp.index'),
        $item('menuPriceList', 'Daftar Harga (HSPK)', 'admin.price-lists.index', 'module.price-lists.index'),
        $item('menuRegion', 'Wilayah', 'admin.regions.index', 'module.regions.index'),

        $section('sectionSystem', 'System'),
        $item('menuUser', 'User Admin', 'admin.users.index', 'module.users.index'),
        $item('menuRole', 'Role', 'admin.roles.index', 'module.roles.index'),
        $item('menuLogActivity', 'Log Activity', 'admin.log-activity.index', 'module.log-activity.index'),
        $item('menuWhatsappSetting', 'WhatsApp & Email', 'admin.whatsapp-settings.index', 'module.whatsapp-settings.index'),
    ],
];
