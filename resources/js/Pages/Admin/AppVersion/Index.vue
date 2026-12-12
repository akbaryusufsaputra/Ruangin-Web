<template>
  <FormPage :breadcrumbs="breadcrumbs" title="Versi Aplikasi" subtitle="Wajib update dan saran update untuk aplikasi mobile, dibandingkan lewat build number (versionCode)" :back-route="route('admin.dashboard.index')" :form="form" :readonly="!canEdit" @submit="form.put(route('admin.app-version.update'))">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.app_min_build" name="app_min_build" label="Build Minimum (wajib update)" type="number" min="0" hint="Aplikasi dengan build di bawah angka ini menampilkan layar Wajib Update dan menahan sinkron. 0 = tidak ada yang ditahan." :disabled="!canEdit" :form="form" required />
      <Field v-model="form.app_latest_build" name="app_latest_build" label="Build Terbaru (saran update)" type="number" min="0" hint="Di bawah angka ini aplikasi hanya menampilkan saran update yang boleh ditutup." :disabled="!canEdit" :form="form" required />
      <Field v-model="form.app_update_message" name="app_update_message" label="Pesan Wajib Update" type="textarea" :rows="2" :placeholder="defaultMessage" hint="Kosongkan untuk memakai pesan bawaan." :disabled="!canEdit" :form="form" wide />
      <Field v-model="form.app_sync_block_enabled" name="app_sync_block_enabled" label="Tolak sinkron dari build di bawah minimum (HTTP 426)" type="switch" hint="Rem kedua di server. Hanya berlaku untuk aplikasi yang mengirim header X-App-Build; aplikasi lama tanpa header tetap bisa sinkron." :disabled="!canEdit" :form="form" wide />
    </div>

    <div class="mt-6 rounded-lg border border-hairline bg-primary-wash p-4 text-sm text-ink-muted space-y-2">
      <p><span class="font-semibold text-ink-strong">Link update:</span> <a :href="updateUrl" target="_blank" rel="noopener" class="text-primary break-all">{{ updateUrl }}</a></p>
      <p class="font-semibold text-ink-strong">Urutan rilis yang aman</p>
      <ol class="list-decimal pl-5 space-y-1">
        <li>Isi Build Minimum dengan build yang sedang beredar, supaya belum ada yang tertahan.</li>
        <li>Rilis aplikasi yang membaca pengaturan ini dan mengirim header X-App-Build.</li>
        <li>Setelah sebagian besar pengguna sudah di versi itu, naikkan Build Minimum setiap ada perubahan format data yang bisa dirusak versi lama.</li>
        <li>Aktifkan "Tolak sinkron" bila perlu rem di server.</li>
      </ol>
    </div>
  </FormPage>
</template>

<script setup>
import { useForm, usePage } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import { hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, settings: Object, updateUrl: String, defaultMessage: String });

const canEdit = hasAccess("module.app-version.edit", usePage().props.currentUser.role.permissions);
const form = useForm({ ...props.settings });
</script>
