<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Pengumuman"
    subtitle="Pesan untuk semua pengguna aplikasi, lewat pop up dan notifikasi HP"
    noun="Pengumuman"
    permission="module.content-items"
    :table-route="route('admin.announcements.table')"
    :query="query"
    :create-route="route('admin.announcements.create')"
    :edit-route="(row) => route('admin.announcements.edit', { announcement: row.id })"
    :destroy-route="(row) => route('admin.announcements.destroy', { announcement: row.id })"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[status]']" class="admin-input w-auto" aria-label="Status" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
      </select>
    </template>
    <template #cell.status="{ row }">
      <span class="badge" :class="state(row).badge">{{ state(row).label }}</span>
    </template>
    <template #cell.push="{ row }">
      <span v-if="!row.push" class="text-ink-muted">Tidak</span>
      <span v-else-if="row.push_sent_at" class="badge badge-state-on">Terkirim</span>
      <span v-else-if="row.push_error" class="badge badge-danger" :title="row.push_error">Gagal</span>
      <span v-else class="badge badge-warning">Menunggu</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, statuses: Array, langs: Array, pushReady: Boolean });

const index = ref(null);
const query = reactive({ "filters[status]": "" });

function state(row) {
  if (row.status === "published" && row.publish_at && new Date(row.publish_at) > new Date()) return { label: "Terjadwal", badge: "badge-warning" };
  return {
    label: props.statuses.find((s) => s.value === row.status)?.label ?? row.status,
    badge: { published: "badge-state-on", draft: "badge-warning", archived: "badge-state-off" }[row.status],
  };
}

const columns = [
  { uniqid: "title", label: "Judul", field: "title", classes: "px-4 py-2 md:py-4 text-left" },
  { uniqid: "status", label: "Status", field: "status" },
  { uniqid: "popup", label: "Pop up", field: (row) => (row.popup ? "Ya" : "Tidak") },
  { uniqid: "push", label: "Notifikasi HP", field: "push" },
  { uniqid: "publish_at", label: "Waktu tayang", field: (row) => formatDateTime(row.publish_at, true) },
];
</script>
