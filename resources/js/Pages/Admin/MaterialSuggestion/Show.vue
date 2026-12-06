<template>
  <Head :title="s.name" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">{{ s.name }}</h1>
          <p class="page-header__subtitle">
            v{{ s.latest_version }} · dari {{ s.user?.name ?? "-" }} ·
            <span class="badge" :class="statusClass[s.status]">{{ statusLabel(s.status) }}</span>
          </p>
        </div>
      </header>
    </template>

    <div class="space-y-6">
      <div class="admin-card space-y-6">
        <dl class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div v-for="item in summary" :key="item.label">
            <dt class="admin-label">{{ item.label }}</dt>
            <dd class="text-ink-strong" :class="item.mono ? 'font-mono text-xs break-all' : ''">{{ item.value ?? "-" }}</dd>
          </div>
        </dl>

        <div class="overflow-x-auto">
          <table class="admin-table w-full text-sm">
            <thead>
              <tr>
                <th class="text-left">Bahan</th>
                <th>Satuan</th>
                <th>Per {{ basisLabel(m.basis) }}</th>
                <th>Isi / Kemasan</th>
                <th>Harga</th>
                <th class="text-left">Rumus</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in m.items" :key="item.id">
                <td class="text-left font-semibold">{{ item.name }}</td>
                <td class="text-center">{{ item.unit }}</td>
                <td class="text-center">{{ item.formula ? "-" : item.per_basis }}</td>
                <td class="text-center">{{ item.pack_size }}</td>
                <td class="text-center">{{ item.price_idr ? `Rp${formatMoney(item.price_idr)}` : "-" }}</td>
                <td class="text-left font-mono text-xs">{{ item.formula ?? "-" }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="admin-card space-y-4">
        <h2 class="font-nav text-base font-semibold text-ink-strong">Review</h2>
        <p v-if="s.reviewed_at" class="text-sm text-ink-muted">
          Terakhir {{ statusLabel(s.status).toLowerCase() }} untuk v{{ s.reviewed_version }} oleh {{ s.reviewer?.name ?? "-" }},
          {{ formatDateTime(s.reviewed_at, true) }}<template v-if="s.review_note"> — "{{ s.review_note }}"</template>
        </p>
        <p v-if="s.status === 'pending' && s.reviewed_version" class="text-sm text-warn">
          Ada versi baru (v{{ s.latest_version }}) sejak review terakhir.
        </p>
        <p v-if="s.global_material" class="text-sm">
          Material Komunitas:
          <span class="badge" :class="s.global_material.is_active ? 'badge-success' : 'badge-neutral'">
            {{ s.global_material.is_active ? `Tampil (v${s.global_material.version})` : "Ditarik" }}
          </span>
        </p>

        <form v-if="canReview" class="space-y-4" @submit.prevent>
          <Field v-model="form.note" name="note" label="Catatan (wajib bila ditolak)" type="textarea" :rows="2" :form="form" />
          <div class="flex flex-wrap justify-end gap-3">
            <button v-if="s.global_material?.is_active" type="button" class="btn-secondary" :disabled="form.processing" @click="submit('withdraw')">
              Tarik dari Komunitas
            </button>
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="submit('reject')">Tolak</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="submit('approve')">Setujui &amp; Tampilkan</button>
          </div>
        </form>
      </div>

      <div v-if="s.revisions.length > 1" class="admin-card space-y-2">
        <h2 class="font-nav text-base font-semibold text-ink-strong">Riwayat Versi</h2>
        <ul class="text-sm space-y-1">
          <li v-for="r in s.revisions" :key="r.id">
            v{{ r.version }} — {{ r.material_json.name }} · {{ r.material_json.items.length }} bahan · {{ formatDateTime(r.created_at, true) }}
          </li>
        </ul>
      </div>

      <div class="flex justify-end">
        <Link :href="route('admin.material-suggestions.index')" class="btn-secondary">Kembali</Link>
      </div>
    </div>
  </admin-layout>
</template>

<script setup>
import { computed } from "vue";
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import Field from "@/Components/Admin/Field.vue";
import { formatDateTime, formatMoney, hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, suggestion: Object, statuses: Array, bases: Array });
const s = computed(() => props.suggestion);
const m = computed(() => props.suggestion.material_json);

const page = usePage();
const canReview = computed(() => hasAccess("module.material-suggestions.edit", page.props.currentUser.role.permissions));

const statusClass = { pending: "badge-warning", approved: "badge-success", rejected: "badge-danger" };
const statusLabel = (v) => props.statuses.find((o) => o.value === v)?.label ?? v;
const basisLabel = (v) => props.bases.find((o) => o.value === v)?.label ?? v;

const summary = computed(() => [
  { label: "Dasar Hitung", value: basisLabel(m.value.basis) },
  { label: "Cadangan", value: `${m.value.waste_pct}%` },
  { label: "Jumlah Bahan", value: m.value.items.length },
  { label: "Pengirim", value: s.value.user ? `${s.value.user.name} (${s.value.user.email})` : null },
  { label: "Versi Aplikasi", value: s.value.app_version },
  { label: "Dikirim", value: formatDateTime(s.value.updated_at, true) },
  { label: "ID Usulan", value: s.value.suggestion_id, mono: true },
]);

const form = useForm({ note: "" });
function submit(action) {
  form.post(route(`admin.material-suggestions.${action}`, { materialSuggestion: props.suggestion.id }), {
    preserveScroll: true,
    onSuccess: () => form.reset(),
  });
}
</script>
