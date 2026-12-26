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
            <h1 class="page-header__title">SketYuk! Control Panel</h1>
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

      <section class="admin-card">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
          <div>
            <h2 class="font-nav text-base font-semibold text-ink-strong">Pendapatan Bulanan</h2>
            <p class="text-sm text-ink-muted">Transaksi lunas (Google Play &amp; assign manual), berdasarkan tanggal lunas</p>
          </div>
          <label class="flex items-center gap-2 text-sm font-semibold text-ink">
            Bulan
            <input type="month" class="admin-input py-2 w-auto" :value="revenue.month" :max="currentMonth" @change="changeMonth($event.target.value)" />
          </label>
        </div>

        <div class="grid gap-4 grid-cols-1 lg:grid-cols-3">
          <div class="space-y-1">
            <p class="text-sm text-ink-muted">Total {{ revenue.label }}</p>
            <p class="stat-card__value">Rp{{ formatMoney(revenue.total) }}</p>
            <p class="text-sm text-ink-muted">{{ revenue.count }} transaksi lunas</p>
            <p class="text-sm" :class="changeClass">{{ changeText }}</p>

            <div v-if="revenue.byPackage.length" class="pt-3">
              <p class="text-xs font-semibold text-ink-muted mb-2">Per paket</p>
              <ul class="space-y-1.5 text-sm">
                <li v-for="row in revenue.byPackage" :key="row.package" class="flex justify-between gap-3">
                  <span>{{ row.package }} <span class="text-ink-muted">· {{ row.count }}x</span></span>
                  <span class="tnum font-medium text-ink-strong">Rp{{ formatMoney(row.total) }}</span>
                </li>
              </ul>
            </div>
          </div>

          <div class="lg:col-span-2">
            <p class="text-xs font-semibold text-ink-muted mb-2">12 bulan terakhir</p>
            <div class="flex items-end gap-1.5 h-44" role="list" aria-label="Pendapatan 12 bulan terakhir">
              <button
                v-for="m in revenue.trend"
                :key="m.month"
                type="button"
                role="listitem"
                class="group flex-1 h-full flex flex-col justify-end items-center gap-1 min-w-0"
                :title="`${m.label}: Rp${formatMoney(m.total)}`"
                @click="changeMonth(m.month)"
              >
                <span
                  class="w-full rounded-t-sm transition-colors"
                  :class="m.month === revenue.month ? 'bg-accent' : 'bg-accent-tint group-hover:bg-accent/50'"
                  :style="{ height: barHeight(m.total) }"
                ></span>
                <span class="text-[0.65rem] text-ink-muted truncate w-full text-center" :class="{ 'font-semibold text-ink-strong': m.month === revenue.month }">{{ m.short }}</span>
              </button>
            </div>
          </div>
        </div>
      </section>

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
import { Head, Link, router } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatMoney } from "@/mixins";

const props = defineProps({
  breadcrumbs: Array,
  stats: Object,
  revenue: Object,
  latestUpgrades: { type: Array, default: () => [] },
});

const now = new Date();
const currentMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}`;

const changeMonth = (month) => {
  if (!month || month === props.revenue.month) return;
  router.get(route("admin.dashboard.index"), { month }, { only: ["revenue"], preserveState: true, preserveScroll: true, replace: true });
};

const trendMax = computed(() => Math.max(...props.revenue.trend.map((m) => m.total), 0));
const barHeight = (total) => (trendMax.value > 0 && total > 0 ? `${Math.max((total / trendMax.value) * 85, 3)}%` : "2px");

const changeText = computed(() => {
  const { changePercent, previousTotal } = props.revenue;
  if (changePercent === null) return previousTotal === 0 ? "Bulan sebelumnya: Rp0" : "";
  const sign = changePercent > 0 ? "+" : "";
  return `${sign}${changePercent}% dari bulan sebelumnya (Rp${formatMoney(previousTotal)})`;
});
const changeClass = computed(() => {
  const p = props.revenue.changePercent;
  return p > 0 ? "text-accent-dark" : p < 0 ? "text-danger" : "text-ink-muted";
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
    label: "Total Pendapatan",
    value: `Rp${formatMoney(s.manualRevenue)}`,
    meta: `Semua transaksi lunas · ${s.pendingTransactions} menunggu pembayaran`,
    link: { label: "Lihat transaksi", route: "admin.transactions.index", access: "module.transactions.index" },
  },
  { label: "Proyek Tersinkronisasi", value: `${num(s.projects)} Proyek`, meta: `Total luas: ${num(s.totalArea, 1)} m²` },
  { label: "Total Estimasi RAB", value: `Rp${formatMoney(s.totalRab)}`, meta: "Akumulasi Proyek & Quick Calc" },
  {
    label: "Master Pricebook Aktif",
    value: `${num(s.pricebookCount)} Material`,
    meta: "Siap disinkronkan ke aplikasi Mobile",
    link: { label: "Kelola pricebook", route: "admin.pricebook.index", access: "module.pricebook.index" },
  },
  {
    label: "Masukan Baru",
    value: `${num(s.newFeedback)} Masukan`,
    meta: "Berstatus Baru, belum ditinjau",
    badge: s.newFeedback ? "Perlu dicek" : null,
    badgeClass: "badge-warning",
    link: { label: "Buka Masukan & Bug", route: "admin.feedback.index", access: "module.feedback.index" },
  },
  {
    label: "Tiket Belum Selesai",
    value: `${num(s.openTickets)} Tiket`,
    meta: "Semua status selain Selesai",
    link: { label: "Buka Tiket", route: "admin.tickets.index", access: "module.feedback.index" },
  },
  {
    label: "Bug Belum Selesai",
    value: `${num(s.openBugReports)} Laporan`,
    meta: "Semua status selain Selesai",
    link: { label: "Buka Masukan & Bug", route: "admin.feedback.index", access: "module.feedback.index" },
  },
  {
    label: "Error Fatal 7 Hari",
    value: `${num(s.fatalErrors7d)} Kejadian`,
    meta: "Error fatal dari aplikasi, 7 hari terakhir",
    badge: s.fatalErrors7d ? "Fatal" : null,
    badgeClass: "badge-danger",
    link: { label: "Buka Laporan Error", route: "admin.app-errors.index", access: "module.app-errors.index" },
  },
]);
</script>
