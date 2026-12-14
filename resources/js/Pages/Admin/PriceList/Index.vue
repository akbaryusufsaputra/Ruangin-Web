<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Master Daftar Harga (HSPK)"
    subtitle="Harga bahan dan upah per wilayah yang dipakai aplikasi sebelum Master Pricebook"
    noun="Daftar Harga"
    permission="module.price-lists"
    :table-route="route('admin.price-lists.table')"
    :query="query"
    :create-route="route('admin.price-lists.create')"
    :edit-route="(row) => route('admin.price-lists.edit', { priceList: row.id })"
    :destroy-route="(row) => route('admin.price-lists.destroy', { priceList: row.id })"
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
        <p class="text-xs text-ink-muted">{{ row.region_code }} · {{ row.region?.name ?? "-" }}</p>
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

defineProps({ breadcrumbs: Array, regions: Array });

const index = ref(null);
const query = reactive({ "filters[is_active]": "" });

const columns = [
  { uniqid: "name", label: "Daftar Harga", field: "name" },
  { uniqid: "year", label: "Tahun", field: "year" },
  { uniqid: "entries_count", label: "Entri", field: "entries_count" },
  { uniqid: "status", label: "Status", field: "published_at" },
  { uniqid: "updated_at", label: "Diperbarui", field: (row) => formatDateTime(row.updated_at) },
];
</script>
