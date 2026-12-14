<!-- Price list header fields, shared by the create form and the draft editor. -->
<template>
  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <Field v-model="form.name" name="name" label="Nama Daftar Harga" placeholder="Contoh: HSPK Kota Bandung 2025" :form="form" required />
    <Field name="region_code" label="Wilayah" :form="form" required>
      <template #default="{ id }">
        <SelectSearch :id="id" v-model="form.region_code" :options="regions" placeholder="Pilih provinsi / kab-kota" class="admin-input" :disabled="form.processing" />
      </template>
    </Field>
    <Field v-model="form.year" name="year" label="Tahun" type="number" min="2000" :form="form" required />
  </div>
</template>

<script setup>
import Field from "@/Components/Admin/Field.vue";
import SelectSearch from "@/Components/Select/SelectSearch.vue";

defineProps({ form: { type: Object, required: true }, regions: { type: Array, default: () => [] } });
</script>
