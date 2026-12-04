<template>
  <Head title="Dashboard" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <div class="space-y-5">
      <header class="page-header">
        <div class="min-w-0">
          <div class="flex items-center gap-3 flex-wrap">
            <h1 class="page-header__title">Ruangin Control Panel</h1>
            <span class="status-pill">Live</span>
          </div>
          <p class="page-header__subtitle">Ringkasan pengguna, paket, proyek, dan pricebook</p>
        </div>
      </header>

      <div class="grid gap-4 grid-cols-1 sm:grid-cols-2 xl:grid-cols-3">
        <article v-for="card in cards" :key="card.label" class="stat-card">
          <div class="stat-card__head">
            <span class="stat-card__label">{{ card.label }}</span>
            <span v-if="card.badge" class="badge" :class="card.badgeClass">{{ card.badge }}</span>
          </div>
          <p class="stat-card__value">{{ card.value }}</p>
          <p class="text-sm text-ink-muted">{{ card.meta }}</p>
          <Link v-if="card.link && hasAccess(card.link.access, $page.props.currentUser.role.permissions)" :href="route(card.link.route)" class="text-xs font-semibold text-accent-dark">
            {{ card.link.label }}
          </Link>
        </article>
      </div>

      <section v-if="latestUpgrades.length" class="admin-card">
        <h2 class="font-nav text-base font-semibold text-ink-strong mb-4">5 Upgrade Paket Terakhir</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-sm border-collapse">
            <thead>
              <tr class="border-b border-hairline">
                <th v-for="h in ['Waktu', 'User', 'Paket', 'Dibayar', 'Berlaku s/d', 'Oleh', 'Catatan']" :key="h" class="py-2 pr-4 text-left font-semibold text-ink-muted whitespace-nowrap">{{ h }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in latestUpgrades" :key="row.id" class="border-b border-hairline last:border-b-0">
                <td class="py-3 pr-4 whitespace-nowrap">{{ formatDateTime(row.created_at) }}</td>
                <td class="py-3 pr-4 font-medium text-ink-strong">{{ row.user?.name ?? "-" }}</td>
                <td class="py-3 pr-4"><span class="badge badge-primary">{{ row.to_package?.name ?? "-" }}</span></td>
                <td class="py-3 pr-4 tnum">Rp{{ formatMoney(row.amount_paid_idr ?? 0) }}</td>
                <td class="py-3 pr-4 whitespace-nowrap">{{ row.expires_at ? formatDate(row.expires_at) : "Selamanya" }}</td>
                <td class="py-3 pr-4">{{ row.admin?.name ?? "-" }}</td>
                <td class="py-3 pr-4 text-ink-muted">{{ row.notes ?? "" }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </admin-layout>
</template>

<script setup>
import { computed } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatMoney } from "@/mixins";

const props = defineProps({
  breadcrumbs: Array,
  stats: Object,
  latestUpgrades: { type: Array, default: () => [] },
});

const s = props.stats;
const num = (v, digits = 0) => Number(v).toLocaleString("id-ID", { maximumFractionDigits: digits });

const cards = computed(() => [
  {
    label: "Total Pengguna",
    value: num(s.totalUsers),
    meta: `${s.activeUsers} akun aktif · ${s.proUsers} Pro · ${s.freeUsers} Free`,
    badge: "Key figure",
    badgeClass: "badge-primary",
    link: { label: "Lihat user mobile", route: "admin.mobile-users.index", access: "module.mobile-users.index" },
  },
  { label: "User Paket Pro Aktif", value: `${num(s.proUsers)} User`, meta: `${s.packageCount} master package tersedia` },
  {
    label: "Rekap Pembayaran Manual",
    value: `Rp${formatMoney(s.manualRevenue)}`,
    meta: "Konfirmasi upgrade via WhatsApp",
    link: { label: "Upgrade requests", route: "admin.upgrade-requests.index", access: "module.upgrade-requests.index" },
  },
  { label: "Proyek Tersinkronisasi", value: `${num(s.projects)} Proyek`, meta: `Total luas: ${num(s.totalArea, 1)} m²` },
  { label: "Total Estimasi RAB", value: `Rp${formatMoney(s.totalRab)}`, meta: "Akumulasi Proyek & Quick Calc" },
  {
    label: "Master Pricebook Aktif",
    value: `${num(s.pricebookCount)} Material`,
    meta: "Siap disinkronkan ke aplikasi Mobile",
    link: { label: "Kelola pricebook", route: "admin.pricebook.index", access: "module.pricebook.index" },
  },
]);
</script>
