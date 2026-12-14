<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Master Pustaka AHSP"
    subtitle="Analisa harga satuan pekerjaan per daerah yang ditarik aplikasi untuk RAB"
    noun="Pustaka AHSP"
    permission="module.ahsp"
    :table-route="route('admin.ahsp.table')"
    :query="query"
    :create-route="route('admin.ahsp.create')"
    :edit-route="(row) => route('admin.ahsp.edit', { ahspLibrary: row.id })"
    :destroy-route="(row) => route('admin.ahsp.destroy', { ahspLibrary: row.id })"
    :row-deletable="(row) => !row.published_at"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[is_active]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option value="1">Aktif</option>
        <option value="0">Nonaktif</option>
      </select>
    </template>
    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.name }}</p>
        <p class="text-xs text-ink-muted font-mono">{{ row.code }} · v{{ row.version }}</p>
      </div>
    </template>
    <template #cell.status="{ row }">
      <div class="flex flex-wrap justify-center gap-1">
        <span class="badge" :class="row.published_at ? 'badge-success' : 'badge-warning'">{{ row.published_at ? "Terbit" : "Draf" }}</span>
        <span class="badge" :class="row.is_active ? 'badge-state-on' : 'badge-state-off'">{{ row.is_active ? "Aktif" : "Nonaktif" }}</span>
      </div>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";

defineProps({ breadcrumbs: Array, regions: Array, workKeys: Array, kinds: Array });

const index = ref(null);
const query = reactive({ "filters[is_active]": "" });

const columns = [
  { uniqid: "name", label: "Pustaka", field: "name" },
  { uniqid: "region_code", label: "Wilayah", field: (row) => row.region_code ?? "Nasional" },
  { uniqid: "year", label: "Tahun", field: "year" },
  { uniqid: "items_count", label: "Item", field: "items_count" },
  { uniqid: "status", label: "Status", field: "published_at" },
  { uniqid: "updated_at", label: "Diperbarui", field: (row) => formatDateTime(row.updated_at) },
];
</script>
