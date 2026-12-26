<template>
  <ResourceIndex
    :breadcrumbs="breadcrumbs"
    title="Installations"
    subtitle="Perangkat yang memasang aplikasi SketYuk!"
    noun="Installation"
    permission="module.installations"
    :table-route="route('admin.installations.table')"
    :destroy-route="(row) => route('admin.installations.destroy', { installation: row.id })"
    :columns="columns"
  >
    <template #cell.install_uuid="{ value }">
      <span class="font-mono text-xs">{{ value }}</span>
    </template>
    <template #cell.platform="{ value }">
      <span class="badge badge-info">{{ value }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";

defineProps({ breadcrumbs: Array });

const columns = [
  { uniqid: "install_uuid", label: "Install UUID", field: "install_uuid" },
  { uniqid: "user", label: "User", field: (row) => row.user?.name ?? "Guest" },
  { uniqid: "platform", label: "Platform", field: "platform" },
  { uniqid: "app_version", label: "Versi App", field: "app_version" },
  { uniqid: "device_model", label: "Perangkat", field: (row) => row.device_model ?? "-" },
  { uniqid: "events_count", label: "Event", field: "events_count" },
  { uniqid: "last_seen_at", label: "Terakhir Aktif", field: (row) => formatDateTime(row.last_seen_at) },
];
</script>
