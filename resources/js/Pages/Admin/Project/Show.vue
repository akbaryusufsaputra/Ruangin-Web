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
    </div>

    <div class="admin-card mt-6 space-y-4">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-lg font-semibold text-ink-strong">Bentuk Proyek</h2>
          <p class="text-sm text-ink-muted">{{ view === "3d" ? sceneNote : "Digambar dari data proyek yang terakhir disinkronkan dari aplikasi." }}</p>
        </div>
        <div class="flex gap-1 rounded-lg bg-canvas p-1">
          <button
            v-for="v in [{ key: '2d', label: 'Denah 2D' }, { key: '3d', label: '3D' }]"
            :key="v.key"
            type="button"
            class="rounded-md px-4 py-1.5 text-sm font-medium transition"
            :class="view === v.key ? 'bg-surface text-primary shadow-sm' : 'text-ink-muted hover:text-ink'"
            @click="view = v.key"
          >
            {{ v.label }}
          </button>
        </div>
      </div>

      <template v-if="view === '2d'">
        <ProjectFloorPlan v-if="plan && plan.floors.length" :plan="plan" />
        <p v-else class="rounded-xl border border-dashed border-hairline p-8 text-center text-sm text-ink-muted">
          Proyek ini belum punya data denah dari aplikasi.
        </p>
      </template>
      <template v-else>
        <ProjectScene3D v-if="sceneUrl" :scene-url="sceneUrl" :file-name="p.name" />
        <p v-else class="rounded-xl border border-dashed border-hairline p-8 text-center text-sm text-ink-muted">
          Belum ada data 3D. Data 3D dikirim oleh aplikasi versi terbaru saat proyek disinkronkan.
        </p>
      </template>
    </div>

    <div class="mt-6 flex justify-end">
      <Link :href="route('admin.projects.index')" class="btn-secondary">Kembali</Link>
    </div>
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import ProjectFloorPlan from "@/Components/Admin/ProjectFloorPlan.vue";
import ProjectScene3D from "@/Components/Admin/ProjectScene3D.vue";
import { computed, ref } from "vue";
import { formatDateTime, formatMoney } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, project: Object, plan: Object, sceneUrl: String });
const p = props.project;
const view = ref("2d");

// The scene is only refreshed by app builds that send it; an older build may have synced since.
const sceneNote = computed(() => {
  if (!p.scene_updated_at) return "Dibuat oleh aplikasi saat sinkron.";
  const stale = p.synced_at && new Date(p.synced_at) - new Date(p.scene_updated_at) > 60_000;
  return stale
    ? `Data 3D dari ${formatDateTime(p.scene_updated_at)}, lebih lama dari sinkron terakhir; perubahan sesudahnya belum tampil.`
    : `Dibuat oleh aplikasi saat sinkron ${formatDateTime(p.scene_updated_at)}.`;
});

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
