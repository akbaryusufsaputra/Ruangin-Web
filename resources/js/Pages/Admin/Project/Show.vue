<template>
  <Head :title="project.name" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">{{ project.name }}</h1>
          <p class="page-header__subtitle">{{ project.project_type }} · milik {{ project.user?.name ?? "-" }}</p>
        </div>
      </header>
    </template>

    <div class="admin-card space-y-6">
      <dl class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div v-for="item in items" :key="item.label">
          <dt class="admin-label">{{ item.label }}</dt>
          <dd class="text-ink-strong" :class="item.mono ? 'font-mono text-xs' : ''">{{ item.value ?? "-" }}</dd>
        </div>
      </dl>
      <div class="flex justify-end">
        <Link :href="route('admin.projects.index')" class="btn-secondary">Kembali</Link>
      </div>
    </div>
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatDateTime, formatMoney } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, project: Object });
const p = props.project;

const items = [
  { label: "Nama Proyek", value: p.name },
  { label: "Pemilik", value: p.user ? `${p.user.name} (${p.user.email})` : null },
  { label: "Tipe Proyek", value: p.project_type },
  { label: "Jumlah Lantai", value: p.floors_count },
  { label: "Jumlah Ruangan", value: p.rooms_count },
  { label: "Total Luas", value: `${Number(p.total_area_m2).toLocaleString("id-ID")} m²` },
  { label: "Estimasi RAB", value: `Rp${formatMoney(p.estimated_budget_idr)}` },
  { label: "Sync Terakhir", value: formatDateTime(p.synced_at) },
  { label: "Client UUID", value: p.client_uuid, mono: true },
];
</script>
