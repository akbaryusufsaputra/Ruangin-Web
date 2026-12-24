<template>
  <Head :title="t.title" />

  <LegalShell>
    <template #actions>
      <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm" role="group" aria-label="Bahasa / Language">
        <button
          v-for="code in ['id', 'en']"
          :key="code"
          type="button"
          class="rounded-md px-3 py-1 font-medium"
          :class="lang === code ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
          :aria-pressed="lang === code"
          @click="lang = code"
        >{{ code.toUpperCase() }}</button>
      </div>
    </template>

    <article class="space-y-8">
      <div>
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">{{ t.title }}</h1>
        <p class="mt-2 text-sm text-slate-500">{{ t.updated }}</p>
        <p class="mt-4">{{ t.intro }}</p>
      </div>

      <section v-for="section in t.sections" :key="section.heading">
        <h2 class="text-lg font-semibold text-slate-950">{{ section.heading }}</h2>
        <p v-if="section.body" class="mt-2">{{ section.body }}</p>
        <ul v-if="section.items" class="mt-3 list-disc space-y-1.5 pl-5">
          <li v-for="item in section.items" :key="item">{{ item }}</li>
        </ul>
      </section>

      <section>
        <h2 class="text-lg font-semibold text-slate-950">{{ t.deleteHeading }}</h2>
        <p class="mt-2">
          {{ t.deleteBody }}
          <Link :href="route('account-deletion')" class="font-medium text-teal-700 underline">{{ t.deleteLink }}</Link>.
        </p>
      </section>

      <section>
        <h2 class="text-lg font-semibold text-slate-950">{{ t.contactHeading }}</h2>
        <p class="mt-2">{{ t.contactBody }}</p>
        <ul class="mt-3 space-y-1.5">
          <li v-if="contactEmail">Email: <a :href="`mailto:${contactEmail}`" class="text-teal-700 underline">{{ contactEmail }}</a></li>
          <li>{{ t.ticketLine }}</li>
        </ul>
      </section>
    </article>
  </LegalShell>
</template>

<script setup>
import { computed, ref } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import LegalShell from "@/Components/LegalShell.vue";

const props = defineProps({
  appName: { type: String, required: true },
  contactEmail: { type: String, default: null },
  playStoreUrl: { type: String, required: true },
});

const lang = ref("id");

// Keep in step with what the app and API really collect (Play Console "Data safety" form).
const content = {
  id: {
    title: "Kebijakan Privasi",
    updated: "Terakhir diperbarui: 24 Desember 2026",
    intro: `Kebijakan ini menjelaskan data apa yang dikumpulkan aplikasi ${props.appName} (Denah & Material), untuk apa data itu dipakai, dan bagaimana kamu bisa menghapusnya. Semua fitur ukur, sketsa, dan hitung material tetap bisa dipakai tanpa akun dan tanpa internet; data hanya dikirim ke server kami kalau kamu masuk (login) dan memakai fitur sinkron.`,
    sections: [
      {
        heading: "Data yang kami kumpulkan",
        items: [
          "Data akun dan profil: nama, email, nomor HP, alamat, profesi, dan nama usaha yang kamu isi. Kalau masuk dengan Google, kami menerima nama, email, dan ID akun Google kamu.",
          "Data proyek dan Quick Calc yang kamu sinkronkan: nama proyek, denah, ukuran ruangan, dan perkiraan anggaran.",
          "Riwayat pembelian: paket yang dibeli, harga, dan bukti pembelian dari Google Play. Kami tidak pernah menerima data kartu atau rekening; pembayaran diproses oleh Google Play.",
          "Masukan, laporan bug, komentar, dan screenshot yang kamu lampirkan, beserta model perangkat dan versi aplikasi.",
          "Data pemakaian aplikasi (telemetri) dan laporan error: kejadian seperti aplikasi dibuka atau pembelian dimulai, versi aplikasi, model perangkat, dan ID instalasi acak yang dibuat aplikasi (bukan nomor IMEI atau ID iklan).",
          "Kode notifikasi acak dari Firebase (Google) yang dipakai untuk mengantar pengumuman ke HP kamu. Kode ini tidak dihubungkan dengan akun kamu.",
        ],
      },
      {
        heading: "Data yang tidak kami kirim ke server",
        items: [
          "Foto survei dan foto ruangan tetap tersimpan di HP kamu dan tidak di-upload ke server. Kalau ganti HP, pakai fitur cadangan (.zip) di aplikasi.",
          "Fitur input suara memakai layanan pengenalan suara di perangkat (bisa disediakan oleh Google). Rekaman suara tidak dikirim ke server kami.",
          "Data kamera, AR, sensor gerak, dan pengukur laser Bluetooth hanya dipakai di perangkat untuk mengukur.",
        ],
      },
      {
        heading: "Untuk apa data dipakai",
        items: [
          "Menyediakan akun, sinkron proyek antar perangkat, dan cadangan di cloud.",
          "Mengaktifkan paket Pro dan memverifikasi pembelian ke Google Play.",
          "Menanggapi masukan dan laporan bug, termasuk mengirim email notifikasi ke tim kami.",
          "Memperbaiki aplikasi berdasarkan data pemakaian dan laporan error.",
          "Mengirim email terkait akun, misalnya pengingat masa aktif paket.",
          "Mengirim pengumuman lewat notifikasi HP. Kamu bisa mematikannya di pengaturan HP.",
        ],
      },
      {
        heading: "Berbagi data",
        body: "Kami tidak menjual data kamu dan tidak menampilkan iklan. Data hanya dibagikan ke penyedia layanan yang kami perlukan untuk menjalankan aplikasi: Google (Google Play untuk pembayaran, Masuk dengan Google, Firebase untuk notifikasi) dan penyedia server tempat data disimpan. Ide dan saran di papan masukan bisa dilihat pengguna lain beserta nama kamu; laporan bug hanya bisa dilihat oleh kamu dan admin.",
      },
      {
        heading: "Keamanan dan penyimpanan",
        body: "Semua data dikirim lewat koneksi terenkripsi (HTTPS). Data akun disimpan selama akun kamu aktif. Catatan transaksi pembelian tetap kami simpan setelah akun dihapus karena dibutuhkan untuk pembukuan, tetapi tidak lagi terhubung dengan nama atau kontak kamu.",
      },
      {
        heading: "Anak-anak",
        body: `${props.appName} ditujukan untuk pengguna dewasa (kontraktor, tukang, arsitek, dan pemilik rumah), bukan untuk anak-anak.`,
      },
    ],
    deleteHeading: "Menghapus akun dan data",
    deleteBody: "Kamu bisa menghapus akun dari aplikasi (Profil → Hapus akun) atau lewat halaman web",
    deleteLink: "Hapus Akun",
    contactHeading: "Kontak",
    contactBody: "Kalau ada pertanyaan soal privasi atau ingin meminta data kamu dihapus, hubungi kami:",
    ticketLine: "Tiket pribadi di aplikasi (menu FAQ & Bantuan)",
  },
  en: {
    title: "Privacy Policy",
    updated: "Last updated: 24 December 2026",
    intro: `This policy explains what data the ${props.appName} app (Floor Plan & Materials) collects, what it is used for, and how you can delete it. Every measuring, sketching and material calculation feature works without an account and without internet; data is only sent to our server when you sign in and use sync.`,
    sections: [
      {
        heading: "Data we collect",
        items: [
          "Account and profile data: the name, email, phone number, address, profession and business name you enter. If you sign in with Google, we receive your name, email and Google account ID.",
          "Projects and Quick Calc items you sync: project name, floor plan, room sizes and estimated budget.",
          "Purchase history: the package bought, its price and the Google Play purchase record. We never receive card or bank details; payment is processed by Google Play.",
          "Feedback, bug reports, comments and attached screenshots, together with the device model and app version.",
          "App usage (telemetry) and error reports: events such as app opened or purchase started, app version, device model, and a random installation ID created by the app (not the IMEI or advertising ID).",
          "A random notification code from Firebase (Google) used to deliver announcements to your phone. It is not linked to your account.",
        ],
      },
      {
        heading: "Data we do not send to our server",
        items: [
          "Survey and room photos stay on your phone and are not uploaded. When changing phones, use the in-app backup (.zip).",
          "Voice input uses the device's speech recognition service (which may be provided by Google). Audio is not sent to our server.",
          "Camera, AR, motion sensor and Bluetooth laser meter data are only used on the device to measure.",
        ],
      },
      {
        heading: "How we use data",
        items: [
          "To provide your account, sync projects between devices, and back them up in the cloud.",
          "To activate Pro packages and verify purchases with Google Play.",
          "To respond to feedback and bug reports, including notification emails to our team.",
          "To improve the app using usage data and error reports.",
          "To send account emails, such as package expiry reminders.",
          "To send announcements as phone notifications. You can turn them off in your phone settings.",
        ],
      },
      {
        heading: "Sharing",
        body: "We do not sell your data and the app shows no ads. Data is only shared with service providers needed to run the app: Google (Google Play billing, Sign in with Google, Firebase for notifications) and the hosting provider that stores the data. Ideas and suggestions on the feedback board are visible to other users with your name; bug reports are visible only to you and the admins.",
      },
      {
        heading: "Security and retention",
        body: "All data is sent over an encrypted connection (HTTPS). Account data is kept while your account is active. Purchase transaction records are kept after an account is deleted because they are needed for bookkeeping, but they are no longer linked to your name or contact details.",
      },
      {
        heading: "Children",
        body: `${props.appName} is meant for adults (contractors, builders, architects and home owners), not for children.`,
      },
    ],
    deleteHeading: "Deleting your account and data",
    deleteBody: "You can delete your account in the app (Profile → Delete account) or on the web page",
    deleteLink: "Delete Account",
    contactHeading: "Contact",
    contactBody: "For privacy questions or to ask for your data to be deleted, contact us:",
    ticketLine: "A private ticket in the app (FAQ & Help menu)",
  },
};

const t = computed(() => content[lang.value]);
</script>
