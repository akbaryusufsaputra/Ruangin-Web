<template>
  <Head :title="`${lib.code} v${lib.version}`" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">{{ published ? "Pustaka AHSP" : "Edit Draf Pustaka AHSP" }} · {{ lib.code }} v{{ lib.version }}</h1>
          <p class="page-header__subtitle">
            {{ lib.name }} · {{ lib.region_code ?? "Nasional" }} · {{ lib.year }}
            <span class="badge ml-1" :class="published ? 'badge-success' : 'badge-warning'">{{ published ? "Terbit" : "Draf" }}</span>
            <span class="badge ml-1" :class="lib.is_active ? 'badge-state-on' : 'badge-state-off'">{{ lib.is_active ? "Aktif" : "Nonaktif" }}</span>
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button v-if="canEdit" type="button" class="btn-secondary" :disabled="action.processing" @click.prevent="run('toggle-active')">
            {{ lib.is_active ? "Nonaktifkan" : "Aktifkan" }}
          </button>
          <button v-if="canCreate && published" type="button" class="btn-secondary" :disabled="action.processing" @click.prevent="run('new-version')">Buat versi baru</button>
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
          <p class="notice__title">Terbit {{ formatDateTime(lib.published_at, true) }} dan terkunci</p>
          <p class="notice__body">Item dan komponen tidak bisa diubah supaya proyek yang sudah memakai versi ini tetap konsisten. Untuk revisi, pakai "Buat versi baru".</p>
        </div>
      </div>

      <!-- Header -->
      <div class="admin-card overflow-hidden">
        <div class="border-b border-hairline px-6 py-4 flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-semibold text-ink">Header</h2>
          <div v-if="versions.length > 1" class="flex flex-wrap items-center gap-1 text-sm">
            <span class="text-ink-muted mr-1">Versi:</span>
            <Link
              v-for="v in versions"
              :key="v.id"
              :href="route('admin.ahsp.edit', { ahspLibrary: v.id })"
              :class="v.id === lib.id ? 'btn-primary btn-pill' : 'btn-secondary btn-pill'"
            >
              v{{ v.version }}<span class="ml-1.5 opacity-75">{{ v.published_at ? "terbit" : "draf" }}</span>
            </Link>
          </div>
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
              <dd class="mt-1 wrap-break-word text-ink" :class="{ tnum: f.num }">{{ f.value ?? "—" }}</dd>
            </div>
          </dl>
        </div>
      </div>

      <!-- Items -->
      <div class="admin-card overflow-hidden">
        <div class="border-b border-hairline px-6 py-4 flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-semibold text-ink">Item AHSP <span class="text-sm font-normal text-ink-muted tnum">({{ lib.items.length }})</span></h2>
          <div class="flex flex-wrap items-center gap-2">
            <input v-model="search" type="search" class="admin-input w-56" placeholder="Cari kode / uraian / work key" />
            <button v-if="editable" type="button" class="btn-secondary" @click.prevent="openItem()">Tambah Item</button>
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="admin-table w-full text-sm">
            <thead>
              <tr>
                <th class="w-8"></th>
                <th class="text-left">Kode</th>
                <th class="text-left">Uraian</th>
                <th>Satuan</th>
                <th class="text-left">Work key</th>
                <th>Komponen</th>
                <th>Overhead</th>
                <th v-if="editable">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!filteredItems.length">
                <td :colspan="editable ? 8 : 7" class="text-center text-ink-muted py-6">
                  {{ lib.items.length ? "Tidak ada item yang cocok." : "Belum ada item. Tambah manual atau impor CSV." }}
                </td>
              </tr>
              <template v-for="item in filteredItems" :key="item.id">
                <tr>
                  <td class="text-center">
                    <button type="button" class="btn-icon" :title="expanded[item.id] ? 'Tutup komponen' : 'Lihat komponen'" @click.prevent="expanded[item.id] = !expanded[item.id]">
                      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" :class="expanded[item.id] ? 'rotate-90' : ''" class="transition-transform">
                        <polyline points="9 18 15 12 9 6" />
                      </svg>
                    </button>
                  </td>
                  <td class="text-left font-mono text-xs whitespace-nowrap">{{ item.code }}</td>
                  <td class="text-left">{{ item.name }}</td>
                  <td class="text-center">{{ item.unit }}</td>
                  <td class="text-left">
                    <div class="flex flex-wrap gap-1">
                      <span v-for="k in item.work_keys" :key="k" class="badge badge-indigo font-mono" :title="workKeyLabel(k)">{{ k }}</span>
                      <span v-if="!item.work_keys.length" class="text-ink-faint text-xs">tidak dipetakan</span>
                    </div>
                  </td>
                  <td class="text-center tnum">{{ item.components.length }}</td>
                  <td class="text-center tnum">{{ item.overhead_pct ?? `${lib.overhead_pct} (pustaka)` }}</td>
                  <td v-if="editable">
                    <div class="flex flex-row justify-center gap-1">
                      <button type="button" class="btn-icon text-primary" title="Edit item" @click.prevent="openItem(item)">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                          <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                          <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                        </svg>
                      </button>
                      <button type="button" class="btn-icon btn-icon--danger text-danger" title="Hapus item" @click.prevent="toDelete = item">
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
                <tr v-if="expanded[item.id]">
                  <td></td>
                  <td :colspan="editable ? 7 : 6" class="bg-canvas">
                    <table class="w-full text-xs">
                      <thead>
                        <tr class="text-ink-muted">
                          <th class="text-left py-1">Jenis</th>
                          <th class="text-left">Komponen</th>
                          <th>Satuan</th>
                          <th class="text-right">Koefisien</th>
                          <th class="text-left pl-4">price_key</th>
                          <th class="text-right">Faktor harga</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="c in item.components" :key="c.id">
                          <td class="py-1">{{ kindLabel(c.kind) }}</td>
                          <td>{{ c.name }}</td>
                          <td class="text-center">{{ c.unit }}</td>
                          <td class="text-right tnum">{{ c.coefficient }}</td>
                          <td class="pl-4 font-mono">{{ c.price_key }}</td>
                          <td class="text-right tnum">{{ c.price_factor }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- CSV import -->
      <div v-if="editable" class="admin-card">
        <CsvImportPanel
          :preview-route="route('admin.ahsp.import.preview', { ahspLibrary: lib.id })"
          :import-route="route('admin.ahsp.import', { ahspLibrary: lib.id })"
          :columns="csvColumns"
          :example-rows="exampleRows"
          row-noun="komponen (kolom item diulang atau dikosongkan untuk melanjutkan item di atasnya)"
          replace-label="Hapus item lama yang tidak ada di CSV"
          hint="jenis: material/bahan, labor/upah, equipment/alat. work_keys dipisah |. Item dengan kode yang sama diganti komponennya."
          template-name="template_ahsp.csv"
        >
          <template #preview="{ preview }">
            <div v-if="preview.items.length" class="overflow-x-auto max-h-72 overflow-y-auto rounded-xl border border-hairline">
              <table class="admin-table w-full text-sm">
                <thead>
                  <tr>
                    <th class="text-left">Kode</th>
                    <th class="text-left">Uraian</th>
                    <th>Satuan</th>
                    <th class="text-left">Work key</th>
                    <th>Komponen</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="i in preview.items" :key="i.code">
                    <td class="text-left font-mono text-xs">{{ i.code }}</td>
                    <td class="text-left">{{ i.name }}</td>
                    <td class="text-center">{{ i.unit }}</td>
                    <td class="text-left font-mono text-xs">{{ i.work_keys.join(", ") || "-" }}</td>
                    <td class="text-center tnum">{{ i.components }}</td>
                    <td class="text-center"><span class="badge" :class="i.exists ? 'badge-warning' : 'badge-success'">{{ i.exists ? "Ganti" : "Baru" }}</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </CsvImportPanel>
      </div>

      <div class="flex justify-end">
        <Link :href="route('admin.ahsp.index')" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors">Kembali</Link>
      </div>
    </div>

    <!-- Item editor -->
    <DialogModal :show="showItem" max-width="4xl" persistent @close="showItem = false">
      <form @submit.prevent="saveItem">
        <div class="px-6 py-4 border-b border-hairline flex items-center justify-between">
          <h3 class="text-base font-semibold text-ink-strong">{{ editing ? `Edit Item ${editing.code}` : "Tambah Item" }}</h3>
          <button type="button" class="text-ink-faint hover:text-ink-muted" @click.prevent="showItem = false">✕</button>
        </div>
        <div class="px-6 py-5 space-y-5 max-h-[70vh] overflow-y-auto">
          <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <Field v-model="itemForm.code" name="code" label="Kode" placeholder="A.4.4.1.10" :form="itemForm" required />
            <Field v-model="itemForm.unit" name="unit" label="Satuan" placeholder="m2" :form="itemForm" required />
            <Field v-model="itemForm.overhead_pct" name="overhead_pct" label="Overhead (%)" type="number" min="0" step="0.01" hint="Kosong = ikut pustaka" :form="itemForm" />
            <div class="hidden md:block"></div>
            <Field v-model="itemForm.name" name="name" label="Uraian" type="textarea" :rows="2" :form="itemForm" required class="md:col-span-4" />
          </div>

          <div>
            <p class="font-medium text-ink mb-2">Work key <span class="text-sm font-normal text-ink-muted">(volume dari denah yang memakai item ini)</span></p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-x-4 gap-y-3 rounded-xl border border-hairline p-4">
              <div v-for="group in workKeyGroups" :key="group.name">
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-muted mb-1">{{ group.name }}</p>
                <label v-for="k in group.keys" :key="k.value" class="flex items-start gap-2 text-sm py-0.5" :title="k.label">
                  <input v-model="itemForm.work_keys" type="checkbox" :value="k.value" class="mt-0.5 rounded border-hairline text-primary" :disabled="itemForm.processing" />
                  <span class="min-w-0"><span class="font-mono text-xs">{{ k.value }}</span> <span class="text-ink-muted">({{ k.unit }})</span></span>
                </label>
              </div>
            </div>
            <span v-if="itemForm.errors.work_keys" class="text-red-500 text-sm">{{ itemForm.errors.work_keys }}</span>
          </div>

          <div>
            <div class="flex items-center justify-between mb-2">
              <p class="font-medium text-ink">Komponen <span class="text-red-400">*</span></p>
              <button type="button" class="btn-secondary" :disabled="itemForm.processing" @click.prevent="addComponent">Tambah komponen</button>
            </div>
            <div class="overflow-x-auto rounded-xl border border-hairline">
              <table class="w-full text-sm">
                <thead class="bg-canvas text-ink-muted">
                  <tr>
                    <th class="p-2 text-left">Jenis</th>
                    <th class="p-2 text-left">Nama</th>
                    <th class="p-2 text-left">Satuan</th>
                    <th class="p-2 text-left">Koefisien</th>
                    <th class="p-2 text-left">price_key</th>
                    <th class="p-2 text-left">Faktor</th>
                    <th class="p-2"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!itemForm.components.length">
                    <td colspan="7" class="p-3 text-center text-ink-muted">Belum ada komponen.</td>
                  </tr>
                  <tr v-for="(c, i) in itemForm.components" :key="i" class="border-t border-hairline align-top">
                    <td class="p-1.5">
                      <select v-model="c.kind" class="admin-input w-32" :class="{ 'border-danger': err(i, 'kind') }" :disabled="itemForm.processing">
                        <option v-for="k in kinds" :key="k.value" :value="k.value">{{ k.label }}</option>
                      </select>
                    </td>
                    <td class="p-1.5"><input v-model="c.name" class="admin-input min-w-40" :class="{ 'border-danger': err(i, 'name') }" :disabled="itemForm.processing" placeholder="Bata merah" /></td>
                    <td class="p-1.5"><input v-model="c.unit" class="admin-input w-20" :class="{ 'border-danger': err(i, 'unit') }" :disabled="itemForm.processing" placeholder="buah" /></td>
                    <td class="p-1.5"><input v-model.number="c.coefficient" type="number" step="any" min="0" class="admin-input w-28" :class="{ 'border-danger': err(i, 'coefficient') }" :disabled="itemForm.processing" /></td>
                    <td class="p-1.5"><input v-model="c.price_key" class="admin-input w-48 font-mono text-xs" :class="{ 'border-danger': err(i, 'price_key') }" :disabled="itemForm.processing" placeholder="bata_merah" /></td>
                    <td class="p-1.5"><input v-model.number="c.price_factor" type="number" step="any" min="0" class="admin-input w-24" :class="{ 'border-danger': err(i, 'price_factor') }" :disabled="itemForm.processing" /></td>
                    <td class="p-1.5 text-center">
                      <button type="button" class="btn-icon btn-icon--danger text-danger" title="Hapus komponen" :disabled="itemForm.processing" @click.prevent="itemForm.components.splice(i, 1)">✕</button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p class="text-xs italic text-ink-faint mt-1">Harga komponen = harga(price_key) × faktor. Contoh semen 1 kg dari semen_pc_50kg: faktor 0,02. Upah memakai labor.pekerja, labor.tukang_batu, dst.</p>
            <ul v-if="componentErrors.length" class="mt-2 text-red-500 text-sm list-disc pl-5">
              <li v-for="(e, i) in componentErrors" :key="i">{{ e }}</li>
            </ul>
          </div>
        </div>
        <div class="px-6 py-4 border-t border-hairline flex justify-end gap-3">
          <button type="button" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors" :disabled="itemForm.processing" @click.prevent="showItem = false">Batal</button>
          <button type="submit" class="btn-primary" :disabled="itemForm.processing">Simpan item</button>
        </div>
      </form>
    </DialogModal>

    <!-- Delete item -->
    <DialogModal :show="!!toDelete" @close="toDelete = null">
      <div class="flex flex-col space-y-4 p-10 items-center">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" class="w-20 h-20 fill-current text-yellow-500">
          <path d="M70.335 30.683c-1.569-2.719-3.878-4.278-6.337-4.278s-4.764 1.556-6.333 4.274l-34.6 59.94c-1.569 2.719-1.765 5.5-.536 7.628s3.734 3.348 6.871 3.348h69.2c3.138 0 5.643-1.22 6.871-3.348s1.035-4.907-.534-7.624zm31.484 65.452c-.456.785-1.627 1.237-3.216 1.237H29.4c-1.589 0-2.76-.452-3.214-1.237s-.26-2.029.536-3.406l34.6-59.94c.794-1.375 1.769-2.163 2.676-2.163s1.886.79 2.68 2.167l34.6 59.939c.798 1.377.994 2.616.541 3.403z" />
          <path d="M64 78.144a2.11 2.11 0 0 0 2.111-2.111V48.24a2.111 2.111 0 0 0-4.222 0v27.793A2.11 2.11 0 0 0 64 78.144z" />
          <circle cx="64" cy="86.506" r="3.734" />
        </svg>
        <p class="text-center md:text-lg">Hapus item {{ toDelete?.code }} beserta komponennya dari draf ini?</p>
        <div class="flex flex-row justify-center space-x-4 pt-5">
          <button type="button" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors" :disabled="action.processing" @click.prevent="toDelete = null">Batal</button>
          <button type="button" class="btn-danger" :disabled="action.processing" @click.prevent="deleteItem">Hapus</button>
        </div>
      </div>
    </DialogModal>

    <!-- Publish -->
    <DialogModal :show="showPublish" @close="showPublish = false">
      <div class="flex flex-col space-y-4 p-10 items-center">
        <p class="text-center md:text-lg">Terbitkan {{ lib.code }} v{{ lib.version }}?</p>
        <p class="text-center text-sm text-ink-muted">
          {{ lib.items.length }} item akan tersedia di aplikasi. Setelah terbit, item dan komponen terkunci; revisi lewat "Buat versi baru".
        </p>
        <div class="flex flex-row justify-center space-x-4 pt-5">
          <button type="button" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline transition-colors" :disabled="action.processing" @click.prevent="showPublish = false">Batal</button>
          <button type="button" class="btn-primary" :disabled="action.processing" @click.prevent="run('publish', () => (showPublish = false))">Terbitkan</button>
        </div>
      </div>
    </DialogModal>
  </admin-layout>
</template>

<script setup>
import { computed, reactive, ref } from "vue";
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";
import Field from "@/Components/Admin/Field.vue";
import CsvImportPanel from "@/Components/Admin/CsvImportPanel.vue";
import HeaderFields from "./HeaderFields.vue";
import { formatDateTime, hasAccess } from "@/mixins";

const props = defineProps({
  breadcrumbs: Array,
  record: Object,
  versions: Array,
  csvColumns: Array,
  regions: Array,
  workKeys: Array,
  kinds: Array,
});

const lib = computed(() => props.record);
const published = computed(() => !!props.record.published_at);

const page = usePage();
const can = (a) => hasAccess(`module.ahsp.${a}`, page.props.currentUser.role.permissions);
const canEdit = computed(() => can("edit"));
const canCreate = computed(() => can("create"));
const canPublish = computed(() => can("publish"));
const editable = computed(() => canEdit.value && !published.value);

const summary = computed(() => [
  { label: "Kode", value: lib.value.code },
  { label: "Versi", value: lib.value.version, num: true },
  { label: "Wilayah", value: lib.value.region_code ?? "Nasional" },
  { label: "Tahun", value: lib.value.year, num: true },
  { label: "Overhead & Keuntungan", value: `${lib.value.overhead_pct}%`, num: true },
  { label: "Diperbarui", value: formatDateTime(lib.value.updated_at, true) },
]);

// ---- Header ----
const header = useForm({
  code: props.record.code,
  name: props.record.name,
  region_code: props.record.region_code ?? "",
  year: props.record.year,
  overhead_pct: props.record.overhead_pct,
});
function saveHeader() {
  header.put(route("admin.ahsp.update", { ahspLibrary: props.record.id }), { preserveScroll: true });
}

// ---- Lifecycle actions ----
const action = useForm({});
function run(name, after = null) {
  action.post(route(`admin.ahsp.${name}`, { ahspLibrary: props.record.id }), {
    preserveScroll: true,
    onFinish: () => after?.(),
  });
}

// ---- Items ----
const search = ref("");
const expanded = reactive({});
const filteredItems = computed(() => {
  const q = search.value.trim().toLowerCase();
  if (!q) return lib.value.items;
  return lib.value.items.filter((i) => [i.code, i.name, ...i.work_keys].some((v) => String(v).toLowerCase().includes(q)));
});

const kindLabel = (v) => props.kinds.find((k) => k.value === v)?.label ?? v;
const workKeyLabel = (v) => props.workKeys.find((k) => k.value === v)?.label ?? v;
const groupNames = { wall: "Dinding", paint: "Cat", tile: "Keramik & Granit", ceiling: "Plafon", roof: "Atap", concrete: "Beton" };
const workKeyGroups = computed(() => {
  const groups = {};
  for (const k of props.workKeys) {
    const g = k.value.split(".")[0];
    (groups[g] ??= { name: groupNames[g] ?? g, keys: [] }).keys.push(k);
  }
  return Object.values(groups);
});

const showItem = ref(false);
const editing = ref(null);
const itemForm = useForm({ code: "", name: "", unit: "m2", work_keys: [], overhead_pct: null, components: [] });

const blankComponent = () => ({ kind: "material", name: "", unit: "", coefficient: null, price_key: "", price_factor: 1 });

function openItem(item = null) {
  editing.value = item;
  itemForm.clearErrors();
  itemForm.code = item?.code ?? "";
  itemForm.name = item?.name ?? "";
  itemForm.unit = item?.unit ?? "m2";
  itemForm.work_keys = [...(item?.work_keys ?? [])];
  itemForm.overhead_pct = item?.overhead_pct ?? null;
  itemForm.components = item
    ? item.components.map((c) => ({ kind: c.kind, name: c.name, unit: c.unit, coefficient: c.coefficient, price_key: c.price_key, price_factor: c.price_factor }))
    : [blankComponent()];
  showItem.value = true;
}

function addComponent() {
  itemForm.components.push(blankComponent());
}

const err = (i, field) => itemForm.errors[`components.${i}.${field}`];
const componentErrors = computed(() =>
  Object.entries(itemForm.errors)
    .filter(([k]) => k.startsWith("components"))
    .map(([k, v]) => {
      const m = k.match(/^components\.(\d+)\./);
      return m ? `Baris ${Number(m[1]) + 1}: ${v}` : v;
    }),
);

function saveItem() {
  const options = { preserveScroll: true, preserveState: true, onSuccess: () => (showItem.value = false) };
  editing.value
    ? itemForm.put(route("admin.ahsp.items.update", { ahspLibrary: props.record.id, item: editing.value.id }), options)
    : itemForm.post(route("admin.ahsp.items.store", { ahspLibrary: props.record.id }), options);
}

const toDelete = ref(null);
function deleteItem() {
  action.delete(route("admin.ahsp.items.destroy", { ahspLibrary: props.record.id, item: toDelete.value.id }), {
    preserveScroll: true,
    onFinish: () => (toDelete.value = null),
  });
}

const exampleRows = [
  ["A.4.4.1.10", "Pemasangan 1 m2 dinding bata merah 1/2 bata 1SP:4PP", "m2", "wall.red_brick", "material", "Bata merah", "buah", "70", "bata_merah", "1"],
  ["A.4.4.1.10", "", "", "", "material", "Semen portland", "kg", "11.5", "semen_pc_50kg", "0.02"],
  ["A.4.4.1.10", "", "", "", "labor", "Pekerja", "OH", "0.3", "labor.pekerja", "1"],
];
</script>
