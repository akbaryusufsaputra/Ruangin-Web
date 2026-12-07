<template>
  <Head title="Hapus Akun" />

  <LegalShell :whatsapp-number="whatsappNumber">
    <div class="space-y-8">
      <div>
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">Hapus Akun {{ appName }}</h1>
        <p class="mt-3">
          Kamu bisa menghapus akun {{ appName }} beserta data pribadinya kapan saja, lewat aplikasi atau lewat halaman ini.
        </p>
      </div>

      <div v-if="deleted" class="rounded-xl border border-teal-200 bg-teal-50 p-5 text-teal-900" role="status">
        <p class="font-semibold">Akun kamu sudah dihapus.</p>
        <p class="mt-1 text-sm">Semua sesi login sudah diakhiri. Terima kasih sudah memakai {{ appName }}.</p>
      </div>

      <section>
        <h2 class="text-lg font-semibold text-slate-950">Cara 1: dari aplikasi</h2>
        <ol class="mt-3 list-decimal space-y-1.5 pl-5">
          <li>Buka aplikasi {{ appName }} dan pastikan sudah masuk (login) dan tersambung ke internet.</li>
          <li>Buka <strong>Pengaturan → Profil</strong>.</li>
          <li>Ketuk <strong>Hapus akun</strong>, lalu konfirmasi dengan password atau akun Google kamu.</li>
        </ol>
      </section>

      <section>
        <h2 class="text-lg font-semibold text-slate-950">Cara 2: di halaman ini</h2>
        <p class="mt-2 text-sm text-slate-600">
          Masukkan email dan password akun kamu. Kalau kamu daftar dengan Google dan belum pernah membuat password,
          pakai Cara 1 atau hubungi kami (kontak di bawah).
        </p>

        <form class="mt-5 space-y-4 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="submit">
          <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input
              id="email"
              v-model="form.email"
              type="email"
              autocomplete="email"
              required
              class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/30"
              :aria-invalid="!!form.errors.email"
              aria-describedby="email-error"
            />
            <p v-if="form.errors.email" id="email-error" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
          </div>

          <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="current-password"
              required
              class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/30"
              :aria-invalid="!!form.errors.password"
              aria-describedby="password-error"
            />
            <p v-if="form.errors.password" id="password-error" class="mt-1 text-sm text-red-600">{{ form.errors.password }}</p>
          </div>

          <label class="flex items-start gap-2.5 text-sm">
            <input v-model="form.confirm" type="checkbox" class="mt-1 h-4 w-4 rounded border-slate-300" />
            <span>Saya mengerti akun dan data di bawah akan dihapus dan tidak bisa dikembalikan.</span>
          </label>
          <p v-if="form.errors.confirm" class="-mt-2 text-sm text-red-600">{{ form.errors.confirm }}</p>

          <button
            type="submit"
            :disabled="form.processing"
            class="w-full rounded-lg bg-red-600 px-4 py-2.5 font-semibold text-white hover:bg-red-700 disabled:opacity-60"
          >{{ form.processing ? "Menghapus..." : "Hapus akun saya" }}</button>
        </form>
      </section>

      <section>
        <h2 class="text-lg font-semibold text-slate-950">Data yang dihapus</h2>
        <ul class="mt-3 list-disc space-y-1.5 pl-5">
          <li>Nama, nomor HP, alamat, profesi, nama usaha, dan tautan ke akun Google kamu.</li>
          <li>Email kamu dilepas dari akun, jadi bisa dipakai mendaftar lagi.</li>
          <li>Proyek dan Quick Calc yang tersinkron ke server.</li>
          <li>Semua sesi login di semua perangkat diakhiri.</li>
        </ul>
        <h2 class="mt-6 text-lg font-semibold text-slate-950">Data yang tetap disimpan</h2>
        <ul class="mt-3 list-disc space-y-1.5 pl-5">
          <li>Catatan transaksi pembelian, karena dibutuhkan untuk pembukuan. Catatan ini tidak lagi terhubung dengan nama atau kontak kamu.</li>
          <li>Masukan dan komentar yang sudah kamu kirim tetap ada, tetapi tidak lagi menampilkan nama kamu.</li>
          <li>Data proyek yang masih ada di HP kamu tidak ikut terhapus; hapus aplikasinya untuk menghapus data itu.</li>
        </ul>
      </section>

      <section>
        <h2 class="text-lg font-semibold text-slate-950">Butuh bantuan?</h2>
        <ul class="mt-3 space-y-1.5">
          <li v-if="contactEmail">Email: <a :href="`mailto:${contactEmail}`" class="text-teal-700 underline">{{ contactEmail }}</a></li>
          <li>WhatsApp: <a :href="`https://wa.me/${whatsappNumber}`" target="_blank" rel="noopener" class="text-teal-700 underline">+{{ whatsappNumber }}</a></li>
        </ul>
      </section>
    </div>
  </LegalShell>
</template>

<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import LegalShell from "@/Components/LegalShell.vue";

defineProps({
  appName: { type: String, required: true },
  contactEmail: { type: String, default: null },
  whatsappNumber: { type: String, required: true },
  playStoreUrl: { type: String, required: true },
  deleted: { type: Boolean, default: false },
});

const form = useForm({ email: "", password: "", confirm: false });

function submit() {
  form.post(route("account-deletion.store"), {
    preserveScroll: true,
    onFinish: () => form.reset("password"),
  });
}
</script>
