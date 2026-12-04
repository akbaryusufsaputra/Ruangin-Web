<template>
  <AdminLayout>
    <Head title="Access denied" />

    <div class="mx-auto flex max-w-lg flex-col items-center gap-4 py-16 text-center">
      <span class="badge badge-danger">403</span>
      <h1 class="font-nav text-xl font-semibold text-ink-strong">Access denied</h1>
      <p class="text-sm text-ink-muted">{{ message }}</p>
      <Link :href="ctaUrl" class="btn-primary mt-2">{{ ctaLabel }}</Link>
    </div>
  </AdminLayout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";

defineProps({
  message: { type: String, required: true },
  ctaLabel: { type: String, required: true },
  ctaUrl: { type: String, required: true },
});
</script>
