<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Kode Undangan"
    subtitle="Kode untuk tiap video: penontonnya dapat Pro 7 hari saat daftar"
    noun="Kode"
    permission="module.referral-codes"
    :table-route="route('admin.referral-codes.table')"
    :create-route="route('admin.referral-codes.create')"
    :edit-route="(row) => route('admin.referral-codes.edit', { referralCode: row.id })"
    :columns="columns"
  >
    <template #before-table>
      <section class="admin-card mb-6">
        <div class="flex items-center gap-4">
          <div v-if="canSwitch" class="shrink-0"><SwitchRadio :model-value="enabled" :disabled="busy" @update:model-value="toggleFeature" /></div>
          <div class="text-sm">
            <p class="font-semibold text-ink-strong">Ajak teman {{ enabled ? "menyala" : "mati" }}</p>
            <p class="text-ink-muted">{{ enabled ? "Kode bisa dipakai saat daftar dan hadiah berjalan." : "Kode tidak bisa dipakai dan tidak ada hadiah baru." }}<template v-if="!canSwitch"> Hanya Super Admin yang bisa mengubah ini.</template></p>
          </div>
        </div>
      </section>
      <div class="grid gap-4 grid-cols-2 lg:grid-cols-4 mb-6">
        <div v-for="c in cards" :key="c.label" class="stat-card">
          <span class="stat-card__label">{{ c.label }}</span>
          <p class="stat-card__value">{{ c.value }}</p>
          <p class="text-sm text-ink-muted">{{ c.hint }}</p>
        </div>
      </div>
    </template>
    <template #cell.code="{ row }">
      <div class="text-left">
        <p class="font-mono font-semibold text-ink-strong">{{ row.code }}</p>
        <p class="text-xs text-ink-muted">{{ row.name }}</p>
      </div>
    </template>
    <template #cell.state="{ row }">
      <span class="badge" :class="STATE[row.state].badge">{{ STATE[row.state].text }}</span>
    </template>
    <template #row-actions="{ row }">
      <button v-if="canEdit" type="button" class="btn-secondary px-3 py-1.5 text-xs" :disabled="busy" @click="toggleCode(row)">{{ row.state === "off" ? "Nyalakan" : "Matikan" }}</button>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { computed, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import SwitchRadio from "@/Components/Input/SwitchRadio.vue";
import { hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, enabled: Boolean, canSwitch: Boolean, totals: Object });

const STATE = {
  active: { text: "Aktif", badge: "badge-state-on" },
  waiting: { text: "Belum tayang", badge: "badge-neutral" },
  full: { text: "Kuota habis", badge: "badge-warning" },
  ended: { text: "Sudah lewat", badge: "badge-state-off" },
  off: { text: "Dimatikan", badge: "badge-state-off" },
};

const index = ref(null);
const busy = ref(false);
const canEdit = hasAccess("module.referral-codes.edit", usePage().props.currentUser.role.permissions);
const day = (v) => (v ? new Date(`${v}T00:00:00`).toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" }) : "-");

const cards = computed(() => [
  { label: "Teman diajak pengguna", value: props.totals.friends, hint: "lewat kode pribadi" },
  { label: "Hadiah ditahan", value: props.totals.held, hint: "menunggu dicek 3 hari" },
  { label: "Hadiah lolos", value: props.totals.given, hint: "tersimpan, jalan, atau selesai" },
  { label: "Hadiah ditolak", value: props.totals.refused, hint: "refund atau melanggar aturan" },
]);

const columns = [
  { uniqid: "code", label: "Kode", field: "code" },
  { uniqid: "air_date", label: "Tayang", field: (row) => day(row.air_date) },
  { uniqid: "closes_on", label: "Berlaku sampai", field: (row) => day(row.closes_on) },
  { uniqid: "signups", label: "Pendaftar", field: (row) => `${row.signups} / ${row.max_uses}` },
  { uniqid: "buyers", label: "Pembeli", field: "buyers" },
  { uniqid: "revenue", label: "Pemasukan", field: (row) => `Rp${row.revenue.toLocaleString("id-ID")}` },
  { uniqid: "state", label: "Status", field: "state" },
];

const post = (url, data = {}) => router.post(url, data, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false), onSuccess: () => index.value?.reload() });

function toggleFeature(on) {
  if (!confirm(on ? "Nyalakan ajak teman untuk semua pengguna?" : "Matikan ajak teman? Kode langsung tidak bisa dipakai dan hadiah yang menunggu ikut berhenti.")) return;
  post(route("admin.referral-codes.switch"), { enabled: on });
}

function toggleCode(row) {
  if (row.state !== "off" && !confirm(`Matikan kode ${row.code}? Kode ini langsung tidak bisa dipakai.`)) return;
  post(route("admin.referral-codes.toggle", { referralCode: row.id }));
}
</script>
