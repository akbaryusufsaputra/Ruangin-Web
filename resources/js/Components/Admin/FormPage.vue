<!--
  The med-expo Create/Edit archetype: page header + admin-card holding a form
  with Back / Save in the footer (ADMIN_DESIGN.md §5–6). The page passes an
  Inertia useForm() and its fields in the default slot.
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
        <slot name="header-actions" />
      </header>
    </template>

    <div class="admin-card">
      <form @submit.prevent="$emit('submit')">
        <div class="flex flex-col space-y-6">
          <slot />

          <div class="flex flex-row justify-end space-x-4 mt-10">
            <Link
              class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline focus:outline-none focus:ring-2 focus:ring-hairline disabled:cursor-not-allowed disabled:opacity-50 transition-colors"
              :href="backRoute"
            >
              Kembali
            </Link>
            <button v-if="!readonly" type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
          </div>
        </div>
      </form>
    </div>

    <slot name="after" />
  </admin-layout>
</template>

<script setup>
import { Head, Link } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";

defineProps({
  breadcrumbs: { type: Array, default: () => [] },
  title: { type: String, required: true },
  subtitle: String,
  backRoute: { type: String, required: true },
  form: { type: Object, required: true },
  readonly: Boolean,
});

defineEmits(["submit"]);
</script>
