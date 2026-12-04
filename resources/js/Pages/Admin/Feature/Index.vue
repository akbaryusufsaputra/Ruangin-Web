<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Feature Master"
    subtitle="Katalog fitur Free/Pro dan mapping-nya ke paket"
    noun="Fitur"
    permission="module.features"
    :table-route="route('admin.features.table')"
    :query="query"
    :create-route="route('admin.features.create')"
    :edit-route="(row) => route('admin.features.edit', { feature: row.id })"
    :destroy-route="(row) => route('admin.features.destroy', { feature: row.id })"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[category]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua kategori</option>
        <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
      </select>
    </template>
    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.name }}</p>
        <p class="text-xs text-ink-muted font-mono">{{ row.feature_code }}</p>
      </div>
    </template>
    <template #cell.is_active="{ row }">
      <span class="badge" :class="row.is_active ? 'badge-state-on' : 'badge-state-off'">{{ row.is_active ? "Aktif" : "Nonaktif" }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";

const props = defineProps({ breadcrumbs: Array, categories: Array });

const index = ref(null);
const query = reactive({ "filters[category]": "" });
const categoryLabel = (v) => props.categories.find((c) => c.value === v)?.label ?? v;

const columns = [
  { uniqid: "sort_order", label: "Urutan", field: "sort_order" },
  { uniqid: "name", label: "Fitur", field: "name" },
  { uniqid: "category", label: "Kategori", field: (row) => categoryLabel(row.category) },
  { uniqid: "packages_count", label: "Dipakai Paket", field: "packages_count" },
  { uniqid: "min_app_version", label: "Min. Versi App", field: (row) => row.min_app_version ?? "-" },
  { uniqid: "is_active", label: "Status", field: "is_active" },
];
</script>
