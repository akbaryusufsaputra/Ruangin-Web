<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="record ? 'Edit Config' : 'Tambah Config'" subtitle="Mengubah nilai akan menerbitkan versi baru" :back-route="route('admin.app-configs.index')" :form="form" @submit="submit">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.config_key" name="config_key" label="Config Key" placeholder="contoh: min_app_version" :disabled="!!record" hint="Huruf kecil, angka, titik, dan underscore. Tidak bisa diubah setelah dibuat." :form="form" required />
      <Field v-model="form.data_type" name="data_type" label="Tipe Data" type="select" :options="types" :placeholder="null" :form="form" required />
      <Field v-model="form.description" name="description" label="Deskripsi" :form="form" wide />
      <Field v-model="form.current_value" name="current_value" label="Nilai Aktif" type="textarea" :rows="2" :form="form" wide required />
      <Field v-model="form.is_public" name="is_public" label="Publikasikan ke API Mobile (/api/v1/config)" type="switch" on-label="Publik" off-label="Internal" :form="form" />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";

const props = defineProps({ breadcrumbs: Array, record: Object, types: Array });

const r = props.record ?? {};
const form = useForm({
  config_key: r.config_key ?? "",
  data_type: r.data_type ?? "string",
  description: r.description ?? "",
  current_value: r.current_value ?? "",
  is_public: r.is_public ?? true,
});

function submit() {
  props.record ? form.put(route("admin.app-configs.update", { appConfig: props.record.id })) : form.post(route("admin.app-configs.store"));
}
</script>
