<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Analytics Events"
    subtitle="Event funnel penggunaan aplikasi"
    noun="Event"
    permission="module.analytics-events"
    :table-route="route('admin.analytics-events.table')"
    :query="query"
    :columns="columns"
    hide-actions
  >
    <template #filters>
      <select v-model="query['filters[event_name]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua event</option>
        <option v-for="e in events" :key="e" :value="e">{{ e }}</option>
      </select>
    </template>
    <template #cell.event_name="{ value }">
      <span class="badge" :class="badge(value)">{{ value }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";

defineProps({ breadcrumbs: Array, events: Array });

const index = ref(null);
const query = reactive({ "filters[event_name]": "" });

const badge = (name = "") =>
  name.includes("purchase") ? "badge-success" : name.includes("paywall") ? "badge-warning" : name.includes("share") ? "badge-info" : "badge-neutral";

const columns = [
  { uniqid: "event_time", label: "Waktu", field: (row) => formatDateTime(row.event_time) },
  { uniqid: "event_name", label: "Event", field: "event_name" },
  { uniqid: "user", label: "User", field: (row) => row.user?.name ?? "Guest" },
  { uniqid: "install", label: "Install UUID", field: (row) => row.installation?.install_uuid ?? "-" },
  { uniqid: "app_version", label: "Versi App", field: (row) => row.app_version ?? "-" },
  { uniqid: "channel", label: "Channel", field: (row) => row.channel ?? "-" },
];
</script>
