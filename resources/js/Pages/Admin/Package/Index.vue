<template>
  <ResourceIndex
    :breadcrumbs="breadcrumbs"
    title="Master Package"
    subtitle="Paket langganan Free & Pro yang dijual di aplikasi mobile"
    noun="Paket"
    permission="module.packages"
    :table-route="route('admin.packages.table')"
    :create-route="route('admin.packages.create')"
    :edit-route="(row) => route('admin.packages.edit', { package: row.id })"
    :destroy-route="(row) => route('admin.packages.destroy', { package: row.id })"
    :row-deletable="(row) => !coreCodes.includes(row.code) && !row.users_count"
    :columns="columns"
  >
    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.name }}</p>
        <p class="text-xs text-ink-muted font-mono">{{ row.code }}</p>
      </div>
    </template>
    <template #cell.tier="{ row }">
      <span class="badge" :class="row.is_pro ? 'badge-success' : 'badge-neutral'">{{ row.is_pro ? "PRO" : "FREE" }}</span>
    </template>
    <template #cell.is_active="{ row }">
      <span class="badge" :class="row.is_active ? 'badge-state-on' : 'badge-state-off'">{{ row.is_active ? "Aktif" : "Nonaktif" }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";

defineProps({ breadcrumbs: Array, coreCodes: Array });

const columns = [
  { uniqid: "sort_order", label: "Urutan", field: "sort_order" },
  { uniqid: "name", label: "Nama Paket", field: "name" },
  { uniqid: "tier", label: "Tier", field: "is_pro" },
  { uniqid: "price", label: "Harga", field: "formatted_price" },
  { uniqid: "duration", label: "Durasi", field: "duration_summary" },
  { uniqid: "users_count", label: "User Pemakai", field: "users_count" },
  { uniqid: "is_active", label: "Status", field: "is_active" },
];
</script>
