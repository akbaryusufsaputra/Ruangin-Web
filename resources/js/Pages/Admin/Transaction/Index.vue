<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Transaksi"
    subtitle="Pembelian paket lewat Google Play (otomatis) dan assign manual oleh admin"
    noun="Transaksi"
    permission="module.transactions"
    :table-route="route('admin.transactions.table')"
    :query="query"
    :columns="columns"
    hide-actions
  >
    <template #before-table>
      <div class="grid gap-4 grid-cols-1 sm:grid-cols-3 mb-5">
        <article class="stat-card">
          <span class="stat-card__label">Total Pendapatan (Lunas)</span>
          <p class="stat-card__value">Rp{{ formatMoney(summary.approvedTotal) }}</p>
          <p class="text-sm text-ink-muted">{{ summary.approvedCount }} transaksi lunas</p>
        </article>
        <article class="stat-card">
          <span class="stat-card__label">Menunggu Pembayaran</span>
          <p class="stat-card__value">Rp{{ formatMoney(summary.pendingTotal) }}</p>
          <p class="text-sm text-ink-muted">{{ summary.pendingCount }} pembayaran Google Play belum selesai</p>
        </article>
        <article class="stat-card">
          <span class="stat-card__label">Refund</span>
          <p class="stat-card__value">Rp{{ formatMoney(summary.refundedTotal) }}</p>
          <p class="text-sm text-ink-muted">{{ summary.refundedCount }} transaksi dibatalkan Google Play</p>
        </article>
      </div>
    </template>

    <template #filters>
      <select v-model="query['filters[status]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
      </select>
      <select v-model="query['filters[source]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua sumber</option>
        <option v-for="s in sources" :key="s.value" :value="s.value">{{ s.label }}</option>
      </select>
    </template>

    <template #cell.code="{ row }">
      <span class="font-mono text-xs font-semibold text-ink-strong whitespace-nowrap">{{ row.code }}</span>
      <p v-if="row.external_order_id" class="font-mono text-[0.65rem] text-ink-muted whitespace-nowrap">{{ row.external_order_id }}</p>
    </template>
    <template #cell.user="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">
          <Link v-if="canOpenUser(row.user)" :href="route('admin.mobile-users.show', { user: row.user.id })" class="hover:underline">{{ row.user.name }}</Link>
          <template v-else>{{ row.user?.name ?? "-" }}</template>
        </p>
        <p class="text-xs text-ink-muted">{{ row.user?.email }}</p>
      </div>
    </template>
    <template #cell.package="{ row }">
      <span class="badge badge-primary">{{ row.package?.name ?? "-" }}</span>
      <p class="text-xs text-ink-muted mt-1">{{ label(sources, row.source) }}</p>
    </template>
    <template #cell.amount="{ row }">
      <div class="tnum whitespace-nowrap">
        <p class="font-semibold text-ink-strong">Rp{{ formatMoney(row.amount_paid_idr ?? row.amount_idr) }}</p>
        <p v-if="row.amount_paid_idr === null" class="text-xs text-ink-muted">tagihan</p>
        <p v-else-if="row.amount_paid_idr !== row.amount_idr" class="text-xs text-ink-muted">harga Rp{{ formatMoney(row.amount_idr) }}</p>
      </div>
    </template>
    <template #cell.status="{ value }">
      <span class="badge" :class="{ pending: 'badge-warning', approved: 'badge-success', rejected: 'badge-neutral', refunded: 'badge-danger' }[value]">{{ label(statuses, value) }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime, formatMoney, hasAccess } from "@/mixins";

const page = usePage();
const canOpenUser = (user) => user && !user.deleted_at && hasAccess("module.mobile-users.index", page.props.currentUser.role.permissions);

const props = defineProps({ breadcrumbs: Array, statuses: Array, sources: Array, paymentMethods: Array, summary: Object });

const index = ref(null);
const query = reactive({ "filters[status]": "", "filters[source]": "" });
const label = (options, value) => options.find((o) => o.value === value)?.label ?? value ?? "-";

const columns = [
  { uniqid: "code", label: "Kode", field: "code" },
  { uniqid: "requested_at", label: "Waktu Request", field: (row) => formatDateTime(row.requested_at, true) },
  { uniqid: "user", label: "Pengguna", field: "user" },
  { uniqid: "package", label: "Paket", field: "package" },
  { uniqid: "amount", label: "Nominal", field: "amount_paid_idr" },
  { uniqid: "status", label: "Status", field: "status" },
  { uniqid: "approved_at", label: "Lunas / Batal", field: (row) => (row.approved_at || row.rejected_at ? formatDateTime(row.approved_at ?? row.rejected_at, true) : "-") },
  { uniqid: "expires_at", label: "Aktif s/d", field: (row) => (row.expires_at ? formatDateTime(row.expires_at, true) : "-") },
  { uniqid: "payment_method", label: "Metode", field: (row) => label(props.paymentMethods, row.payment_method) },
  { uniqid: "processor", label: "Diproses Oleh", field: (row) => row.processor?.name ?? (row.source === "google_play" ? "Otomatis" : "-") },
];
</script>
