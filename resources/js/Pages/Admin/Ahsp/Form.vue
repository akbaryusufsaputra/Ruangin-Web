<template>
  <FormPage :breadcrumbs="breadcrumbs" title="Buat Draf Pustaka AHSP" subtitle="Analisa harga satuan pekerjaan per daerah yang ditarik aplikasi untuk RAB" :back-route="route('admin.ahsp.index')" :form="form" @submit="submit">
    <HeaderFields :form="form" :regions="regions" />
    <p class="text-sm text-ink-muted">Setelah disimpan, isi item dan komponennya (atau impor CSV), lalu terbitkan.</p>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import HeaderFields from "./HeaderFields.vue";

defineProps({ breadcrumbs: Array, record: Object, regions: Array, workKeys: Array, kinds: Array });

const form = useForm({
  code: "",
  name: "",
  region_code: "",
  year: new Date().getFullYear(),
  overhead_pct: 10,
});

function submit() {
  form.post(route("admin.ahsp.store"));
}
</script>
