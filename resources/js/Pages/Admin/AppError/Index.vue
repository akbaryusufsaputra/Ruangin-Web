<template>
  <Head title="Laporan Error" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">Laporan Error</h1>
          <p class="page-header__subtitle">Error dari aplikasi (event app_error), dikelompokkan per lokasi, jenis, dan pesan. Disimpan 90 hari.</p>
        </div>
      </header>
    </template>

    <section class="admin-card">
      <p v-if="truncated" class="text-sm text-ink-muted mb-3">Dihitung dari 10.000 error terakhir.</p>
      <p v-if="!groups.length" class="text-sm text-ink-muted">Belum ada laporan error.</p>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm border-collapse">
          <thead>
            <tr class="border-b border-hairline">
              <th v-for="h in ['Error', 'Kejadian', 'Perangkat', 'Versi App', 'Terakhir']" :key="h" class="py-2 pr-4 text-left font-semibold text-ink-muted whitespace-nowrap">{{ h }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="g in groups" :key="g.latest_id" class="border-b border-hairline last:border-b-0 align-top">
              <td class="py-3 pr-4 min-w-[18rem]">
                <div class="flex flex-wrap items-center gap-2">
                  <span v-if="g.fatal" class="badge badge-danger">Fatal</span>
                  <Link :href="route('admin.app-errors.show', { analyticsEvent: g.latest_id })" class="font-semibold text-ink-strong hover:text-primary break-all">{{ g.type ?? "-" }}</Link>
                </div>
                <p class="text-ink break-all line-clamp-2">{{ g.message ?? "-" }}</p>
                <p class="text-xs text-ink-muted font-mono break-all">{{ g.where ?? "-" }}</p>
              </td>
              <td class="py-3 pr-4 tnum">{{ g.count }}</td>
              <td class="py-3 pr-4 tnum">{{ g.devices }}</td>
              <td class="py-3 pr-4">{{ g.versions.join(", ") || "-" }}</td>
              <td class="py-3 pr-4 whitespace-nowrap">{{ formatDateTime(g.last_seen, true) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatDateTime } from "@/mixins";

defineProps({ breadcrumbs: Array, groups: Array, truncated: Boolean });
</script>
