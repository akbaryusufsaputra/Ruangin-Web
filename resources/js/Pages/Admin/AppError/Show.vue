<template>
  <Head title="Detail Error" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title break-all">{{ text(type) }}</h1>
          <p class="page-header__subtitle">{{ formatDateTime(event.event_time, true) }}</p>
        </div>
        <span class="badge" :class="fatal ? 'badge-danger' : 'badge-warning'">{{ fatal ? "Fatal" : "Tidak fatal" }}</span>
      </header>
    </template>

    <div class="space-y-6">
      <section class="admin-card space-y-6">
        <dl class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div v-for="item in items" :key="item.label">
            <dt class="admin-label">{{ item.label }}</dt>
            <dd class="text-ink-strong break-all">{{ item.value ?? "-" }}</dd>
          </div>
        </dl>

        <div>
          <div class="flex items-center justify-between gap-3 mb-2">
            <p class="admin-label mb-0">Stack</p>
            <button type="button" class="btn-secondary" :disabled="!stack" @click="copyStack">Salin stack</button>
          </div>
          <pre class="bg-canvas border border-hairline rounded-xl p-4 text-xs font-mono overflow-x-auto whitespace-pre">{{ stack || "(tidak ada stack)" }}</pre>
          <p class="text-xs text-ink-muted mt-2">
            Stack versi rilis tersamarkan: simpan ke stack.txt, unduh SketYuk-v&lt;versi&gt;-symbols.zip dari GitHub Release aplikasi, lalu jalankan
            <code>flutter symbolize -i stack.txt -d &lt;file simbol&gt;</code>.
          </p>
        </div>

        <div v-if="extra">
          <p class="admin-label">Properti lain</p>
          <pre class="bg-canvas border border-hairline rounded-xl p-4 text-xs font-mono overflow-x-auto">{{ extra }}</pre>
        </div>
      </section>

      <section v-if="occurrences.length" class="admin-card">
        <h2 class="font-nav text-base font-semibold text-ink-strong mb-4">Kejadian terakhir di grup ini</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-sm border-collapse">
            <thead>
              <tr class="border-b border-hairline">
                <th v-for="h in ['Waktu', 'Versi App', 'Model HP', 'User']" :key="h" class="py-2 pr-4 text-left font-semibold text-ink-muted whitespace-nowrap">{{ h }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="o in occurrences" :key="o.id" class="border-b border-hairline last:border-b-0" :class="{ 'font-semibold': o.id === event.id }">
                <td class="py-3 pr-4 whitespace-nowrap">
                  <Link :href="route('admin.app-errors.show', { analyticsEvent: o.id })" class="hover:text-primary">{{ formatDateTime(o.event_time, true) }}</Link>
                </td>
                <td class="py-3 pr-4">{{ o.app_version ?? "-" }}</td>
                <td class="py-3 pr-4">{{ o.installation?.device_model ?? "-" }}</td>
                <td class="py-3 pr-4">{{ o.user?.name ?? "Guest" }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <div class="flex justify-end">
        <Link :href="route('admin.app-errors.index')" class="btn-secondary">Kembali</Link>
      </div>
    </div>
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import { useToast } from "vue-toastification";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatDateTime } from "@/mixins";

// Untrusted payload from a public endpoint: rendered only through {{ }} interpolation, never v-html.
const props = defineProps({ breadcrumbs: Array, event: Object, occurrences: Array });

const p = props.event.properties_json ?? {};
const text = (v) => (v === undefined || v === null ? "-" : typeof v === "string" ? v : JSON.stringify(v));
const fatal = p.fatal === true;
const stack = p.stack === undefined || p.stack === null ? "" : text(p.stack);
const { where, type, message, fatal: _f, stack: _s, ...rest } = p;
const extra = Object.keys(rest).length ? JSON.stringify(rest, null, 2) : "";

const items = [
  { label: "Lokasi (where)", value: text(where) },
  { label: "Pesan", value: text(message) },
  { label: "Versi App", value: props.event.app_version },
  { label: "Model HP", value: props.event.installation?.device_model },
  { label: "Platform", value: props.event.installation?.platform },
  { label: "Install UUID", value: props.event.installation?.install_uuid },
  { label: "User", value: props.event.user ? `${props.event.user.name} (${props.event.user.email})` : "Tidak login" },
  { label: "Diterima server", value: formatDateTime(props.event.created_at, true) },
];

const toast = useToast();
const copyStack = () =>
  (navigator.clipboard?.writeText(stack) ?? Promise.reject()).then(
    () => toast.success("Stack disalin."),
    () => toast.error("Gagal menyalin, pilih teks stack lalu salin manual."),
  );
</script>
