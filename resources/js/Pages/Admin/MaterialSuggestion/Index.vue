<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Usulan Material"
    subtitle="Material buatan user (Material Saya) untuk ditinjau. Yang disetujui tampil di aplikasi sebagai Material Komunitas."
    noun="Usulan"
    permission="module.material-suggestions"
    :table-route="route('admin.material-suggestions.table')"
    :query="query"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[status]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option v-for="o in statuses" :key="o.value" :value="o.value">{{ o.label }}</option>
      </select>
      <select v-model="query['filters[basis]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua dasar hitung</option>
        <option v-for="o in bases" :key="o.value" :value="o.value">{{ o.label }}</option>
      </select>
    </template>
    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.name }}</p>
        <p class="text-xs text-ink-muted">{{ basisLabel(row.basis) }} · {{ row.material_json?.items?.length ?? 0 }} bahan</p>
      </div>
    </template>
    <template #cell.status="{ row }">
      <span class="badge" :class="statusClass[row.status]">{{ statusLabel(row.status) }}</span>
    </template>
    <template #row-actions="{ row }">
      <Link :href="route('admin.material-suggestions.show', { materialSuggestion: row.id })" title="Detail & Review" class="btn-icon text-primary">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" /></svg>
      </Link>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, statuses: Array, bases: Array });

const index = ref(null);
const query = reactive({ "filters[status]": "", "filters[basis]": "" });

const statusClass = { pending: "badge-warning", approved: "badge-success", rejected: "badge-danger" };
const statusLabel = (v) => props.statuses.find((o) => o.value === v)?.label ?? v;
const basisLabel = (v) => props.bases.find((o) => o.value === v)?.label ?? v;

const columns = [
  { uniqid: "name", label: "Material", field: "name" },
  { uniqid: "user", label: "Pengirim", field: (row) => row.user?.name ?? "-" },
  { uniqid: "latest_version", label: "Versi", field: (row) => `v${row.latest_version}` },
  { uniqid: "status", label: "Status", field: "status" },
  { uniqid: "updated_at", label: "Dikirim", field: (row) => formatDateTime(row.updated_at, true) },
];
</script>
