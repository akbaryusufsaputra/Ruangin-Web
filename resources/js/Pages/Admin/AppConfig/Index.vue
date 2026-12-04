<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="App Config & Versioning"
    subtitle="Parameter remote aplikasi, versi minimum, dan rollback"
    noun="Config"
    permission="module.app-configs"
    :table-route="route('admin.app-configs.table')"
    :create-route="route('admin.app-configs.create')"
    :edit-route="(row) => route('admin.app-configs.edit', { appConfig: row.id })"
    :destroy-route="(row) => route('admin.app-configs.destroy', { appConfig: row.id })"
    :columns="columns"
  >
    <template #cell.config_key="{ row }">
      <div class="text-left">
        <p class="font-mono text-sm font-semibold text-ink-strong">{{ row.config_key }}</p>
        <p class="text-xs text-ink-muted">{{ row.description }}</p>
      </div>
    </template>
    <template #cell.current_value="{ value }">
      <span class="font-mono text-xs break-all">{{ value }}</span>
    </template>
    <template #cell.current_version="{ value }">
      <span class="badge badge-indigo">v{{ value }}</span>
    </template>
    <template #cell.is_public="{ value }">
      <span class="badge" :class="value ? 'badge-state-on' : 'badge-state-off'">{{ value ? "Publik" : "Internal" }}</span>
    </template>

    <template #row-actions="{ row }">
      <template v-if="can('module.app-configs.publish')">
        <button type="button" class="btn-icon text-primary" title="Publish Versi Baru" @click="openPublish(row)">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5" /><path d="M5 12l7-7 7 7" /></svg>
        </button>
        <button v-if="row.versions.length > 1" type="button" class="btn-icon text-warn" title="Rollback" @click="openRollback(row)">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14L4 9l5-5" /><path d="M4 9h11a5 5 0 0 1 0 10h-1" /></svg>
        </button>
      </template>
    </template>

    <DialogModal :show="publish.show" max-width="2xl" @close="publish.show = false">
      <form class="p-8 space-y-5" @submit.prevent="submitPublish">
        <div>
          <h3 class="font-nav text-lg font-semibold text-ink-strong">Publish Versi Baru — {{ publish.row?.config_key }}</h3>
          <p class="text-sm text-ink-muted">Saat ini v{{ publish.row?.current_version }}. Nilai baru langsung aktif di API mobile.</p>
        </div>
        <Field v-model="publishForm.value" name="value" label="Nilai Baru" type="textarea" :rows="3" :form="publishForm" required />
        <Field v-model="publishForm.change_note" name="change_note" label="Catatan Perubahan" :form="publishForm" />
        <div class="flex justify-end gap-3">
          <button type="button" class="btn-secondary" @click="publish.show = false">Batal</button>
          <button type="submit" class="btn-primary" :disabled="publishForm.processing">Publish</button>
        </div>
      </form>
    </DialogModal>

    <DialogModal :show="rollback.show" max-width="2xl" @close="rollback.show = false">
      <form class="p-8 space-y-5" @submit.prevent="submitRollback">
        <div>
          <h3 class="font-nav text-lg font-semibold text-ink-strong">Rollback — {{ rollback.row?.config_key }}</h3>
          <p class="text-sm text-ink-muted">Nilai versi yang dipilih dipublikasikan ulang sebagai versi baru.</p>
        </div>
        <Field v-model="rollback.versionId" name="version_id" label="Pilih Versi Sebelumnya" type="select" :options="olderVersions" required />
        <div class="flex justify-end gap-3">
          <button type="button" class="btn-secondary" @click="rollback.show = false">Batal</button>
          <button type="submit" class="btn-primary" :disabled="!rollback.versionId || rollbackForm.processing">Rollback</button>
        </div>
      </form>
    </DialogModal>
  </ResourceIndex>
</template>

<script setup>
import { computed, reactive, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";
import Field from "@/Components/Admin/Field.vue";
import { formatDateTime, hasAccess } from "@/mixins";

defineProps({ breadcrumbs: Array, types: Array });

const page = usePage();
const can = (p) => hasAccess(p, page.props.currentUser.role.permissions);
const index = ref(null);

const columns = [
  { uniqid: "config_key", label: "Key", field: "config_key" },
  { uniqid: "current_value", label: "Nilai Aktif", field: "current_value" },
  { uniqid: "current_version", label: "Versi", field: "current_version" },
  { uniqid: "data_type", label: "Tipe", field: "data_type" },
  { uniqid: "is_public", label: "API Publik", field: "is_public" },
  { uniqid: "updated_at", label: "Diperbarui", field: (row) => formatDateTime(row.updated_at) },
];

const done = (state) => ({
  preserveScroll: true,
  onSuccess: () => {
    state.show = false;
    index.value.reload();
  },
});

const publish = reactive({ show: false, row: null });
const publishForm = useForm({ value: "", change_note: "" });
function openPublish(row) {
  publishForm.reset();
  publishForm.clearErrors();
  publishForm.value = row.current_value ?? "";
  publish.row = row;
  publish.show = true;
}
function submitPublish() {
  publishForm.post(route("admin.app-configs.publish", { appConfig: publish.row.id }), done(publish));
}

const rollback = reactive({ show: false, row: null, versionId: null });
const rollbackForm = useForm({});
const olderVersions = computed(() =>
  (rollback.row?.versions ?? [])
    .filter((v) => v.version < rollback.row.current_version)
    .map((v) => ({ value: v.id, label: `v${v.version} — ${v.value}${v.change_note ? ` (${v.change_note})` : ""}` })),
);
function openRollback(row) {
  rollback.row = row;
  rollback.versionId = null;
  rollback.show = true;
}
function submitRollback() {
  rollbackForm.post(route("admin.app-configs.rollback", { appConfig: rollback.row.id, version: rollback.versionId }), done(rollback));
}
</script>
