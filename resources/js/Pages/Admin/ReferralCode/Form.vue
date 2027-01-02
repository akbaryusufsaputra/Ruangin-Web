<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="record ? `Edit Kode ${record.code}` : 'Tambah Kode'" :subtitle="record ? `Sudah dipakai ${record.uses} orang` : 'Kodenya dibuat otomatis setelah disimpan'" :back-route="route('admin.referral-codes.index')" :form="form" @submit="submit">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.name" name="name" label="Nama Video" placeholder="Contoh: Hitung RAB rumah 6x10" :form="form" required wide />
      <Field v-model="form.air_date" name="air_date" label="Tanggal Tayang" type="date" :hint="`Kode berlaku dari tanggal ini sampai ${openDays} hari setelahnya.`" :form="form" required />
      <Field v-model="form.max_uses" name="max_uses" label="Batas Pemakai" type="number" min="1" hint="Setelah sebanyak ini, kode tertutup sendiri." :form="form" required />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";

const props = defineProps({ breadcrumbs: Array, record: Object, openDays: Number });

const r = props.record ?? {};
const form = useForm({ name: r.name ?? "", air_date: r.air_date ?? "", max_uses: r.max_uses ?? 100 });

function submit() {
  props.record ? form.put(route("admin.referral-codes.update", { referralCode: props.record.id })) : form.post(route("admin.referral-codes.store"));
}
</script>
