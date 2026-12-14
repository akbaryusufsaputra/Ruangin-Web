<!-- Library header fields, shared by the create form and the draft editor. -->
<template>
  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <Field v-model="form.code" name="code" label="Kode Pustaka" placeholder="Contoh: PUPR-8-2023 atau AHSP-BDG-2025" hint="Sama untuk semua versi. Versi naik otomatis." :form="form" required />
    <Field v-model="form.name" name="name" label="Nama Pustaka" placeholder="Contoh: AHSP Permen PUPR 8/2023" :form="form" required />
    <Field name="region_code" label="Wilayah" hint="Kosongkan untuk AHSP nasional." :form="form">
      <template #default="{ id }">
        <SelectSearch :id="id" v-model="form.region_code" :options="regions" placeholder="Nasional (semua wilayah)" class="admin-input" clearable :disabled="form.processing" />
      </template>
    </Field>
    <Field v-model="form.year" name="year" label="Tahun" type="number" min="2000" :form="form" required />
    <Field v-model="form.overhead_pct" name="overhead_pct" label="Overhead & Keuntungan (%)" type="number" min="0" step="0.01" hint="Dipakai item yang tidak punya overhead sendiri." :form="form" required />
  </div>
</template>

<script setup>
import Field from "@/Components/Admin/Field.vue";
import SelectSearch from "@/Components/Select/SelectSearch.vue";

defineProps({ form: { type: Object, required: true }, regions: { type: Array, default: () => [] } });
</script>
