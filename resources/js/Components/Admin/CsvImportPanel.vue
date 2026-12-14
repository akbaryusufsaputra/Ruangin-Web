<!--
  CSV import into a draft (AHSP library or price list). Picking a file asks the server
  for a preview (nothing is written) and lists every bad row with its line number; the
  import button only unlocks when the file is clean. Valid rows render in #preview.
-->
<template>
  <section class="rounded-xl border border-hairline p-5 flex flex-col space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0">
        <h3 class="font-nav font-semibold text-ink">Impor CSV</h3>
        <p class="text-sm text-ink-muted">
          Satu baris per {{ rowNoun }}. Kolom: <span class="font-mono text-xs">{{ columns.join(", ") }}</span>.
          Pemisah koma atau titik koma; baris judul boleh ada.
        </p>
        <p v-if="hint" class="text-xs italic text-ink-faint mt-1">{{ hint }}</p>
      </div>
      <button type="button" class="btn-secondary" @click.prevent="downloadTemplate">Unduh template</button>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <input ref="fileInput" type="file" accept=".csv,text/csv,text/plain" class="text-sm text-ink" :disabled="loading || form.processing" @change="pick" />
      <span v-if="loading" class="text-sm text-ink-muted">Memeriksa file...</span>
    </div>

    <p v-if="error" class="text-red-500 text-sm">{{ error }}</p>

    <template v-if="preview">
      <div class="flex flex-wrap gap-2 text-sm">
        <span class="badge badge-neutral">{{ preview.rows }} baris dibaca</span>
        <span class="badge" :class="preview.errors.length ? 'badge-danger' : 'badge-success'">
          {{ preview.errors.length ? `${preview.errors.length} baris bermasalah` : "Tidak ada error" }}
        </span>
      </div>

      <div v-if="preview.errors.length" class="overflow-x-auto max-h-72 overflow-y-auto rounded-xl border border-hairline">
        <table class="admin-table w-full text-sm">
          <thead>
            <tr>
              <th class="w-20">Baris</th>
              <th class="text-left">Masalah</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="e in preview.errors" :key="e.line">
              <td class="text-center tnum">{{ e.line || "-" }}</td>
              <td class="text-left text-danger">{{ e.messages.join(" ") }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <slot name="preview" :preview="preview" />

      <div class="flex flex-wrap items-center justify-end gap-4">
        <label class="flex items-center gap-2 text-sm text-ink-muted">
          <input v-model="form.replace" type="checkbox" class="rounded border-hairline text-primary" :disabled="form.processing" />
          {{ replaceLabel }}
        </label>
        <button type="button" class="btn-accent" :disabled="form.processing || preview.errors.length > 0 || !form.file" @click.prevent="submit">
          Impor ke draf
        </button>
      </div>
    </template>
  </section>
</template>

<script setup>
import { ref } from "vue";
import axios from "axios";
import { useForm } from "@inertiajs/vue3";

const props = defineProps({
  previewRoute: { type: String, required: true },
  importRoute: { type: String, required: true },
  columns: { type: Array, required: true },
  /* One example data row for the template file. */
  exampleRows: { type: Array, default: () => [] },
  rowNoun: { type: String, default: "baris" },
  replaceLabel: { type: String, default: "Hapus data lama yang tidak ada di CSV" },
  hint: String,
  templateName: { type: String, default: "template.csv" },
});

const fileInput = ref(null);
const preview = ref(null);
const loading = ref(false);
const error = ref("");
const form = useForm({ file: null, replace: false });

async function pick(event) {
  const file = event.target.files?.[0] ?? null;
  form.file = file;
  preview.value = null;
  error.value = "";
  if (!file) return;

  const data = new FormData();
  data.append("file", file);
  loading.value = true;
  try {
    preview.value = (await axios.post(props.previewRoute, data, { headers: { Accept: "application/json" } })).data;
  } catch (e) {
    error.value = e.response?.data?.message ?? "File tidak bisa dibaca.";
  } finally {
    loading.value = false;
  }
}

function submit() {
  form.post(props.importRoute, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      form.reset();
      preview.value = null;
      if (fileInput.value) fileInput.value.value = "";
    },
  });
}

function downloadTemplate() {
  const quote = (v) => (/[",;\n]/.test(String(v)) ? `"${String(v).replace(/"/g, '""')}"` : String(v));
  const lines = [props.columns, ...props.exampleRows].map((row) => row.map(quote).join(","));
  const blob = new Blob(["﻿" + lines.join("\n") + "\n"], { type: "text/csv;charset=utf-8" });
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = props.templateName;
  link.click();
  URL.revokeObjectURL(link.href);
}
</script>
