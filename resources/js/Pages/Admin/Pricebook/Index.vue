<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Master Harga Material"
    subtitle="Harga satuan material yang disinkronkan ke aplikasi mobile"
    noun="Harga Material"
    permission="module.pricebook"
    :table-route="route('admin.pricebook.table')"
    :query="query"
    :create-route="route('admin.pricebook.create')"
    :edit-route="(row) => route('admin.pricebook.edit', { pricebookEntry: row.id })"
    :destroy-route="(row) => route('admin.pricebook.destroy', { pricebookEntry: row.id })"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[category]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua kategori</option>
        <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
      </select>
    </template>
    <template #cell.label="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.label }}</p>
        <p class="text-xs text-ink-muted font-mono">{{ row.key }}</p>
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
import { formatDateTime, formatMoney } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, categories: Array });

const index = ref(null);
const query = reactive({ "filters[category]": "" });

const columns = [
  { uniqid: "label", label: "Material", field: "label" },
  { uniqid: "category", label: "Kategori", field: (row) => props.categories.find((c) => c.value === row.category)?.label ?? row.category },
  { uniqid: "unit", label: "Satuan", field: "unit" },
  { uniqid: "price_idr", label: "Harga", field: (row) => `Rp${formatMoney(row.price_idr)}` },
  { uniqid: "is_active", label: "Status", field: "is_active" },
  { uniqid: "editor", label: "Diubah Oleh", field: (row) => row.editor?.name ?? "-" },
  { uniqid: "updated_at", label: "Diperbarui", field: (row) => formatDateTime(row.updated_at) },
];
</script>
