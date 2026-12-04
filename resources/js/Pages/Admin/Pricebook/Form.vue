<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="record ? 'Edit Harga Material' : 'Tambah Harga Material'" subtitle="Disinkronkan ke aplikasi mobile berdasarkan kode SKU" :back-route="route('admin.pricebook.index')" :form="form" @submit="submit">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.label" name="label" label="Nama Material" placeholder="Contoh: Semen PC 50 kg" :form="form" required />
      <Field v-model="form.key" name="key" label="Kode SKU" placeholder="Contoh: semen_pc_50kg" hint="Sesuaikan dengan kode SKU di aplikasi mobile agar harga tersinkron otomatis." :form="form" required />
      <Field v-model="form.category" name="category" label="Kategori" type="select" :options="categories" :placeholder="null" :form="form" required />
      <Field v-model="form.unit" name="unit" label="Satuan" placeholder="Contoh: sak, buah, dus, m³, lembar, batang" :form="form" required />
      <Field v-model="form.price_idr" name="price_idr" label="Harga Satuan (Rp)" type="number" min="0" :form="form" required />
      <Field v-model="form.is_active" name="is_active" label="Status" type="switch" :form="form" />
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
  label: r.label ?? "",
  key: r.key ?? "",
  category: r.category ?? "wall",
  unit: r.unit ?? "",
  price_idr: r.price_idr ?? 0,
  is_active: r.is_active ?? true,
});

function submit() {
  props.record ? form.put(route("admin.pricebook.update", { pricebookEntry: props.record.id })) : form.post(route("admin.pricebook.store"));
}
</script>
