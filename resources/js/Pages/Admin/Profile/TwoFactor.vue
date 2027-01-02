<template>
  <Head title="Verifikasi 2 Langkah" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">Verifikasi 2 Langkah</h1>
          <p class="page-header__subtitle">Diminta saat membuat atau mengubah kode undangan</p>
        </div>
        <ProfileTabs />
      </header>
    </template>

    <section v-if="recoveryCodes.length" class="admin-card max-w-2xl mb-6">
      <h2 class="text-sm font-bold text-ink-strong mb-1">Simpan kode cadangan ini</h2>
      <p class="text-sm text-ink-muted mb-4">Dipakai kalau HP hilang. Tiap kode berlaku sekali, dan daftar ini tidak ditampilkan lagi.</p>
      <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 font-mono text-sm text-ink-strong">
        <li v-for="c in recoveryCodes" :key="c">{{ c }}</li>
      </ul>
    </section>

    <section class="admin-card max-w-2xl">
      <form v-if="!confirmed && !setup" class="space-y-5" @submit.prevent="send('post', 'store')">
        <p class="text-sm text-ink-muted">Siapkan aplikasi autentikator di HP, misalnya Google Authenticator. Masukkan password akunmu untuk mulai.</p>
        <Field v-model="form.password" name="password" label="Password" type="password" :form="form" required />
        <button type="submit" class="btn-primary" :disabled="form.processing">Mulai</button>
      </form>

      <form v-else-if="setup" class="space-y-5" @submit.prevent="send('post', 'confirm')">
        <p class="text-sm text-ink-muted">Pindai gambar ini dengan aplikasi autentikator, lalu ketik 6 angka yang muncul.</p>
        <!-- SVG drawn by the server from the account's own key. -->
        <div class="inline-block rounded-xl border border-hairline bg-white p-3" role="img" aria-label="Kode QR untuk aplikasi autentikator" v-html="setup.qr"></div>
        <p class="text-sm text-ink-muted break-all">Tidak bisa memindai? Ketik kunci ini: <span class="font-mono text-ink-strong">{{ setup.key }}</span></p>
        <Field v-model="form.code" name="code" label="6 angka dari aplikasi" :form="form" required />
        <button type="submit" class="btn-primary" :disabled="form.processing">Aktifkan</button>
      </form>

      <template v-else>
        <p v-if="passed" class="text-sm text-ink mb-6">Aktif dan sudah diverifikasi. Kamu bisa mengatur kode undangan.</p>
        <form v-else class="space-y-5 mb-6" @submit.prevent="send('post', 'verify')">
          <Field v-model="form.code" name="code" label="6 angka dari aplikasi" hint="HP hilang? Pakai salah satu kode cadangan." :form="form" required />
          <button type="submit" class="btn-primary" :disabled="form.processing">Verifikasi</button>
        </form>
        <form v-if="passed" class="space-y-5 border-t border-hairline pt-6" @submit.prevent="send('delete', 'destroy')">
          <h2 class="text-sm font-bold text-ink-strong">Matikan atau ganti HP</h2>
          <Field v-model="form.password" name="password" label="Password" type="password" :form="form" required />
          <Field v-model="form.code" name="code" label="6 angka terbaru atau kode cadangan" :form="form" required />
          <button type="submit" class="btn-danger" :disabled="form.processing">Matikan verifikasi 2 langkah</button>
        </form>
      </template>
    </section>
  </admin-layout>
</template>

<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import ProfileTabs from "@/Layouts/ProfileTabs.vue";
import Field from "@/Components/Admin/Field.vue";

defineProps({ breadcrumbs: Array, confirmed: Boolean, passed: Boolean, setup: Object, recoveryCodes: Array });

const form = useForm({ password: "", code: "" });
// Not form.reset(): after a success Inertia takes the sent values as the new defaults.
const clear = () => Object.assign(form, { password: "", code: "" });
const send = (method, name) => form[method](route(`admin.profile.two-factor.${name}`), { preserveScroll: true, onFinish: clear });
</script>
