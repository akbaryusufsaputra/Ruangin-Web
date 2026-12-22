<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="record ? 'Edit Konten' : 'Tambah Konten'" subtitle="Konten yang tampil di aplikasi mobile" :back-route="route('admin.content-items.index')" :form="form" @submit="submit">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.content_type" name="content_type" label="Tipe Konten" type="select" :options="types" :placeholder="null" :form="form" required />
      <Field v-model="form.status" name="status" label="Status" type="select" :options="statuses" :placeholder="null" :form="form" required />
      <Field v-model="form.category" name="category" label="Kategori FAQ" placeholder="Contoh: Akun &amp; Backup. Kosong = Umum" :form="form" />
      <Field v-model="form.lang" name="lang" label="Bahasa" type="select" :options="langs" placeholder="Semua bahasa" :form="form" />
      <Field v-model="form.title" name="title" label="Judul" :form="form" wide required />
      <Field v-model="form.body" name="body" label="Isi" type="textarea" :rows="6" :form="form" wide />
      <Field v-model="form.publish_at" name="publish_at" label="Waktu Terbit" type="datetime-local" :form="form" />
      <Field v-model="form.sort_order" name="sort_order" label="Urutan" type="number" :form="form" required />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";

const props = defineProps({ breadcrumbs: Array, record: Object, types: Array, statuses: Array, langs: Array });

const r = props.record ?? {};
const nowLocal = () => {
  const d = new Date();
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
};
const form = useForm({
  content_type: r.content_type ?? "faq",
  status: r.status ?? "published",
  category: r.category ?? "",
  lang: r.lang ?? "",
  title: r.title ?? "",
  body: r.body ?? "",
  publish_at: r.publish_at ? String(r.publish_at).replace(" ", "T").slice(0, 16) : props.record ? "" : nowLocal(),
  sort_order: r.sort_order ?? 0,
});

function submit() {
  props.record ? form.put(route("admin.content-items.update", { contentItem: props.record.id })) : form.post(route("admin.content-items.store"));
}
</script>
