<template>
  <Head :title="t.title" />

  <LegalShell :whatsapp-number="whatsappNumber">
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
        <p class="mt-2 text-sm text-slate-500"><Marked :text="t.updated" /></p>
        <p class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="note">{{ t.draft }}</p>
      </div>

      <section v-for="section in t.sections" :key="section.heading">
        <h2 class="text-lg font-semibold text-slate-950">{{ section.heading }}</h2>
        <p class="mt-2"><Marked :text="section.body" /></p>
      </section>
    </article>
  </LegalShell>
</template>

<script setup>
import { computed, h, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import LegalShell from "@/Components/LegalShell.vue";

const props = defineProps({
  appName: { type: String, required: true },
  contactEmail: { type: String, default: null },
  whatsappNumber: { type: String, required: true },
  playStoreUrl: { type: String, required: true },
});

const lang = ref("id");

// Highlights [bracketed] placeholders that still need Morte's decision.
const Marked = (p) => p.text.split(/(\[[^\]]+\])/).map((part) =>
  /^\[.*\]$/.test(part) ? h("mark", { class: "rounded bg-amber-200 px-1" }, part) : part,
);
Marked.props = ["text"];

// Draft from HANDOVER_BACKEND_SUPPORT.md, Lampiran A. Not legal advice; Morte approves it before
// the terms_url App Config is added. Keep both languages in step.
const content = {
  id: {
    title: "Syarat & Ketentuan",
    updated: "Terakhir diperbarui: [tanggal]",
    draft: "DRAF: teks ini menunggu persetujuan Morte sebelum tayang. Bagian yang ditandai [kurung siku] belum final.",
    sections: [
      {
        heading: "1. Tentang layanan",
        body: `${props.appName} adalah aplikasi untuk membuat denah, mengukur ruangan, dan memperkirakan kebutuhan material. Layanan dikelola oleh [nama pemilik atau badan usaha]. Dengan memakai aplikasi, kamu menyetujui syarat ini.`,
      },
      {
        heading: "2. Akun",
        body: "Sebagian besar fitur bisa dipakai tanpa akun. Kalau membuat akun, isi data yang benar dan jaga kerahasiaan password. Kamu bisa menghapus akun kapan saja lewat Profil atau halaman Hapus Akun.",
      },
      {
        heading: "3. Hasil hitungan adalah perkiraan",
        body: "Ukuran, kebutuhan material, dan biaya dari aplikasi adalah alat bantu. Hasilnya bisa berbeda dari kondisi lapangan karena ketelitian alat ukur, harga setempat, dan cara kerja. Periksa ulang sebelum membeli bahan atau memulai pekerjaan. Aplikasi tidak menggantikan perhitungan struktur oleh tenaga ahli.",
      },
      {
        heading: "4. Paket berbayar",
        body: "Pembelian diproses oleh Google Play. Harga dan masa berlaku ditampilkan sebelum kamu membayar. Langganan diperpanjang otomatis sampai kamu membatalkannya di Google Play. Setelah dibatalkan, fitur Pro tetap aktif sampai masa berlakunya habis.",
      },
      {
        heading: "5. Pengembalian dana",
        body: "Permintaan pengembalian dana mengikuti kebijakan Google Play. Kalau Pro belum aktif setelah pembayaran, hubungi kami lewat menu Bantuan. [Kebijakan tambahan, bila ada.]",
      },
      {
        heading: "6. Paket Lifetime Founder",
        body: `Paket ini berlaku selama layanan ${props.appName} tersedia. [Pastikan sesuai dengan janji di halaman penjualan.]`,
      },
      {
        heading: "7. Data kamu",
        body: "Denah dan proyek tetap milikmu. Pengolahan data dijelaskan di Kebijakan Privasi. Simpan cadangan untuk pekerjaan penting.",
      },
      {
        heading: "8. Papan masukan",
        body: "Ide dan komentar bisa dilihat pengguna lain. Jangan menulis data pribadi, ujaran kebencian, atau iklan. Kami bisa menyembunyikan isi yang melanggar.",
      },
      {
        heading: "9. Pemakaian yang dilarang",
        body: "Jangan membobol sistem pembayaran, mengganggu server, atau menjual ulang akses akun. Akun yang melanggar bisa dinonaktifkan.",
      },
      {
        heading: "10. Batas tanggung jawab",
        body: "Sejauh diizinkan hukum, kami tidak bertanggung jawab atas kerugian tidak langsung akibat pemakaian hasil hitungan tanpa pemeriksaan ulang. Hak kamu sebagai konsumen menurut hukum Indonesia tetap berlaku.",
      },
      {
        heading: "11. Perubahan",
        body: "Syarat ini bisa diperbarui. Perubahan penting akan diumumkan di aplikasi.",
      },
      {
        heading: "12. Hukum dan kontak",
        body: "Syarat ini mengikuti hukum Republik Indonesia. Kontak: [email bantuan] atau WhatsApp yang tercantum di aplikasi.",
      },
    ],
  },
  en: {
    title: "Terms & Conditions",
    updated: "Last updated: [date]",
    draft: "DRAFT: this text is awaiting Morte's approval before it goes live. Parts marked [in brackets] are not final.",
    sections: [
      {
        heading: "1. About the service",
        body: `${props.appName} is an app for drawing floor plans, measuring rooms, and estimating material needs. The service is run by [owner or business name]. By using the app, you agree to these terms.`,
      },
      {
        heading: "2. Account",
        body: "Most features work without an account. If you create one, enter accurate details and keep your password secret. You can delete your account at any time from Profile or the Delete Account page.",
      },
      {
        heading: "3. Calculations are estimates",
        body: "Measurements, material quantities and costs from the app are aids. Results may differ from conditions on site because of measuring accuracy, local prices and working methods. Double-check before buying materials or starting work. The app does not replace structural calculations by a qualified professional.",
      },
      {
        heading: "4. Paid plans",
        body: "Purchases are processed by Google Play. The price and validity period are shown before you pay. Subscriptions renew automatically until you cancel them in Google Play. After cancelling, Pro features stay active until the current period ends.",
      },
      {
        heading: "5. Refunds",
        body: "Refund requests follow Google Play's policy. If Pro is not active after payment, contact us through the Help menu. [Additional policy, if any.]",
      },
      {
        heading: "6. Lifetime Founder plan",
        body: `This plan is valid for as long as the ${props.appName} service is available. [Make sure this matches the promise on the sales page.]`,
      },
      {
        heading: "7. Your data",
        body: "Your floor plans and projects remain yours. How we process data is explained in the Privacy Policy. Keep backups of important work.",
      },
      {
        heading: "8. Feedback board",
        body: "Ideas and comments are visible to other users. Do not post personal data, hate speech or advertising. We may hide content that breaks these rules.",
      },
      {
        heading: "9. Prohibited use",
        body: "Do not tamper with the payment system, disrupt the servers, or resell account access. Accounts that break these rules may be deactivated.",
      },
      {
        heading: "10. Limitation of liability",
        body: "To the extent permitted by law, we are not liable for indirect losses caused by using calculation results without double-checking them. Your consumer rights under Indonesian law still apply.",
      },
      {
        heading: "11. Changes",
        body: "These terms may be updated. Important changes will be announced in the app.",
      },
      {
        heading: "12. Governing law and contact",
        body: "These terms are governed by the laws of the Republic of Indonesia. Contact: [support email] or the WhatsApp number shown in the app.",
      },
    ],
  },
};

const t = computed(() => content[lang.value]);
</script>
