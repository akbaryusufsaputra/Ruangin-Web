<!--
  The med-expo Index archetype (ADMIN_DESIGN.md §5) as one component: page header,
  Datatables with the same classes/icons, permission-gated Add / Edit / Delete,
  and the delete confirmation modal. Each module page only passes its columns.

  Cell overrides: <template #cell.<uniqid>="{ row, value }"> renders in both the
  desktop table and the mobile card. Extra row buttons: #row-actions="{ row }".
-->
<template>
  <Head :title="title" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">{{ title }}</h1>
          <p v-if="subtitle" class="page-header__subtitle">{{ subtitle }}</p>
        </div>
        <div class="flex items-center gap-2">
          <slot name="header-actions" />
        </div>
      </header>
    </template>

    <slot name="before-table" />

    <datatables
      ref="datatables"
      class="admin-card overflow-hidden p-5"
      :route-uri="tableRoute"
      :query="query"
      v-model:columns="allColumns"
      table-class="w-full table-auto border-collapse"
      thead-class="bg-canvas text-ink-muted border-b border-hairline"
      search-class="border border-hairline bg-white text-ink placeholder-ink-faint rounded-xl px-4 py-2.5 pl-9 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-shadow"
      hover-class="group-hover:bg-canvas transition-colors"
      disable-rows-per-page
      reload-button-class="btn-secondary p-2.5"
      :search-label="`Cari ${noun}`"
    >
      <template #label.no-record>
        <div class="py-2">Belum ada data.</div>
      </template>
      <template #label.no-result>
        <div class="py-2">Tidak ada data yang cocok dengan pencarian.</div>
      </template>
      <template #icon.search>
        <svg class="w-4 h-4 absolute left-2.5 top-3.5 pointer-events-none text-ink-muted" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </template>
      <template #label.reload-button>
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="w-4 h-4 stroke-current" viewBox="0 0 16 16">
          <path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41zm-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9z" />
          <path fill-rule="evenodd" d="M8 3c-1.552 0-2.94.707-3.857 1.818a.5.5 0 1 1-.771-.636A6.002 6.002 0 0 1 13.917 7H12.9A5.002 5.002 0 0 0 8 3zM3.1 9a5.002 5.002 0 0 0 8.757 2.182.5.5 0 1 1 .771.636A6.002 6.002 0 0 1 2.083 9H3.1z" />
        </svg>
      </template>
      <template #before.search>
        <slot name="filters" />
      </template>
      <template #after.reload-button>
        <slot name="toolbar" />
        <Link v-if="createRoute && can('create')" :href="createRoute" class="btn-primary">
          <div class="flex content-center items-center">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="w-4 h-4 md:w-3 md:h-3 stroke-current" viewBox="0 0 16 16">
              <path d="M8 0a1 1 0 0 1 1 1v6h6a1 1 0 1 1 0 2H9v6a1 1 0 1 1-2 0V9H1a1 1 0 0 1 0-2h6V1a1 1 0 0 1 1-1z" />
            </svg>
            <span class="hidden md:inline-flex ml-2">Tambah {{ noun }}</span>
          </div>
        </Link>
      </template>

      <template v-for="col in columns" :key="'t-' + col.uniqid" #[`table.cell.content.${col.uniqid}`]="{ row, value }">
        <slot :name="`cell.${col.uniqid}`" :row="row" :value="value">{{ value }}</slot>
      </template>
      <template v-for="col in columns" :key="'g-' + col.uniqid" #[`grid.content.body.${col.uniqid}`]="{ row, value }">
        <slot :name="`cell.${col.uniqid}`" :row="row" :value="value">{{ value }}</slot>
      </template>

      <template v-for="area in ['table.cell.content.action', 'grid.content.body.action']" :key="area" #[area]="{ row }">
        <div class="flex flex-row justify-center gap-1">
          <slot name="row-actions" :row="row" />
          <Link v-if="editRoute && can('edit') && rowEditable(row)" :href="editRoute(row)" :title="`Edit ${noun}`" class="btn-icon text-primary">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
              <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
            </svg>
          </Link>
          <button v-if="destroyRoute && can('delete') && rowDeletable(row)" type="button" class="btn-icon btn-icon--danger text-danger" :title="`Hapus ${noun}`" @click.prevent="confirmDeleteRow(row)">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-red-500">
              <polyline points="3 6 5 6 21 6" />
              <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
              <path d="M10 11v6" />
              <path d="M14 11v6" />
              <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
            </svg>
          </button>
        </div>
      </template>
    </datatables>

    <slot />

    <DialogModal :show="showModal" @close="showModal = false">
      <div class="flex flex-col space-y-4 p-10 items-center">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" class="w-20 h-20 fill-current text-yellow-500">
          <path d="M70.335 30.683c-1.569-2.719-3.878-4.278-6.337-4.278s-4.764 1.556-6.333 4.274l-34.6 59.94c-1.569 2.719-1.765 5.5-.536 7.628s3.734 3.348 6.871 3.348h69.2c3.138 0 5.643-1.22 6.871-3.348s1.035-4.907-.534-7.624zm31.484 65.452c-.456.785-1.627 1.237-3.216 1.237H29.4c-1.589 0-2.76-.452-3.214-1.237s-.26-2.029.536-3.406l34.6-59.94c.794-1.375 1.769-2.163 2.676-2.163s1.886.79 2.68 2.167l34.6 59.939c.798 1.377.994 2.616.541 3.403z" />
          <path d="M64 78.144a2.11 2.11 0 0 0 2.111-2.111V48.24a2.111 2.111 0 0 0-4.222 0v27.793A2.11 2.11 0 0 0 64 78.144z" />
          <circle cx="64" cy="86.506" r="3.734" />
        </svg>
        <p class="text-center md:text-lg">
          Yakin ingin menghapus {{ noun }} ini? Data yang dihapus tidak dapat dikembalikan.
        </p>
        <div class="w-full pt-5">
          <div class="flex flex-row justify-center space-x-4">
            <button type="button" class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 transition-colors" :disabled="form.processing" @click.prevent="showModal = false">
              Batal
            </button>
            <button type="button" class="btn-danger" :disabled="form.processing" @click.prevent="deleteRow()">Hapus</button>
          </div>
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
import Datatables from "@/Components/Datatable/Datatables.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";
import { hasAccess } from "@/mixins";

const props = defineProps({
  breadcrumbs: { type: Array, default: () => [] },
  title: { type: String, required: true },
  subtitle: String,
  /* Singular name used in buttons and the delete prompt. */
  noun: { type: String, required: true },
  /* e.g. "module.packages" — checked as .create / .edit / .delete */
  permission: { type: String, required: true },
  tableRoute: { type: String, required: true },
  query: { type: Object, default: () => ({}) },
  createRoute: String,
  editRoute: Function,
  destroyRoute: Function,
  rowEditable: { type: Function, default: () => true },
  rowDeletable: { type: Function, default: () => true },
  columns: { type: Array, required: true },
  hideActions: Boolean,
});

const page = usePage();
const can = (action) => hasAccess(`${props.permission}.${action}`, page.props.currentUser.role.permissions);

const cell = (col) => ({
  sortable: false,
  align: "center",
  classes: "px-4 py-2 md:py-4 text-left md:text-center",
  headerClass: "text-center p-4",
  ...col,
});

const allColumns = ref([
  cell({ uniqid: "rowIndex", label: "#", field: "rowIndex", classes: "px-4 py-2 md:py-4 text-center md:text-center" }),
  ...props.columns.map(cell),
  ...(props.hideActions ? [] : [cell({ uniqid: "action", label: "Aksi", field: "id", classes: "px-4 py-2 md:py-4 text-center" })]),
]);

const datatables = ref(null);
const form = useForm({});
const showModal = ref(false);
const target = ref(null);

function confirmDeleteRow(row) {
  target.value = row;
  showModal.value = true;
}

function deleteRow() {
  form.delete(props.destroyRoute(target.value), {
    preserveScroll: true,
    onSuccess: () => {
      showModal.value = false;
      reload();
    },
  });
}

/* Rebuilds the URI first so a changed `query` (filters) is sent. */
function reload(firstPage = false) {
  const table = datatables.value;
  if (!table) return;
  if (firstPage) table.page = 1;
  table.uri = table.getCompleteUri(props.tableRoute);
  table.getData();
}

defineExpose({ reload });
</script>
