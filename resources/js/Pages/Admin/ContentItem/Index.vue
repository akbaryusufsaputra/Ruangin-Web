<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Konten, FAQ & Banner"
    subtitle="FAQ, banner, dan release notes untuk aplikasi. Pengumuman ada di menu sendiri"
    noun="Konten"
    permission="module.content-items"
    :table-route="route('admin.content-items.table')"
    :query="query"
    :create-route="route('admin.content-items.create')"
    :edit-route="(row) => route('admin.content-items.edit', { contentItem: row.id })"
    :destroy-route="(row) => route('admin.content-items.destroy', { contentItem: row.id })"
    :columns="columns"
  >
    <template #filters>
      <div class="flex flex-wrap gap-2">
        <select v-model="query['filters[content_type]']" class="admin-input w-auto" @change="index.reload(true)">
          <option value="">Semua tipe</option>
          <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
        </select>
        <select v-model="query['filters[status]']" class="admin-input w-auto" @change="index.reload(true)">
          <option value="">Semua status</option>
          <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
      </div>
    </template>
    <template #cell.status="{ value }">
      <span class="badge" :class="{ published: 'badge-state-on', draft: 'badge-warning', archived: 'badge-state-off' }[value]">{{ value }}</span>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, types: Array, statuses: Array });

const index = ref(null);
const query = reactive({ "filters[content_type]": "", "filters[status]": "" });

const columns = [
  { uniqid: "title", label: "Judul", field: "title", classes: "px-4 py-2 md:py-4 text-left" },
  { uniqid: "content_type", label: "Tipe", field: (row) => props.types.find((t) => t.value === row.content_type)?.label ?? row.content_type },
  { uniqid: "status", label: "Status", field: "status" },
  { uniqid: "publish_at", label: "Terbit", field: (row) => formatDateTime(row.publish_at) },
];
</script>
