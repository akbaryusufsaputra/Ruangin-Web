<template>
  <FormPage
    :breadcrumbs="breadcrumbs"
    :title="record ? 'Edit Pengumuman' : 'Buat Pengumuman'"
    subtitle="Tampil untuk semua pengguna aplikasi, sekali per HP"
    :back-route="route('admin.announcements.index')"
    :form="form"
    @submit="submit"
  >
    <p v-if="!pushReady" class="notice text-sm text-ink-strong">
      Notifikasi HP belum bisa dikirim karena Firebase belum dipasang di server. Pop up di aplikasi tetap jalan.
    </p>
    <p v-if="record?.push_error" class="notice stat-card--danger text-sm text-ink-strong">
      Notifikasi HP gagal dikirim: {{ record.push_error }} Simpan lagi untuk mencoba ulang.
    </p>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.title" name="title" label="Judul" hint="Paling pas di bawah 50 huruf supaya tidak terpotong di notifikasi." :form="form" wide required />
      <Field v-model="form.body" name="body" label="Isi" type="textarea" :rows="5" :form="form" wide required />
      <Field v-model="form.popup" name="popup" label="Pop up di aplikasi" type="switch" on-label="Muncul di tengah layar saat aplikasi dibuka" off-label="Hanya kartu di Beranda" :form="form" />
      <Field v-model="form.push" name="push" label="Notifikasi HP (bunyi)" type="switch" :on-label="pushSent ? 'Sudah dikirim. Untuk mengirim lagi, buat pengumuman baru.' : 'Dikirim ke semua HP'" off-label="Tidak dikirim" :disabled="pushSent" :form="form" />
      <Field v-model="form.lang" name="lang" label="Penerima" type="select" :options="langOptions" placeholder="Semua pengguna" :form="form" />
      <Field v-model="form.status" name="status" label="Status" type="select" :options="statuses" :placeholder="null" hint="Selesai = tidak tampil lagi di aplikasi." :form="form" required />
      <Field v-model="form.publish_at" name="publish_at" label="Jadwal tayang" type="datetime-local" hint="Kosongkan untuk tayang sekarang. Memakai jam komputer ini." :form="form" />
    </div>

    <div v-if="pushReady" class="flex flex-wrap items-center gap-3 border-t border-hairline pt-5">
      <button type="button" class="btn-secondary" :disabled="form.processing || !form.title || !form.body" @click="sendTest">Kirim tes</button>
      <p class="text-sm text-ink-muted">Hanya ke HP yang memakai SketYuk! Dev, bukan ke pengguna.</p>
    </div>

    <template #after>
      <DialogModal :show="confirming" @close="confirming = false">
        <div class="p-6 sm:p-8" role="alertdialog" aria-labelledby="confirm-title">
          <h2 id="confirm-title" class="text-lg font-semibold text-ink-strong">
            {{ scheduled ? "Jadwalkan notifikasi ke semua HP?" : "Kirim notifikasi ke semua HP sekarang?" }}
          </h2>
          <p class="mt-2 text-sm text-ink-muted">Notifikasi yang sudah terkirim tidak bisa ditarik kembali.</p>
          <div class="mt-4 rounded-xl border border-hairline p-4">
            <p class="font-semibold text-ink-strong break-words">{{ form.title }}</p>
            <p class="mt-1 text-sm text-ink-muted whitespace-pre-line break-words line-clamp-6">{{ form.body }}</p>
          </div>
          <div class="mt-6 flex justify-end gap-3">
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="confirming = false">Batal</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">{{ scheduled ? "Jadwalkan" : "Kirim" }}</button>
          </div>
        </div>
      </DialogModal>
    </template>
  </FormPage>
</template>

<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";

const props = defineProps({ breadcrumbs: Array, record: Object, statuses: Array, langs: Array, pushReady: Boolean });

const r = props.record ?? {};
const pushSent = Boolean(r.push_sent_at);
const langOptions = props.langs.map((l) => ({ value: l.value, label: `Hanya yang memakai bahasa ${l.label}` }));

/* The server keeps UTC; the field shows and takes the time of this computer. */
function toLocalInput(value) {
  if (!value) return "";
  const d = new Date(value);
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

const form = useForm({
  title: r.title ?? "",
  body: r.body ?? "",
  lang: r.lang ?? "",
  status: r.status ?? "published",
  popup: r.popup ?? true,
  push: r.push ?? props.pushReady,
  publish_at: toLocalInput(r.publish_at),
});
form.transform((data) => ({ ...data, publish_at: data.publish_at ? new Date(data.publish_at).toISOString() : null }));

const confirming = ref(false);
const scheduled = computed(() => Boolean(form.publish_at) && new Date(form.publish_at) > new Date());

/* A notification to everyone cannot be undone, so it asks first. */
function submit() {
  if (form.push && !pushSent && form.status === "published") confirming.value = true;
  else save();
}

function save() {
  const options = { onFinish: () => (confirming.value = false) };
  props.record ? form.put(route("admin.announcements.update", { announcement: props.record.id }), options) : form.post(route("admin.announcements.store"), options);
}

function sendTest() {
  form.post(route("admin.announcements.test"), { preserveScroll: true, preserveState: true });
}
</script>
