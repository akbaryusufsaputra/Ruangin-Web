<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Proyek Tersinkronisasi"
    subtitle="Proyek & kalkulasi RAB yang disinkronkan dari aplikasi mobile"
    noun="Proyek"
    permission="module.projects"
    :table-route="route('admin.projects.table')"
    :query="query"
    :destroy-route="(row) => route('admin.projects.destroy', { project: row.id })"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[user_id]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua pemilik</option>
        <option v-for="o in owners" :key="o.value" :value="o.value">{{ o.label }}</option>
      </select>
    </template>
    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.name }}</p>
        <p class="text-xs text-ink-muted">{{ row.project_type }}</p>
      </div>
    </template>
    <template #row-actions="{ row }">
      <Link :href="route('admin.projects.show', { project: row.id })" title="Detail" class="btn-icon text-primary">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" /></svg>
      </Link>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime, formatMoney } from "@/mixins";

defineProps({ breadcrumbs: Array, owners: Array });

const index = ref(null);
const query = reactive({ "filters[user_id]": "" });

const columns = [
  { uniqid: "name", label: "Proyek", field: "name" },
  { uniqid: "user", label: "Pemilik", field: (row) => row.user?.name ?? "-" },
  { uniqid: "size", label: "Lantai · Ruang", field: (row) => `${row.floors_count} · ${row.rooms_count}` },
  { uniqid: "total_area_m2", label: "Luas", field: (row) => `${Number(row.total_area_m2).toLocaleString("id-ID")} m²` },
  { uniqid: "estimated_budget_idr", label: "Estimasi RAB", field: (row) => `Rp${formatMoney(row.estimated_budget_idr)}` },
  { uniqid: "synced_at", label: "Sync Terakhir", field: (row) => formatDateTime(row.synced_at) },
];
</script>
