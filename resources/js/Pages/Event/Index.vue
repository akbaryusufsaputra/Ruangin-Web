<template>
  <Head title="Lomba Desain Rumah" />

  <div class="min-h-screen bg-[#EEF1F6] pb-16 text-[15px] leading-relaxed text-slate-700">
    <header class="bg-[#0F172A] text-white">
      <div class="mx-auto max-w-2xl px-5 pb-20 pt-5">
        <div class="flex items-center justify-between gap-3 text-sm">
          <span class="font-semibold">SketYuk!</span>
          <span class="rounded-full border border-white/20 px-3 py-1 text-slate-200">{{ statusText }}</span>
        </div>
        <h1 class="mt-9 text-4xl font-bold leading-[1.15] tracking-tight text-balance sm:text-5xl">Lomba Desain Rumah</h1>
        <p class="mt-3 max-w-lg text-slate-300">Gambar rumah terbaikmu di SketYuk!, lengkapi laporan dan biayanya, lalu kirim di sini. Nilaimu langsung keluar.</p>
        <p class="mt-5 font-semibold tabular-nums text-[#FB923C]">{{ dateRange }}</p>
      </div>
    </header>

    <main class="mx-auto -mt-12 max-w-2xl space-y-4 px-4">
      <!-- Prizes -->
      <section class="card grid grid-cols-[2fr_3fr] divide-x divide-slate-200 !p-0" aria-label="Hadiah">
        <div class="p-5">
          <p class="text-sm text-slate-500">Juara 1</p>
          <p class="mt-1 text-2xl font-bold tabular-nums tracking-tight text-slate-900">{{ rupiah(live.winner_prize_idr) }}</p>
        </div>
        <div class="p-5">
          <p class="text-sm text-slate-500">Semua peserta yang sah</p>
          <p class="mt-1 text-lg font-bold leading-snug tracking-tight text-slate-900">Sahabat Sket, Pro selamanya</p>
          <p class="mt-0.5 text-sm tabular-nums">Senilai Paket Founder {{ rupiah(live.founder_price_idr) }}</p>
        </div>
      </section>

      <!-- Result -->
      <section v-if="live.status === 'done' && live.top.length" class="card">
        <h2 class="h2">Pemenangnya {{ live.top[0].name }}</h2>
        <p class="mt-1 tabular-nums">Nilai akhir {{ num(live.top[0].score) }} dari 100. Selamat!</p>
      </section>

      <!-- My entry -->
      <section class="card" aria-live="polite">
        <template v-if="!me && live.status === 'preview'">
          <h2 class="h2">Pengiriman dibuka {{ day(live.starts_on, { weekday: "long", day: "numeric", month: "long" }) }}</h2>
          <p class="mt-1">Kamu sudah boleh mulai menggambar dan memotret ruangannya. PDF laporan dan RAB terbuka gratis setelah kamu ikut lomba.</p>
        </template>
        <template v-else-if="!me">
          <h2 class="h2">{{ live.status === "running" ? "Masuk untuk ikut" : "Masuk untuk melihat nilaimu" }}</h2>
          <p class="mt-1">{{ signInHint }}</p>
          <div ref="googleBox" class="mt-4 min-h-[44px]" :class="{ hidden: !googleClientId }"></div>
          <form class="mt-4 space-y-3" @submit.prevent="signIn">
            <label class="block">
              <span class="label">Email</span>
              <input v-model="login.email" type="email" autocomplete="email" required class="input" />
            </label>
            <label class="block">
              <span class="label">Kata sandi</span>
              <input v-model="login.password" type="password" autocomplete="current-password" required class="input" />
            </label>
            <button class="btn-main w-full" :disabled="busy">{{ busy ? "Sebentar..." : "Masuk" }}</button>
          </form>
        </template>

        <template v-else>
          <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
              <h2 class="h2">{{ entry ? "Nilaimu" : `Halo, ${me.name}` }}</h2>
              <p class="mt-1 break-words text-sm text-slate-500">
                {{ me.email }}
                <button type="button" class="ml-1 inline-flex min-h-[32px] items-center underline underline-offset-2" @click="signOut">Keluar</button>
              </p>
            </div>
            <p v-if="entry" class="shrink-0 text-right">
              <span class="text-4xl font-bold tabular-nums tracking-tight text-slate-900">{{ num(entry.score) }}</span><span class="text-slate-500">/100</span>
              <span v-if="entry.rank" class="block text-sm font-semibold text-[#C2410C]">Peringkat {{ entry.rank }}</span>
            </p>
          </div>

          <button v-if="!entry && isOpen" type="button" class="btn-main mt-4 w-full" :disabled="busy" @click="join">Ikut lomba, buka Pro gratis</button>
          <p v-if="!entry && !isOpen" class="mt-3">{{ live.status === "preview" ? "Pengiriman dibuka saat lomba dimulai. Kamu sudah boleh mulai menggambar." : "Kamu tidak ikut lomba ini." }}</p>
          <p v-if="entry && isOpen && !entry.is_valid" class="note mt-4">Belum terhitung sebagai peserta. Minimal kirim 1 PDF yang ada denahnya dan 1 gambar 3D Realistis.</p>
          <p v-if="entry && isOpen && me.is_pro" class="mt-3 text-sm">Fitur Pro sudah terbuka di akunmu. Kalau di aplikasi masih terkunci, tutup lalu buka lagi aplikasinya.</p>
          <p v-if="entry?.is_disqualified" class="note mt-4">Karyamu tidak dinilai.</p>
          <p v-if="entry?.judge_note" class="note mt-4">Catatan juri: {{ entry.judge_note }}</p>
          <p v-if="live.status === 'done' && prizeText" class="note mt-4">{{ prizeText }}</p>
        </template>
        <p v-if="error" role="alert" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-red-800">{{ error }}</p>
      </section>

      <!-- The three files. Doubles as the scoring guide before joining. -->
      <section v-for="part in parts" :key="part.key" class="card">
        <div class="flex items-baseline justify-between gap-3">
          <h2 class="h2">{{ part.title }}</h2>
          <p class="shrink-0 tabular-nums"><b class="text-lg text-slate-900">{{ entry ? `${num(part.points)}/${part.max}` : part.max }}</b> poin</p>
        </div>
        <div v-if="entry" class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
          <div class="h-full rounded-full bg-[#F97316] transition-[width] duration-500 motion-reduce:transition-none" :style="{ width: `${(part.points / part.max) * 100}%` }"></div>
        </div>
        <p class="mt-3">{{ GUIDE[part.key].how }}</p>

        <div v-if="entry && isOpen" class="mt-4">
          <label class="btn-file" :class="{ 'pointer-events-none opacity-60': uploading }">
            <input type="file" class="sr-only" :accept="GUIDE[part.key].accept" :disabled="!!uploading" @change="upload(GUIDE[part.key].slot, $event)" />
            {{ uploading === GUIDE[part.key].slot ? (progress < 100 ? `Mengirim ${progress}%` : "Menilai...") : entry.files[GUIDE[part.key].slot] ? "Ganti file" : GUIDE[part.key].button }}
          </label>
          <p v-if="entry.files[GUIDE[part.key].slot]" class="mt-2 break-all text-sm text-slate-500">Terkirim: {{ entry.files[GUIDE[part.key].slot].name }}</p>
          <p v-if="slotError[GUIDE[part.key].slot]" role="alert" class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-red-800">{{ slotError[GUIDE[part.key].slot] }}</p>
        </div>

        <ul class="mt-4 divide-y divide-slate-200 border-t border-slate-200">
          <li v-for="item in part.items" :key="item.label" class="flex justify-between gap-4 py-2.5">
            <div>
              <p class="text-slate-900">{{ item.label }}</p>
              <p v-if="entry && item.hint" class="text-sm text-slate-500">{{ item.hint }}</p>
            </div>
            <p class="shrink-0 tabular-nums" :class="entry && item.points >= item.max ? 'font-semibold text-slate-900' : ''">{{ entry ? `${num(item.points)}/${item.max}` : item.max }}</p>
          </li>
        </ul>
      </section>

      <!-- Ranking -->
      <section v-if="live.status !== 'preview'" class="card">
        <h2 class="h2">{{ live.status === "done" ? "Peringkat akhir" : "Peringkat sementara" }}</h2>
        <p v-if="!live.top.length" class="mt-1">Belum ada karya yang lengkap. Jadilah yang pertama.</p>
        <ol v-else class="mt-3 divide-y divide-slate-200">
          <li v-for="row in live.top" :key="row.rank" class="flex items-center gap-4 py-2.5">
            <span class="w-5 tabular-nums text-slate-500">{{ row.rank }}</span>
            <span class="min-w-0 flex-1 truncate font-semibold text-slate-900">{{ row.name }}</span>
            <span class="tabular-nums">{{ num(row.score) }}</span>
          </li>
        </ol>
        <p v-if="live.participants > live.top.length" class="mt-2 text-sm text-slate-500">{{ live.participants }} peserta sudah lengkap.</p>
      </section>

      <!-- Rules -->
      <section class="card">
        <h2 class="h2">Aturan</h2>
        <ul class="mt-3 list-disc space-y-2 pl-5">
          <li v-for="rule in rules" :key="rule">{{ rule }}</li>
        </ul>
      </section>

      <p class="px-1 pt-2 text-sm text-slate-500">
        <a :href="playStoreUrl" class="inline-block py-2 underline underline-offset-2">Buka SketYuk! di Play Store</a>
        <span aria-hidden="true"> · </span>
        <Link :href="route('privacy')" class="inline-block py-2 underline underline-offset-2">Kebijakan Privasi</Link>
      </p>
    </main>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { Head, Link } from "@inertiajs/vue3";

const props = defineProps({
  event: { type: Object, required: true },
  playStoreUrl: { type: String, required: true },
  contactEmail: { type: String, default: null },
  googleClientId: { type: String, default: null },
});

const TOKEN_KEY = "sketyuk_event_token";
const GUIDE = {
  survey: {
    slot: "survey",
    accept: "application/pdf,.pdf",
    button: "Pilih PDF laporan",
    how: "Di sketmu, buka tab Export lalu Laporan Hasil Survey (PDF). Isi Kartu Ruangan dan tambah foto dulu supaya laporannya lengkap.",
  },
  rab: {
    slot: "rab",
    accept: "application/pdf,.pdf",
    button: "Pilih PDF RAB",
    how: "Isi harga material, lalu buka tab Export dan pilih PDF Penawaran Resmi (SPH) dengan tabel RAB.",
  },
  view: {
    slot: "view3d",
    accept: "image/jpeg,image/png",
    button: "Pilih gambar 3D",
    how: "Denah 2D dibaca dari PDF di atas. Untuk 3D, buka 3D Realistis, putar sampai rumah terlihat dari pojok atas, lalu ketuk ikon kamera.",
  },
};
// Shown before joining. Keep in step with ContestScorer::score().
const EMPTY_PARTS = [
  { key: "survey", title: "Laporan Hasil Survey", max: 50, items: [["Data sampul: klien, alamat, surveyor", 6], ["Jumlah ruangan", 6], ["Fungsi, kondisi, dan catatan ruangan", 8], ["Semua ruangan ada fotonya", 8], ["Banyaknya foto", 14], ["Rencana pekerjaan tiap ruangan", 8]] },
  { key: "rab", title: "Perhitungan RAB", max: 30, items: [["Banyaknya baris material", 12], ["Semua baris ada harganya", 8], ["Total biaya tercetak", 4], ["Upah atau jadwal tukang", 3], ["Lampiran foto di RAB", 3]] },
  { key: "view", title: "Denah 2D dan 3D Realistis", max: 20, items: [["Denah 2D di dalam PDF", 10], ["Gambar 3D Realistis tampak isometri", 10]] },
].map((p) => ({ ...p, items: p.items.map(([label, max]) => ({ label, max })) }));

const live = ref(props.event);
const me = ref(null);
const entry = ref(null);
const busy = ref(false);
const error = ref("");
const slotError = reactive({});
const uploading = ref(null);
const progress = ref(0);
const login = reactive({ email: "", password: "" });
const googleBox = ref(null);
let token = null;

const isOpen = computed(() => live.value.status === "running");
const parts = computed(() => entry.value?.result?.parts ?? EMPTY_PARTS);
const statusText = computed(() => ({ preview: "Segera mulai", running: "Sedang berlangsung", judging: "Sedang dinilai", done: "Selesai" })[live.value.status]);
const signInHint = computed(() => (isOpen.value ? "Pakai akun yang sama dengan di aplikasi. Fitur Pro langsung terbuka selama lomba." : "Pakai akun yang sama dengan di aplikasi."));
const day = (iso, opts) => new Intl.DateTimeFormat("id-ID", { timeZone: "Asia/Jakarta", ...opts }).format(new Date(`${iso}T12:00:00+07:00`));
const long = { weekday: "long", day: "numeric", month: "long", year: "numeric" };
const dateRange = computed(() => `${day(live.value.starts_on, { weekday: "long", day: "numeric", month: "long" })} sampai ${day(live.value.ends_on, long)}`);
const rupiah = (n) => `Rp${new Intl.NumberFormat("id-ID").format(n)}`;
const num = (n) => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 1 }).format(n ?? 0);
const prizeText = computed(() => ({
  granted: "Sahabat Sket sudah masuk ke akunmu. Buka ulang aplikasi untuk melihatnya.",
  already_lifetime: "Akunmu sudah Pro selamanya, jadi tidak ada yang perlu diubah.",
  needs_manual: `Langganan Pro kamu masih berjalan. Hentikan dulu di Play Store, lalu kabari kami${props.contactEmail ? ` di ${props.contactEmail}` : " lewat tiket di aplikasi"} supaya hadiahmu kami pasang.`,
})[entry.value?.prize_status]);
const rules = [
  "Satu akun satu karya. File boleh diganti kapan saja sebelum lomba ditutup, dan yang dinilai file terakhir.",
  "Peserta yang sah mengirim minimal 1 PDF yang ada denahnya dan 1 gambar 3D Realistis.",
  "Desain harus buatan sendiri di SketYuk!. File yang sama dengan peserta lain ditolak.",
  "Nilai keluar otomatis. Setelah ditutup, isi karya dicek lagi, dan nilai bisa dikoreksi dengan alasan yang bisa kamu baca.",
  "Kalau nilai sama, yang lebih banyak melapor bug selama lomba menang. Lapor lewat menu Masukan & Bug di aplikasi. Kalau masih sama, yang mengirim lebih dulu.",
  "Jangan masukkan data pribadi orang lain. Nama klien dan alamat boleh karangan.",
  "File hanya dilihat tim SketYuk! untuk penilaian. Di peringkat hanya tampil nama depan dan inisialmu.",
  "Pemenang dihubungi lewat email akunnya. Google tidak terlibat dalam lomba ini.",
];

function apply(data) {
  live.value = data.event;
  me.value = data.user;
  entry.value = data.entry;
}

async function api(path, { method = "GET", body } = {}) {
  let res;
  try {
    res = await fetch(`/api/v1${path}`, {
      method,
      headers: { Accept: "application/json", "Content-Type": "application/json", ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: body ? JSON.stringify(body) : undefined,
    });
  } catch {
    throw new Error("Tidak ada koneksi. Cek internetmu lalu coba lagi.");
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401 && token) forget();
    throw new Error(messageOf(data, res.status));
  }
  return data;
}

function messageOf(data, status) {
  if (status === 413) return "File terlalu besar untuk server. Kurangi foto lalu coba lagi.";
  if (status === 429) return "Terlalu sering mencoba. Tunggu satu menit lalu coba lagi.";
  return Object.values(data?.errors ?? {})[0]?.[0] ?? (status < 500 && data?.message) ?? "";
}

async function run(task) {
  busy.value = true;
  error.value = "";
  try {
    await task();
  } catch (e) {
    error.value = e.message || "Ada gangguan di server. Coba lagi sebentar.";
  } finally {
    busy.value = false;
  }
}

function remember(value) {
  token = value;
  try { sessionStorage.setItem(TOKEN_KEY, value); } catch { /* private mode: signed in until the page closes */ }
}

function forget() {
  token = null;
  me.value = null;
  entry.value = null;
  try { sessionStorage.removeItem(TOKEN_KEY); } catch { /* nothing stored */ }
}

const signIn = () => run(async () => {
  remember((await api("/auth/login", { method: "POST", body: { ...login, device_name: "SketYuk! Lomba" } })).token);
  login.password = "";
  apply(await api("/event/me"));
});

const signInWithGoogle = (response) => run(async () => {
  remember((await api("/auth/google/existing", { method: "POST", body: { id_token: response.credential, device_name: "SketYuk! Lomba" } })).token);
  apply(await api("/event/me"));
});

const signOut = () => run(async () => {
  await api("/auth/logout", { method: "POST" }).catch(() => {});
  forget();
  loadGoogle();
});

const join = () => run(async () => apply(await api("/event/join", { method: "POST" })));

/* XHR instead of fetch: reports with photos are large, so the progress matters. */
function upload(slot, event) {
  const file = event.target.files[0];
  event.target.value = "";
  if (!file) return;
  slotError[slot] = "";
  uploading.value = slot;
  progress.value = 0;
  const form = new FormData();
  form.append("file", file);
  const xhr = new XMLHttpRequest();
  xhr.open("POST", `/api/v1/event/files/${slot}`);
  xhr.setRequestHeader("Accept", "application/json");
  xhr.setRequestHeader("Authorization", `Bearer ${token}`);
  xhr.upload.onprogress = (e) => { progress.value = Math.round((e.loaded / e.total) * 100); };
  xhr.onerror = () => { slotError[slot] = "Pengiriman terputus. Cek internetmu lalu coba lagi."; };
  xhr.onload = () => {
    let data = {};
    try { data = JSON.parse(xhr.responseText); } catch { /* an HTML error page */ }
    if (xhr.status === 200) return apply(data);
    slotError[slot] = messageOf(data, xhr.status) || "Ada gangguan di server. Coba lagi sebentar.";
  };
  xhr.onloadend = () => { uploading.value = null; };
  xhr.send(form);
}

function loadGoogle() {
  if (!props.googleClientId || me.value) return;
  const draw = () => {
    if (!googleBox.value) return;
    window.google.accounts.id.initialize({ client_id: props.googleClientId, callback: signInWithGoogle });
    window.google.accounts.id.renderButton(googleBox.value, { theme: "outline", size: "large", text: "signin_with", locale: "id" });
  };
  if (window.google?.accounts?.id) return setTimeout(draw);
  const script = document.createElement("script");
  script.src = "https://accounts.google.com/gsi/client";
  script.async = true;
  script.onload = draw;
  document.head.appendChild(script);
}

onMounted(async () => {
  const code = window.location.hash.match(/^#kode=(\w{48})$/)?.[1];
  if (code) {
    history.replaceState(history.state, "", window.location.pathname);
    await run(async () => remember((await api("/event/session", { method: "POST", body: { code } })).token));
  } else {
    try { token = sessionStorage.getItem(TOKEN_KEY); } catch { /* not available */ }
  }
  if (token) await run(async () => apply(await api("/event/me")));
  loadGoogle();
});
</script>

<style scoped>
.card { border: 1px solid #e2e8f0; border-radius: 16px; background: #fff; padding: 20px; box-shadow: 0 2px 6px rgb(15 23 42 / 0.06); }
.h2 { font-size: 1.125rem; font-weight: 700; line-height: 1.35; letter-spacing: -0.01em; color: #0f172a; }
.label { display: block; font-size: 0.875rem; font-weight: 600; color: #0f172a; }
.input { margin-top: 4px; display: block; width: 100%; min-height: 48px; border: 1px solid #94a3b8; border-radius: 12px; padding: 0 14px; font-size: 16px; color: #0f172a; background: #fff; }
.btn-main, .btn-file { display: inline-flex; min-height: 48px; align-items: center; justify-content: center; border-radius: 12px; padding: 0 18px; font-weight: 600; cursor: pointer; }
.btn-main { background: #c2410c; color: #fff; }
.btn-main:hover { background: #9a3412; }
.btn-main:disabled { opacity: 0.6; cursor: default; }
.btn-file { border: 1px solid #0f172a; color: #0f172a; background: #fff; }
.btn-file:hover { background: #f1f5f9; }
.input:focus-visible, .btn-main:focus-visible, .btn-file:focus-within { outline: 3px solid #1e3a8a; outline-offset: 2px; }
.note { border-radius: 12px; background: #eff3f9; padding: 10px 14px; color: #0f172a; }
</style>
