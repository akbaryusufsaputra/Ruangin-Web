<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Master Wilayah"
    subtitle="Provinsi dan kab/kota (kode Kemendagri) untuk AHSP dan daftar harga per daerah"
    noun="Wilayah"
    permission="module.regions"
    :table-route="route('admin.regions.table')"
    :query="query"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[level]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua tingkat</option>
        <option v-for="l in levels" :key="l.value" :value="l.value">{{ l.label }}</option>
      </select>
      <select v-model="query['filters[is_active]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option value="1">Aktif</option>
        <option value="0">Nonaktif</option>
      </select>
    </template>
    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.name }}</p>
        <p class="text-xs text-ink-muted font-mono">{{ row.code }}</p>
      </div>
    </template>
    <template #cell.is_active="{ row }">
      <span class="badge" :class="row.is_active ? 'badge-state-on' : 'badge-state-off'">{{ row.is_active ? "Aktif" : "Nonaktif" }}</span>
    </template>
    <template #row-actions="{ row }">
      <button
        v-if="canEdit"
        type="button"
        class="btn-icon"
        :class="row.is_active ? 'text-danger' : 'text-accent'"
        :title="row.is_active ? 'Nonaktifkan wilayah' : 'Aktifkan wilayah'"
        :disabled="busy"
        @click.prevent="toggle(row)"
      >
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M18.36 6.64a9 9 0 1 1-12.73 0" />
          <line x1="12" y1="2" x2="12" y2="12" />
        </svg>
      </button>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { computed, reactive, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime, hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, levels: Array });

const index = ref(null);
const busy = ref(false);
const query = reactive({ "filters[level]": "", "filters[is_active]": "" });
const page = usePage();
const canEdit = computed(() => hasAccess("module.regions.edit", page.props.currentUser.role.permissions));

const columns = [
  { uniqid: "name", label: "Wilayah", field: "name" },
  { uniqid: "level", label: "Tingkat", field: (row) => props.levels.find((l) => l.value === row.level)?.label ?? row.level },
  { uniqid: "parent_code", label: "Induk", field: (row) => row.parent_code ?? "-" },
  { uniqid: "is_active", label: "Status", field: "is_active" },
  { uniqid: "updated_at", label: "Diperbarui", field: (row) => formatDateTime(row.updated_at) },
];

function toggle(row) {
  busy.value = true;
  router.post(route("admin.regions.toggle-active", { region: row.code }), {}, {
    preserveScroll: true,
    onSuccess: () => index.value.reload(),
    onFinish: () => (busy.value = false),
  });
}
</script>
