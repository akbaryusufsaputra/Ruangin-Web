<template>
  <Head :title="user.name" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">
            {{ user.name }}
            <span v-if="isFounder(user)" class="badge badge-warning ml-1">Founder</span>
          </h1>
          <p class="page-header__subtitle">{{ user.email }}</p>
        </div>
      </header>
    </template>

    <div class="admin-card">
      <dl class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div v-for="item in profile" :key="item.label">
          <dt class="admin-label">{{ item.label }}</dt>
          <dd class="text-ink-strong">{{ item.value ?? "-" }}</dd>
        </div>
        <div>
          <dt class="admin-label">Paket</dt>
          <dd><span class="badge" :class="packageBadge(user).cls">{{ packageBadge(user).text }}</span></dd>
        </div>
      </dl>
    </div>

    <section class="admin-card mt-6">
      <h2 class="text-lg font-semibold text-ink-strong mb-3">Riwayat Paket</h2>
      <div class="overflow-x-auto">
        <table class="admin-table w-full text-sm">
          <thead><tr><th class="text-left">Tanggal</th><th class="text-left">Dari → Ke</th><th class="text-left">Masa Aktif</th><th class="text-left">Metode</th><th class="text-right">Bayar</th><th class="text-left">Oleh</th></tr></thead>
          <tbody>
            <tr v-for="h in packageHistories" :key="h.id">
              <td>{{ formatDateTime(h.created_at) }}</td>
              <td>{{ h.from_package?.name ?? "-" }} → {{ h.to_package?.name ?? "-" }}</td>
              <td>{{ h.expires_at ? formatDateTime(h.expires_at) : "Selamanya" }}</td>
              <td>{{ h.payment_method ?? "-" }}</td>
              <td class="text-right tnum">Rp{{ formatMoney(h.amount_paid_idr ?? 0) }}</td>
              <td>{{ h.admin?.name ?? "-" }}</td>
            </tr>
            <tr v-if="!packageHistories.length"><td colspan="6" class="text-center text-ink-muted">Belum ada riwayat paket.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="transactions" class="admin-card mt-6">
      <h2 class="text-lg font-semibold text-ink-strong mb-3">Transaksi</h2>
      <div class="overflow-x-auto">
        <table class="admin-table w-full text-sm">
          <thead><tr><th class="text-left">Kode</th><th class="text-left">Paket</th><th class="text-left">Sumber</th><th class="text-left">Status</th><th class="text-right">Nominal</th><th class="text-left">Tanggal</th><th class="text-left">Berakhir</th></tr></thead>
          <tbody>
            <tr v-for="t in transactions" :key="t.id">
              <td class="font-mono text-xs">{{ t.code }}<p v-if="t.external_order_id" class="text-ink-muted">{{ t.external_order_id }}</p></td>
              <td>{{ t.package?.name ?? "-" }}</td>
              <td>{{ t.source }}</td>
              <td><span class="badge badge-neutral">{{ t.status }}</span></td>
              <td class="text-right tnum">Rp{{ formatMoney(t.amount_paid_idr ?? t.amount_idr ?? 0) }}</td>
              <td>{{ formatDateTime(t.requested_at) }}</td>
              <td>{{ formatDateTime(t.expires_at) }}</td>
            </tr>
            <tr v-if="!transactions.length"><td colspan="7" class="text-center text-ink-muted">Belum ada transaksi.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="installations" class="admin-card mt-6">
      <h2 class="text-lg font-semibold text-ink-strong mb-3">Perangkat</h2>
      <div class="overflow-x-auto">
        <table class="admin-table w-full text-sm">
          <thead><tr><th class="text-left">Perangkat</th><th class="text-left">Platform</th><th class="text-left">Versi Aplikasi</th><th class="text-left">Terakhir Aktif</th></tr></thead>
          <tbody>
            <tr v-for="d in installations" :key="d.id">
              <td>{{ d.device_model ?? "-" }}</td>
              <td>{{ d.platform ?? "-" }}</td>
              <td>{{ d.app_version ?? "-" }}</td>
              <td>{{ formatDateTime(d.last_seen_at) }}</td>
            </tr>
            <tr v-if="!installations.length"><td colspan="4" class="text-center text-ink-muted">Belum ada perangkat.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="feedback" class="admin-card mt-6">
      <h2 class="text-lg font-semibold text-ink-strong mb-3">Masukan & Laporan Bug</h2>
      <div class="overflow-x-auto">
        <table class="admin-table w-full text-sm">
          <thead><tr><th class="text-left">Judul</th><th class="text-left">Kategori</th><th class="text-left">Status</th><th class="text-left">Versi</th><th class="text-left">Tanggal</th></tr></thead>
          <tbody>
            <tr v-for="f in feedback" :key="f.id">
              <td>
                <Link :href="route('admin.feedback.show', { feedback: f.id })" class="font-semibold text-primary hover:underline">{{ f.title }}</Link>
                <span v-if="f.is_hidden" class="badge badge-neutral ml-1">Disembunyikan</span>
              </td>
              <td>{{ feedbackCategories[f.category] ?? f.category }}</td>
              <td><span class="badge badge-neutral">{{ feedbackStatuses[f.status] ?? f.status }}</span></td>
              <td>{{ f.app_version ?? "-" }}</td>
              <td>{{ formatDateTime(f.created_at) }}</td>
            </tr>
            <tr v-if="!feedback.length"><td colspan="5" class="text-center text-ink-muted">Belum ada masukan.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="appErrors" class="admin-card mt-6">
      <h2 class="text-lg font-semibold text-ink-strong mb-3">Error Terakhir</h2>
      <div class="overflow-x-auto">
        <table class="admin-table w-full text-sm">
          <thead><tr><th class="text-left">Waktu</th><th class="text-left">Versi</th><th class="text-left">Lokasi</th><th class="text-left">Error</th></tr></thead>
          <tbody>
            <tr v-for="e in appErrors" :key="e.id">
              <td class="whitespace-nowrap">{{ formatDateTime(e.event_time) }}</td>
              <td>{{ e.app_version ?? "-" }}</td>
              <td class="font-mono text-xs">{{ e.properties_json?.where ?? "-" }}</td>
              <td class="break-all">
                <span v-if="e.properties_json?.fatal" class="badge badge-danger mr-1">Fatal</span>
                <span class="font-mono text-xs">{{ e.properties_json?.type }}</span>
                {{ e.properties_json?.message }}
              </td>
            </tr>
            <tr v-if="!appErrors.length"><td colspan="4" class="text-center text-ink-muted">Tidak ada error.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <div class="mt-6 flex justify-end">
      <Link :href="route('admin.mobile-users.index')" class="btn-secondary">Kembali</Link>
    </div>
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatDateTime, formatMoney } from "@/mixins";
import { isFounder, packageBadge } from "@/Pages/Admin/User/helpers";

// Sections the admin may not open arrive as null and are not rendered.
const props = defineProps({
  breadcrumbs: Array,
  user: Object,
  packageHistories: Array,
  transactions: Array,
  installations: Array,
  feedback: Array,
  appErrors: Array,
  feedbackCategories: Object,
  feedbackStatuses: Object,
});
const u = props.user;

const profile = [
  { label: "Telepon", value: u.phone },
  { label: "Login", value: u.google_id ? "Google" : "Email" },
  { label: "Status", value: u.is_active ? "Aktif" : "Nonaktif" },
  { label: "Mulai Paket", value: u.package_started_at ? formatDateTime(u.package_started_at) : null },
  { label: "Masa Aktif Sampai", value: u.package_expires_at ? formatDateTime(u.package_expires_at) : u.package?.is_pro ? "Selamanya" : null },
  { label: "Catatan Paket", value: u.package_note },
  { label: "Profesi", value: u.profession },
  { label: "Usaha", value: u.business_name },
  { label: "Jumlah Proyek", value: u.projects_count },
  { label: "Daftar", value: formatDateTime(u.created_at) },
  { label: "Login Terakhir", value: u.last_login_at ? formatDateTime(u.last_login_at) : null },
];
</script>
