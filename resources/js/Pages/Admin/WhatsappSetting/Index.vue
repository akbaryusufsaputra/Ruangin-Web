<template>
  <FormPage :breadcrumbs="breadcrumbs" title="WhatsApp Support & Email Notifikasi" subtitle="Nomor bantuan yang tampil di aplikasi mobile dan email admin penerima notifikasi pembelian" :back-route="route('admin.dashboard.index')" :form="form" :readonly="!canEdit" @submit="form.put(route('admin.whatsapp-settings.update'))">
    <template #header-actions>
      <button v-if="canEdit" type="button" class="btn-secondary" :disabled="testForm.processing" @click="testForm.post(route('admin.whatsapp-settings.test-email'), { preserveScroll: true })">
        Kirim Email Tes
      </button>
    </template>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.admin_whatsapp_number" name="admin_whatsapp_number" label="Nomor WhatsApp Support" placeholder="Contoh: 6281234567890" hint="Awalan 62 atau 08; otomatis diformat ke tautan wa.me." :disabled="!canEdit" :form="form" required />
      <Field v-model="form.admin_notification_email" name="admin_notification_email" label="Email Admin Penerima Notifikasi" type="email" :hint="`Driver email aktif: ${mailDriver} (atur SMTP di .env).`" :disabled="!canEdit" :form="form" required />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm, usePage } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import { hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, settings: Object, mailDriver: String });

const canEdit = hasAccess("module.whatsapp-settings.edit", usePage().props.currentUser.role.permissions);
const form = useForm({ ...props.settings });
const testForm = useForm({});
</script>
