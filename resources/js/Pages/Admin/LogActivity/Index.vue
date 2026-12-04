<template>
  <ResourceIndex
    :breadcrumbs="breadcrumbs"
    title="Log Activity"
    subtitle="Riwayat login, perubahan paket, update harga, dan sinkronisasi"
    noun="Log"
    permission="module.log-activity"
    :table-route="route('admin.log-activity.table')"
    :columns="columns"
  >
    <template #cell.logAction="{ value }">
      <span class="badge" :class="actionBadge(value)">{{ value }}</span>
    </template>
    <template #row-actions="{ row }">
      <Link :href="route('admin.log-activity.detail', { activityLog: row.id })" title="Detail" class="btn-icon text-primary">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
          <circle cx="12" cy="12" r="3" />
        </svg>
      </Link>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { Link } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";
import { actionBadge } from "@/Pages/Admin/LogActivity/badges";

defineProps({ breadcrumbs: Array });

const columns = [
  { uniqid: "created_at", label: "Waktu", field: "created_at", format: (v) => formatDateTime(v), sortable: true, sortOrder: "desc" },
  { uniqid: "user", label: "User", field: (row) => row.user?.name ?? "Sistem" },
  { uniqid: "logAction", label: "Aksi", field: "action" },
  { uniqid: "description", label: "Deskripsi", field: "description", classes: "px-4 py-2 md:py-4 text-left" },
  { uniqid: "ip_address", label: "IP", field: "ip_address" },
];
</script>
