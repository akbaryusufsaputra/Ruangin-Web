<template>
  <FormPage :breadcrumbs="breadcrumbs" title="Buat Draf Daftar Harga" subtitle="Harga bahan dan upah per wilayah yang dipakai aplikasi sebelum Master Pricebook" :back-route="route('admin.price-lists.index')" :form="form" @submit="submit">
    <HeaderFields :form="form" :regions="regions" />
    <p class="text-sm text-ink-muted">Setelah disimpan, isi harganya (atau impor CSV), lalu terbitkan.</p>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import HeaderFields from "./HeaderFields.vue";

defineProps({ breadcrumbs: Array, record: Object, regions: Array });

const form = useForm({ name: "", region_code: "", year: new Date().getFullYear() });

function submit() {
  form.post(route("admin.price-lists.store"));
}
</script>
