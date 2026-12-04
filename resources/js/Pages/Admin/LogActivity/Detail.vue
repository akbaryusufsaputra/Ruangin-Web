<template>
  <Head title="Detail Log Activity" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">Detail Log Activity</h1>
          <p class="page-header__subtitle">{{ formatDateTime(log.created_at) }}</p>
        </div>
        <span class="badge" :class="actionBadge(log.action)">{{ log.action }}</span>
      </header>
    </template>

    <div class="admin-card space-y-6">
      <dl class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div v-for="item in items" :key="item.label">
          <dt class="admin-label">{{ item.label }}</dt>
          <dd class="text-ink-strong">{{ item.value ?? "-" }}</dd>
        </div>
      </dl>

      <div v-if="log.properties">
        <p class="admin-label">Properties</p>
        <pre class="bg-canvas border border-hairline rounded-xl p-4 text-xs font-mono overflow-x-auto">{{ JSON.stringify(log.properties, null, 2) }}</pre>
      </div>

      <div class="flex justify-end">
        <Link :href="route('admin.log-activity.index')" class="btn-secondary">Kembali</Link>
      </div>
    </div>
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatDateTime } from "@/mixins";
import { actionBadge } from "@/Pages/Admin/LogActivity/badges";

const props = defineProps({ breadcrumbs: Array, log: Object });

const items = [
  { label: "User", value: props.log.user ? `${props.log.user.name} (${props.log.user.email})` : "Sistem" },
  { label: "Deskripsi", value: props.log.description },
  { label: "Subject", value: props.log.subject_type ? `${props.log.subject_type} #${props.log.subject_id}` : null },
  { label: "IP Address", value: props.log.ip_address },
];
</script>
