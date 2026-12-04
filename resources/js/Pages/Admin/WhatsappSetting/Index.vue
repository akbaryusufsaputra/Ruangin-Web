<template>
  <FormPage :breadcrumbs="breadcrumbs" title="Upgrade Paket via WhatsApp & Email" subtitle="Dipakai aplikasi mobile dan email otomatis saat user meminta upgrade paket" :back-route="route('admin.dashboard.index')" :form="form" :readonly="!canEdit" @submit="form.put(route('admin.whatsapp-settings.update'))">
    <template #header-actions>
      <button v-if="canEdit" type="button" class="btn-secondary" :disabled="testForm.processing" @click="testForm.post(route('admin.whatsapp-settings.test-email'), { preserveScroll: true })">
        Kirim Email Tes
      </button>
    </template>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.admin_whatsapp_number" name="admin_whatsapp_number" label="Nomor WhatsApp Admin" placeholder="Contoh: 6281234567890" hint="Awalan 62 atau 08; otomatis diformat ke tautan wa.me." :disabled="!canEdit" :form="form" required />
      <Field v-model="form.admin_notification_email" name="admin_notification_email" label="Email Admin Penerima Notifikasi" type="email" :hint="`Driver email aktif: ${mailDriver} (atur SMTP di .env).`" :disabled="!canEdit" :form="form" required />
      <Field v-model="form.manual_payment_info" name="manual_payment_info" label="Instruksi Pembayaran Manual (Mobile App & Email)" type="textarea" :rows="3" :disabled="!canEdit" :form="form" wide required />
      <Field v-model="form.upgrade_wa_template" name="upgrade_wa_template" label="Template Pesan WhatsApp Otomatis" type="textarea" :rows="3" hint="Variabel: {name}, {email}, {package}, {code}, {price}" :disabled="!canEdit" :form="form" wide required />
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
