<template>
  <ResourceIndex
    :breadcrumbs="breadcrumbs"
    title="Role & Hak Akses"
    subtitle="Atur role dan centang hak akses tiap role"
    noun="Role"
    permission="module.roles"
    :table-route="route('admin.roles.table')"
    :create-route="route('admin.roles.create')"
    :edit-route="(row) => route('admin.roles.edit', { role: row.id })"
    :destroy-route="(row) => route('admin.roles.destroy', { role: row.id })"
    :row-deletable="(row) => !locked.includes(row.slug)"
    :columns="columns"
  >
    <template #cell.type="{ value }">
      <span class="badge" :class="value === 'Administrator' ? 'badge-primary' : 'badge-neutral'">{{ value }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";

defineProps({ breadcrumbs: Array });

const locked = ["super-admin", "admin", "staff"];

const columns = [
  { uniqid: "name", label: "Role", field: "name", classes: "px-4 py-2 md:py-4 text-left" },
  { uniqid: "type", label: "Tipe", field: "type" },
  { uniqid: "users_count", label: "Jumlah User", field: "users_count" },
  { uniqid: "permissions", label: "Hak Akses", field: (row) => `${(row.permissions ?? []).length} akses` },
];
</script>
