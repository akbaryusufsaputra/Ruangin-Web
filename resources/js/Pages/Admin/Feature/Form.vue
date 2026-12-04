<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="record ? 'Edit Fitur' : 'Tambah Fitur'" subtitle="Fitur aplikasi yang bisa dibuka per paket" :back-route="route('admin.features.index')" :form="form" @submit="submit">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.name" name="name" label="Nama Fitur" :form="form" required />
      <Field v-model="form.feature_code" name="feature_code" label="Kode Fitur" hint="Harus sama dengan enum AppFeature di aplikasi." :form="form" required />
      <Field v-model="form.category" name="category" label="Kategori" type="select" :options="categories" :placeholder="null" :form="form" required />
      <Field v-model="form.min_app_version" name="min_app_version" label="Min. Versi Aplikasi" :form="form" />
      <Field v-model="form.sort_order" name="sort_order" label="Urutan" type="number" :form="form" required />
      <Field v-model="form.is_active" name="is_active" label="Status" type="switch" :form="form" />
      <Field v-model="form.description" name="description" label="Deskripsi" type="textarea" :rows="3" :form="form" wide />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";

const props = defineProps({ breadcrumbs: Array, record: Object, categories: Array });

const r = props.record ?? {};
const form = useForm({
  name: r.name ?? "",
  feature_code: r.feature_code ?? "",
  category: r.category ?? "core",
  min_app_version: r.min_app_version ?? "1.0.0",
  description: r.description ?? "",
  sort_order: r.sort_order ?? 0,
  is_active: r.is_active ?? true,
});

function submit() {
  props.record ? form.put(route("admin.features.update", { feature: props.record.id })) : form.post(route("admin.features.store"));
}
</script>
