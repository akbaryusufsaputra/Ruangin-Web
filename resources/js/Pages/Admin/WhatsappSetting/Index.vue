<template>
  <FormPage :breadcrumbs="breadcrumbs" title="WhatsApp Support & Email Notifikasi" subtitle="Nomor bantuan yang tampil di aplikasi mobile, email admin penerima notifikasi pembelian, dan kuota Lifetime Founder" :back-route="route('admin.dashboard.index')" :form="form" :readonly="!canEdit" @submit="form.put(route('admin.whatsapp-settings.update'))">
    <template #header-actions>
      <button v-if="canEdit" type="button" class="btn-secondary" :disabled="testForm.processing" @click="testForm.post(route('admin.whatsapp-settings.test-email'), { preserveScroll: true })">
        Kirim Email Tes
      </button>
    </template>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.admin_whatsapp_number" name="admin_whatsapp_number" label="Nomor WhatsApp Support" placeholder="Contoh: 6281234567890" hint="Awalan 62 atau 08; otomatis diformat ke tautan wa.me." :disabled="!canEdit" :form="form" required />
      <Field v-model="form.admin_notification_email" name="admin_notification_email" label="Email Admin Penerima Notifikasi" type="email" :hint="`Driver email aktif: ${mailDriver} (atur SMTP di .env).`" :disabled="!canEdit" :form="form" required />
      <Field v-model="form.support_email" name="support_email" label="Email Support (Publik)" type="email" hint="Kontak yang tampil di halaman Kebijakan Privasi dan Hapus Akun. Kosongkan untuk menyembunyikan." :disabled="!canEdit" :form="form" />
      <Field v-model="form.founder_quota" name="founder_quota" label="Kuota Slot Lifetime Founder" type="number" min="0" hint="Setelah slot habis, paket Lifetime otomatis disembunyikan dari aplikasi dan pembelian baru ditolak." :disabled="!canEdit" :form="form" required />
    </div>

    <div class="grid gap-4 grid-cols-2 lg:grid-cols-4 mt-6">
      <div class="stat-card">
        <span class="stat-card__label">Founder terjual</span>
        <p class="stat-card__value">{{ founder.sold }}</p>
        <p class="text-sm text-ink-muted">dari {{ founder.quota }} slot</p>
      </div>
      <div class="stat-card">
        <span class="stat-card__label">Sisa slot</span>
        <p class="stat-card__value" :class="founder.sold_out ? 'text-danger' : ''">{{ founder.remaining }}</p>
        <p class="text-sm text-ink-muted">{{ founder.sold_out ? "Lifetime ditutup" : "masih dijual" }}</p>
      </div>
      <div class="stat-card">
        <span class="stat-card__label">Trial 2 hari diberikan</span>
        <p class="stat-card__value">{{ founder.trials_granted }}</p>
        <p class="text-sm text-ink-muted">Pro gratis 2 hari</p>
      </div>
    </div>
  </FormPage>
</template>

<script setup>
import { useForm, usePage } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import { hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, settings: Object, mailDriver: String, founder: Object });

const canEdit = hasAccess("module.whatsapp-settings.edit", usePage().props.currentUser.role.permissions);
const form = useForm({ ...props.settings });
const testForm = useForm({});
</script>
