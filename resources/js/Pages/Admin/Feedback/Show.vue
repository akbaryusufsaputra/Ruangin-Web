<template>
  <Head :title="feedback.title" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">{{ feedback.title }}</h1>
          <p class="page-header__subtitle">
            {{ label(categories, feedback.category) }} · dari {{ feedback.user?.name ?? "Pengguna terhapus" }} · {{ formatDateTime(feedback.created_at, true) }}
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <span class="badge" :class="STATUS_BADGE[feedback.status]">{{ label(statuses, feedback.status) }}</span>
          <span v-if="feedback.is_hidden" class="badge badge-neutral">Disembunyikan dari aplikasi</span>
        </div>
      </header>
    </template>

    <div class="grid gap-6 lg:grid-cols-3">
      <div class="lg:col-span-2 space-y-6">
        <section class="admin-card space-y-4">
          <p class="whitespace-pre-line text-ink-strong">{{ feedback.description }}</p>
          <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 border-t border-hairline">
            <div v-for="item in items" :key="item.label">
              <dt class="admin-label">{{ item.label }}</dt>
              <dd class="text-ink-strong break-all">{{ item.value || "-" }}</dd>
            </div>
          </dl>
        </section>

        <section class="admin-card space-y-4">
          <h2 class="font-semibold text-ink-strong">Komentar ({{ comments.length }})</h2>
          <p v-if="!comments.length" class="text-sm text-ink-muted">Belum ada komentar.</p>
          <article
            v-for="c in comments"
            :key="c.id"
            class="rounded-lg border p-3"
            :class="[c.is_staff ? 'border-primary-tint bg-primary-wash' : 'border-hairline', c.is_hidden ? 'opacity-50' : '']"
          >
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="text-sm font-semibold text-ink-strong">
                  {{ c.author }}
                  <span v-if="c.is_staff" class="badge badge-primary ml-1">Tim</span>
                  <span v-if="c.is_hidden" class="badge badge-neutral ml-1">Disembunyikan</span>
                </p>
                <p class="text-xs text-ink-muted">
                  {{ formatDateTime(c.created_at, true) }}
                  <template v-if="c.admin"> · dibalas oleh {{ c.admin }}</template>
                  <template v-else-if="c.email"> · {{ c.email }}</template>
                </p>
              </div>
              <button v-if="canEdit" type="button" class="btn-secondary shrink-0 !px-3 !py-1 text-xs" @click="toggleComment(c)">
                {{ c.is_hidden ? "Tampilkan" : "Sembunyikan" }}
              </button>
            </div>
            <p class="mt-2 whitespace-pre-line text-sm text-ink-strong">{{ c.body }}</p>
          </article>

          <form v-if="canEdit" class="space-y-2 pt-4 border-t border-hairline" @submit.prevent="reply">
            <label class="admin-label" for="reply">Balas sebagai Tim Ruangin</label>
            <textarea id="reply" v-model="replyForm.body" rows="3" maxlength="1000" class="admin-input w-full" placeholder="Tulis tanggapan untuk pengguna..." />
            <p v-if="replyForm.errors.body" class="text-sm text-danger">{{ replyForm.errors.body }}</p>
            <div class="flex justify-end">
              <button type="submit" class="btn-primary" :disabled="replyForm.processing || !replyForm.body.trim()">Kirim Balasan</button>
            </div>
          </form>
        </section>
      </div>

      <aside class="space-y-6">
        <section class="admin-card space-y-3">
          <h2 class="font-semibold text-ink-strong">Status</h2>
          <form class="space-y-3" @submit.prevent="statusForm.put(route('admin.feedback.status', { feedback: feedback.id }), { preserveScroll: true })">
            <select v-model="statusForm.status" class="admin-input w-full" :disabled="!canEdit">
              <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
            <p v-if="feedback.status_changed_at" class="text-xs text-ink-muted">Terakhir diubah {{ formatDateTime(feedback.status_changed_at, true) }}</p>
            <button v-if="canEdit" type="submit" class="btn-primary w-full" :disabled="statusForm.processing || statusForm.status === feedback.status">Simpan Status</button>
          </form>
        </section>

        <section class="admin-card space-y-3">
          <h2 class="font-semibold text-ink-strong">Interaksi</h2>
          <p class="text-sm text-ink-muted"><span class="font-semibold text-ink-strong">{{ feedback.upvotes_count }}</span> upvote · <span class="font-semibold text-ink-strong">{{ feedback.comments_count }}</span> komentar tampil</p>
        </section>

        <section v-if="canEdit || canDelete" class="admin-card space-y-3">
          <h2 class="font-semibold text-ink-strong">Moderasi</h2>
          <button v-if="canEdit" type="button" class="btn-secondary w-full" @click="toggleFeedback">
            {{ feedback.is_hidden ? "Tampilkan lagi di aplikasi" : "Sembunyikan dari aplikasi" }}
          </button>
          <p class="text-xs text-ink-muted">Masukan yang disembunyikan tidak terlihat oleh pengguna lain, tetapi pengirimnya masih bisa melihatnya.</p>
          <button v-if="canDelete" type="button" class="btn-danger w-full" @click="destroy">Hapus Masukan</button>
        </section>

        <Link :href="route('admin.feedback.index')" class="btn-secondary w-full">Kembali</Link>
      </aside>
    </div>
  </admin-layout>
</template>

<script setup>
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import { formatDateTime, hasAccess } from "@/mixins";

const props = defineProps({
  breadcrumbs: Array,
  feedback: Object,
  comments: Array,
  statuses: Array,
  categories: Array,
  reporterRoles: Array,
});

const STATUS_BADGE = { new: "badge-warning", reviewing: "badge-info", in_progress: "badge-indigo", done: "badge-success" };
const label = (options, value) => options.find((o) => o.value === value)?.label ?? value ?? "-";

const page = usePage();
const permissions = page.props.currentUser.role.permissions;
const canEdit = hasAccess("module.feedback.edit", permissions);
const canDelete = hasAccess("module.feedback.delete", permissions);

const f = props.feedback;
const items = [
  { label: "Topik", value: label(props.categories, f.category) },
  { label: "Peran Pengirim", value: f.reporter_role ? label(props.reporterRoles, f.reporter_role) : null },
  { label: "Email Pengirim", value: f.user?.email },
  { label: "Versi Aplikasi", value: f.app_version },
  { label: "Platform", value: f.platform },
  { label: "Perangkat", value: f.device_model },
];

const statusForm = useForm({ status: f.status });
const replyForm = useForm({ body: "" });
const id = { feedback: f.id };

function reply() {
  replyForm.post(route("admin.feedback.comments.store", id), { preserveScroll: true, onSuccess: () => replyForm.reset() });
}

function toggleComment(c) {
  router.post(route("admin.feedback.comments.toggle-hidden", { ...id, comment: c.id }), {}, { preserveScroll: true });
}

function toggleFeedback() {
  router.post(route("admin.feedback.toggle-hidden", id), {}, { preserveScroll: true });
}

function destroy() {
  if (confirm(`Hapus masukan "${f.title}"? Komentar dan upvote ikut hilang dari aplikasi.`)) {
    router.delete(route("admin.feedback.destroy", id));
  }
}
</script>
