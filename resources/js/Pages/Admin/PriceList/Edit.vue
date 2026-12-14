<template>
  <Head :title="list.name" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">{{ published ? "Daftar Harga" : "Edit Draf Daftar Harga" }} · {{ list.name }}</h1>
          <p class="page-header__subtitle">
            {{ list.region_code }} {{ list.region?.name ?? "" }} · {{ list.year }}
            <span class="badge ml-1" :class="published ? 'badge-success' : 'badge-warning'">{{ published ? "Terbit" : "Draf" }}</span>
            <span class="badge ml-1" :class="list.is_active ? 'badge-state-on' : 'badge-state-off'">{{ list.is_active ? "Aktif" : "Nonaktif" }}</span>
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button v-if="canEdit" type="button" class="btn-secondary" :disabled="action.processing" @click.prevent="run('toggle-active')">
            {{ list.is_active ? "Nonaktifkan" : "Aktifkan" }}
          </button>
          <button v-if="canCreate" type="button" class="btn-secondary" :disabled="action.processing" @click.prevent="run('duplicate')">Buat versi baru</button>
          <button v-if="canPublish && !published" type="button" class="btn-primary" :disabled="action.processing" @click.prevent="showPublish = true">Terbitkan</button>
        </div>
      </header>
    </template>

    <div class="flex flex-col space-y-5">
      <div v-if="published" class="notice notice--neutral">
        <div class="notice__icon">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
          </svg>
        </div>
        <div class="notice__text">
          <p class="notice__title">Terbit {{ formatDateTime(list.published_at, true) }} dan terkunci</p>
          <p class="notice__body">Harga tidak bisa diubah lagi. Untuk revisi, pakai "Buat versi baru" (salinan draf), lalu nonaktifkan daftar lama setelah versi baru terbit.</p>
        </div>
      </div>

      <!-- Header -->
      <div class="admin-card overflow-hidden">
        <div class="border-b border-hairline px-6 py-4">
          <h2 class="text-lg font-semibold text-ink">Header</h2>
        </div>
        <div class="p-6">
          <form v-if="editable" class="flex flex-col space-y-4" @submit.prevent="saveHeader">
            <HeaderFields :form="header" :regions="regions" />
            <div class="flex justify-end">
              <button type="submit" class="btn-secondary" :disabled="header.processing">Simpan header</button>
            </div>
          </form>
          <dl v-else class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div v-for="f in summary" :key="f.label">
              <dt class="text-xs font-semibold uppercase tracking-wider text-ink-muted">{{ f.label }}</dt>
              <dd class="mt-1 wrap-break-word text-ink">{{ f.value ?? "—" }}</dd>
            </div>
          </dl>
        </div>
      </div>

      <!-- Entries -->
      <div class="admin-card overflow-hidden">
        <div class="border-b border-hairline px-6 py-4 flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-semibold text-ink">Harga <span class="text-sm font-normal text-ink-muted tnum">({{ list.entries.length }})</span></h2>
          <div class="flex flex-wrap items-center gap-2">
            <input v-model="search" type="search" class="admin-input w-56" placeholder="Cari price_key / nama" />
            <button v-if="editable" type="button" class="btn-secondary" @click.prevent="openEntry()">Tambah Harga</button>
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="admin-table w-full text-sm">
            <thead>
              <tr>
                <th class="text-left">price_key</th>
                <th class="text-left">Nama</th>
                <th>Satuan</th>
                <th class="text-right">Harga</th>
                <th v-if="editable">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!filteredEntries.length">
                <td :colspan="editable ? 5 : 4" class="text-center text-ink-muted py-6">
                  {{ list.entries.length ? "Tidak ada harga yang cocok." : "Belum ada harga. Tambah manual atau impor CSV." }}
                </td>
              </tr>
              <tr v-for="e in filteredEntries" :key="e.id">
                <td class="text-left font-mono text-xs">{{ e.price_key }}</td>
                <td class="text-left">{{ e.label }}</td>
                <td class="text-center">{{ e.unit }}</td>
                <td class="text-right tnum">Rp{{ formatMoney(e.price_idr) }}</td>
                <td v-if="editable">
                  <div class="flex flex-row justify-center gap-1">
                    <button type="button" class="btn-icon text-primary" title="Edit harga" @click.prevent="openEntry(e)">
                      <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                      </svg>
                    </button>
                    <button type="button" class="btn-icon btn-icon--danger text-danger" title="Hapus harga" :disabled="action.processing" @click.prevent="deleteEntry(e)">
                      <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="3 6 5 6 21 6" />
                        <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                        <path d="M10 11v6" />
                        <path d="M14 11v6" />
                        <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
                      </svg>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- CSV import -->
      <div v-if="editable" class="admin-card">
        <CsvImportPanel
          :preview-route="route('admin.price-lists.import.preview', { priceList: list.id })"
          :import-route="route('admin.price-lists.import', { priceList: list.id })"
          :columns="csvColumns"
          :example-rows="exampleRows"
          row-noun="harga"
          replace-label="Hapus harga lama yang tidak ada di CSV"
          hint="price_key mengikuti Master Pricebook aplikasi (mis. semen_pc_50kg) dan upah labor.* (mis. labor.tukang_batu). price_idr boleh 72000 atau 72.000."
          template-name="template_hspk.csv"
        >
          <template #preview="{ preview }">
            <div v-if="preview.entries.length" class="overflow-x-auto max-h-72 overflow-y-auto rounded-xl border border-hairline">
              <table class="admin-table w-full text-sm">
                <thead>
                  <tr>
                    <th class="text-left">price_key</th>
                    <th class="text-left">Nama</th>
                    <th>Satuan</th>
                    <th class="text-right">Harga</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="e in preview.entries" :key="e.price_key">
                    <td class="text-left font-mono text-xs">{{ e.price_key }}</td>
                    <td class="text-left">{{ e.label }}</td>
                    <td class="text-center">{{ e.unit }}</td>
                    <td class="text-right tnum">Rp{{ formatMoney(e.price_idr) }}</td>
                    <td class="text-center"><span class="badge" :class="e.exists ? 'badge-warning' : 'badge-success'">{{ e.exists ? "Ganti" : "Baru" }}</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </CsvImportPanel>
      </div>

      <div class="flex justify-end">
        <Link :href="route('admin.price-lists.index')" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors">Kembali</Link>
      </div>
    </div>

    <!-- Entry editor -->
    <DialogModal :show="showEntry" max-width="xl" persistent @close="showEntry = false">
      <form @submit.prevent="saveEntry">
        <div class="px-6 py-4 border-b border-hairline flex items-center justify-between">
          <h3 class="text-base font-semibold text-ink-strong">{{ editing ? `Edit Harga ${editing.price_key}` : "Tambah Harga" }}</h3>
          <button type="button" class="text-ink-faint hover:text-ink-muted" @click.prevent="showEntry = false">✕</button>
        </div>
        <div class="px-6 py-5 grid grid-cols-1 md:grid-cols-2 gap-4">
          <Field v-model="entryForm.price_key" name="price_key" label="price_key" placeholder="semen_pc_50kg" :form="entryForm" required />
          <Field v-model="entryForm.label" name="label" label="Nama" placeholder="Semen PC 50 kg" :form="entryForm" required />
          <Field v-model="entryForm.unit" name="unit" label="Satuan" placeholder="sak / OH / m3" :form="entryForm" required />
          <Field v-model="entryForm.price_idr" name="price_idr" label="Harga (Rp)" type="number" min="0" :form="entryForm" required />
        </div>
        <div class="px-6 py-4 border-t border-hairline flex justify-end gap-3">
          <button type="button" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors" :disabled="entryForm.processing" @click.prevent="showEntry = false">Batal</button>
          <button type="submit" class="btn-primary" :disabled="entryForm.processing">Simpan harga</button>
        </div>
      </form>
    </DialogModal>

    <!-- Publish -->
    <DialogModal :show="showPublish" @close="showPublish = false">
      <div class="flex flex-col space-y-4 p-10 items-center">
        <p class="text-center md:text-lg">Terbitkan {{ list.name }}?</p>
        <p class="text-center text-sm text-ink-muted">{{ list.entries.length }} harga akan tersedia di aplikasi untuk wilayah {{ list.region_code }}. Setelah terbit, harga terkunci.</p>
        <div class="flex flex-row justify-center space-x-4 pt-5">
          <button type="button" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors" :disabled="action.processing" @click.prevent="showPublish = false">Batal</button>
          <button type="button" class="btn-primary" :disabled="action.processing" @click.prevent="run('publish', () => (showPublish = false))">Terbitkan</button>
        </div>
      </div>
    </DialogModal>
  </admin-layout>
</template>

<script setup>
import { computed, ref } from "vue";
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";
import Field from "@/Components/Admin/Field.vue";
import CsvImportPanel from "@/Components/Admin/CsvImportPanel.vue";
import HeaderFields from "./HeaderFields.vue";
import { formatDateTime, formatMoney, hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, record: Object, csvColumns: Array, regions: Array });

const list = computed(() => props.record);
const published = computed(() => !!props.record.published_at);

const page = usePage();
const can = (a) => hasAccess(`module.price-lists.${a}`, page.props.currentUser.role.permissions);
const canEdit = computed(() => can("edit"));
const canCreate = computed(() => can("create"));
const canPublish = computed(() => can("publish"));
const editable = computed(() => canEdit.value && !published.value);

const summary = computed(() => [
  { label: "Nama", value: list.value.name },
  { label: "Wilayah", value: `${list.value.region_code} ${list.value.region?.name ?? ""}` },
  { label: "Tahun", value: list.value.year },
  { label: "Diperbarui", value: formatDateTime(list.value.updated_at, true) },
]);

const header = useForm({ name: props.record.name, region_code: props.record.region_code, year: props.record.year });
function saveHeader() {
  header.put(route("admin.price-lists.update", { priceList: props.record.id }), { preserveScroll: true });
}

const action = useForm({});
function run(name, after = null) {
  action.post(route(`admin.price-lists.${name}`, { priceList: props.record.id }), {
    preserveScroll: true,
    onFinish: () => after?.(),
  });
}

const search = ref("");
const filteredEntries = computed(() => {
  const q = search.value.trim().toLowerCase();
  if (!q) return list.value.entries;
  return list.value.entries.filter((e) => e.price_key.toLowerCase().includes(q) || e.label.toLowerCase().includes(q));
});

const showEntry = ref(false);
const editing = ref(null);
const entryForm = useForm({ price_key: "", label: "", unit: "", price_idr: null });

function openEntry(entry = null) {
  editing.value = entry;
  entryForm.clearErrors();
  entryForm.price_key = entry?.price_key ?? "";
  entryForm.label = entry?.label ?? "";
  entryForm.unit = entry?.unit ?? "";
  entryForm.price_idr = entry?.price_idr ?? null;
  showEntry.value = true;
}

function saveEntry() {
  const options = { preserveScroll: true, preserveState: true, onSuccess: () => (showEntry.value = false) };
  editing.value
    ? entryForm.put(route("admin.price-lists.entries.update", { priceList: props.record.id, entry: editing.value.id }), options)
    : entryForm.post(route("admin.price-lists.entries.store", { priceList: props.record.id }), options);
}

function deleteEntry(entry) {
  if (!window.confirm(`Hapus harga ${entry.price_key} dari draf ini?`)) return;
  action.delete(route("admin.price-lists.entries.destroy", { priceList: props.record.id, entry: entry.id }), { preserveScroll: true });
}

const exampleRows = [
  ["semen_pc_50kg", "Semen PC 50 kg", "sak", "72000"],
  ["labor.tukang_batu", "Tukang batu", "OH", "150000"],
];
</script>
