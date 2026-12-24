<template>
  <Head title="Lomba Desain" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">Lomba Desain</h1>
          <p class="page-header__subtitle">{{ STATUS[event.status].text }}</p>
        </div>
        <a :href="pageUrl" target="_blank" rel="noopener" class="btn-secondary">Lihat halaman event</a>
      </header>
    </template>

    <section v-if="canEdit" class="admin-card mb-6">
      <div class="mb-5 flex items-center gap-4 border-b border-hairline pb-5">
        <button type="button" role="switch" :aria-checked="visible" aria-labelledby="visible-label" :disabled="busy" class="relative h-7 w-12 shrink-0 rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-50" :class="visible ? 'bg-primary' : 'bg-slate-400'" @click="toggleVisible">
          <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white transition-transform" :class="{ 'translate-x-5': visible }"></span>
        </button>
        <div class="text-sm">
          <p id="visible-label" class="font-semibold text-ink-strong">Tampilkan ke tester</p>
          <p class="text-ink-muted">{{ visible ? "Pengumuman ada di Beranda aplikasi dan halaman event bisa dibuka siapa saja." : "Tersembunyi. Hanya admin yang bisa membuka halaman event." }}</p>
        </div>
      </div>
      <div class="flex flex-wrap gap-3">
        <button v-for="(to, i) in next" :key="to" type="button" :class="i === 0 && event.status !== 'judging' ? 'btn-primary' : 'btn-secondary'" :disabled="busy" @click="change(to)">{{ STATUS[to].action }}</button>
        <button v-if="event.status === 'judging'" type="button" class="btn-primary" :disabled="busy" @click="finish">Umumkan pemenang dan bagikan hadiah</button>
      </div>
    </section>

    <section class="admin-card">
      <p v-if="!entries.length" class="text-sm text-ink-muted">Belum ada peserta.</p>
      <div v-for="e in entries" :key="e.id" class="border-b border-hairline py-4 first:pt-0 last:border-b-0 last:pb-0 text-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="font-semibold text-ink-strong">{{ e.rank ? `${e.rank}. ` : "" }}{{ e.name }}
              <span v-if="e.is_disqualified" class="badge badge-danger">Gugur</span>
              <span v-else-if="!e.is_valid" class="badge badge-neutral">Belum lengkap</span>
              <span v-if="e.prize_status" class="badge" :class="e.prize_status === 'needs_manual' ? 'badge-warning' : 'badge-success'">{{ PRIZE[e.prize_status] }}</span>
            </p>
            <p class="text-ink-muted break-all">{{ e.email }} · {{ e.package ?? "-" }}</p>
            <p class="text-ink-muted">{{ e.bugs }} laporan bug<template v-if="e.last_upload_at"> · kirim terakhir {{ formatDateTime(e.last_upload_at, true) }}</template></p>
          </div>
          <p class="text-right tnum"><span class="text-2xl font-bold text-ink-strong">{{ e.score }}</span>
            <span v-if="e.adjustment" class="block text-ink-muted">otomatis {{ e.auto_score }}, koreksi {{ e.adjustment > 0 ? "+" : "" }}{{ e.adjustment }}</span>
          </p>
        </div>
        <p class="mt-2 text-ink">
          <template v-for="(p, i) in e.parts" :key="p.key">{{ i ? " · " : "" }}{{ p.title }} {{ p.points }}/{{ p.max }}</template>
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
          <a v-for="(f, slot) in e.files" :key="slot" :href="route('admin.contest.file', { entry: e.id, slot })" target="_blank" rel="noopener" class="text-primary font-semibold">{{ SLOT[slot] }}</a>
          <button v-if="canEdit && event.status !== 'done'" type="button" class="text-primary font-semibold" @click="open(e)">Koreksi nilai</button>
        </div>
        <p v-if="e.judge_note && editing !== e.id" class="mt-2 text-ink-muted">Catatan: {{ e.judge_note }}</p>
        <form v-if="editing === e.id" class="mt-3 grid gap-4 rounded-lg border border-hairline p-4 md:grid-cols-2" @submit.prevent="save(e)">
          <Field v-model="form.adjustment" name="adjustment" label="Tambah atau kurangi nilai" type="number" step="0.5" min="-100" max="100" :form="form" required />
          <Field v-model="form.is_disqualified" name="is_disqualified" label="Gugurkan peserta ini" type="switch" :form="form" />
          <Field v-model="form.judge_note" name="judge_note" label="Alasan (dibaca peserta)" type="textarea" :rows="2" :form="form" wide />
          <div class="flex gap-3 md:col-span-2">
            <button type="submit" class="btn-primary" :disabled="form.processing">Simpan koreksi</button>
            <button type="button" class="btn-secondary" @click="editing = null">Batal</button>
          </div>
        </form>
      </div>
    </section>
  </admin-layout>
</template>

<script setup>
import { ref } from "vue";
import { Head, router, useForm, usePage } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import Field from "@/Components/Admin/Field.vue";
import { formatDateTime, hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, event: Object, next: Array, visible: Boolean, pageUrl: String, entries: Array });

const STATUS = {
  preview: { text: "Belum dimulai. Pengiriman karya masih tutup.", action: "Kembali ke belum dimulai", ask: "Tutup pengiriman dan kembali ke belum dimulai? Karya yang sudah masuk tetap ada." },
  running: { text: "Lomba berjalan. Peserta bisa mengirim karya.", action: "Mulai event", ask: "Buka pengiriman karya sekarang?" },
  judging: { text: "Pengiriman ditutup. Cek karya, lalu umumkan pemenang.", action: "Selesaikan event", ask: "Tutup pengiriman karya sekarang?" },
  done: { text: "Pemenang sudah diumumkan dan hadiah dibagikan." },
};
const PRIZE = { granted: "Pro selamanya terpasang", already_lifetime: "Sudah Pro selamanya", needs_manual: "Langganan masih jalan, pasang manual" };
const SLOT = { survey: "Laporan survey", rab: "RAB", view3d: "Gambar 3D" };

const canEdit = hasAccess("module.contest.edit", usePage().props.currentUser.role.permissions);
const busy = ref(false);
const editing = ref(null);
const form = useForm({ adjustment: 0, is_disqualified: false, judge_note: "" });

const post = (url, data = {}) => router.post(url, data, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });

function toggleVisible() {
  if (!props.visible && !confirm("Tampilkan pengumuman dan halaman event ke semua pengguna?")) return;
  post(route("admin.contest.visibility"), { visible: !props.visible });
}

function change(to) {
  const hidden = to === "running" && !props.visible ? " Event masih tersembunyi dari tester." : "";
  const ask = to === "running" && props.event.status === "judging" ? "Buka lagi pengiriman karya?" : STATUS[to].ask;
  if (confirm(ask + hidden)) post(route("admin.contest.status"), { status: to });
}

function finish() {
  const n = props.entries.filter((e) => e.rank).length;
  if (confirm(`Umumkan pemenang dan pasang Pro selamanya ke ${n} peserta? Ini tidak bisa dibatalkan dari sini.`)) post(route("admin.contest.finish"));
}

function open(e) {
  form.clearErrors();
  Object.assign(form, { adjustment: e.adjustment, is_disqualified: e.is_disqualified, judge_note: e.judge_note ?? "" });
  editing.value = e.id;
}

const save = (e) => form.put(route("admin.contest.judge", { entry: e.id }), { preserveScroll: true, onSuccess: () => (editing.value = null) });
</script>
