<template>
  <FormPage :breadcrumbs="breadcrumbs" title="Catat Request Manual" subtitle="Untuk request yang masuk lewat WhatsApp; user & admin menerima email notifikasi" :back-route="route('admin.upgrade-requests.index')" :form="form" @submit="form.post(route('admin.upgrade-requests.store'))">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.user_id" name="user_id" label="Pengguna" type="select" :options="users" :form="form" required />
      <Field v-model="form.requested_package_id" name="requested_package_id" label="Paket Diminta" type="select" :options="proPackages" :form="form" required />
      <Field v-model="form.user_note" name="user_note" label="Catatan / Pesan WA dari User" type="textarea" :rows="3" :form="form" wide />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";

defineProps({ breadcrumbs: Array, users: Array, proPackages: Array });

const form = useForm({ user_id: null, requested_package_id: null, user_note: "" });
</script>
