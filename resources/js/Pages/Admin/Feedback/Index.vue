<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    :title="tickets ? 'Tiket Pribadi' : 'Masukan & Lapor Bug'"
    :subtitle="tickets ? 'Pertanyaan pribadi dari pengguna. Hanya pengirim dan admin yang bisa membaca.' : 'Ide fitur, laporan bug, dan saran dari pengguna aplikasi mobile'"
    :noun="tickets ? 'Tiket' : 'Masukan'"
    permission="module.feedback"
    :table-route="route(tickets ? 'admin.tickets.table' : 'admin.feedback.table')"
    :query="query"
    :destroy-route="(row) => route('admin.feedback.destroy', { feedback: row.id })"
    :columns="columns"
  >
    <template #before-table>
      <div class="grid gap-4 grid-cols-2 mb-5" :class="tickets ? 'lg:grid-cols-4' : 'lg:grid-cols-5'">
        <button
          v-for="s in summary"
          :key="s.code"
          type="button"
          class="stat-card text-left transition"
          :class="query['filters[status]'] === s.code ? 'ring-2 ring-primary' : ''"
          @click="filterStatus(s.code)"
        >
          <span class="stat-card__label">{{ s.label }}</span>
          <p class="stat-card__value">{{ s.total }}</p>
          <p class="text-sm text-ink-muted">{{ tickets ? "tiket" : "masukan" }}</p>
        </button>
        <button
          v-if="!tickets"
          type="button"
          class="stat-card text-left transition"
          :class="query.reported ? 'ring-2 ring-primary' : ''"
          @click="toggleReported"
        >
          <span class="stat-card__label">Dilaporkan</span>
          <p class="stat-card__value" :class="reportedCount ? 'text-danger' : ''">{{ reportedCount }}</p>
          <p class="text-sm text-ink-muted">perlu ditinjau</p>
        </button>
      </div>
    </template>

    <template #filters>
      <select v-model="query['filters[status]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
      </select>
      <select v-if="!tickets" v-model="query['filters[category]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua topik</option>
        <option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option>
      </select>
      <select v-model="query['filters[priority]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua prioritas</option>
        <option v-for="p in priorities" :key="p.value" :value="p.value">{{ p.label }}</option>
      </select>
      <select v-model="query['filters[assigned_to]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua PIC</option>
        <option v-for="a in admins" :key="a.value" :value="a.value">{{ a.label }}</option>
      </select>
      <select v-if="!tickets" v-model="query['filters[is_hidden]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua visibilitas</option>
        <option value="0">Tampil di aplikasi</option>
        <option value="1">Disembunyikan</option>
      </select>
      <select v-if="!tickets" v-model="query.reported" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua laporan</option>
        <option value="1">Dilaporkan pengguna</option>
      </select>
      <select v-model="query.founder" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua pengirim</option>
        <option value="1">Founder saja ({{ founderCount }})</option>
      </select>
    </template>

    <template #cell.title="{ row }">
      <div class="text-left min-w-[14rem] max-w-md">
        <Link :href="route('admin.feedback.show', { feedback: row.id })" class="font-semibold text-ink-strong hover:text-primary">{{ row.title }}</Link>
        <p class="text-xs text-ink-muted line-clamp-2">{{ row.description }}</p>
        <div class="flex flex-wrap gap-1 mt-1">
          <span v-if="!tickets" class="badge badge-info">{{ label(categories, row.category) }}</span>
          <span v-if="row.priority !== 'normal'" class="badge" :class="row.priority === 'high' ? 'badge-danger' : 'badge-neutral'">Prioritas {{ label(priorities, row.priority) }}</span>
          <span v-if="row.assignee" class="badge badge-neutral">PIC: {{ row.assignee.name }}</span>
          <span v-if="row.is_hidden" class="badge badge-neutral">Disembunyikan</span>
          <span v-if="row.open_reports_count" class="badge badge-danger">{{ row.open_reports_count }} laporan</span>
          <span v-if="row.attachments?.length" class="badge badge-neutral">{{ row.attachments.length }} screenshot</span>
        </div>
      </div>
    </template>
    <template #cell.user="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">
          <Link v-if="canOpenUser(row.user)" :href="route('admin.mobile-users.show', { user: row.user.id })" class="hover:underline">{{ row.user.name }}</Link>
          <template v-else>{{ row.user?.name ?? "-" }}</template>
          <span v-if="isFounder(row.user)" class="badge badge-warning ml-1" title="Pemilik Lifetime Founder (Bantuan Prioritas)">Founder</span>
        </p>
        <p class="text-xs text-ink-muted">{{ row.user?.email }}</p>
        <p v-if="row.reporter_role" class="text-xs text-ink-muted">{{ label(reporterRoles, row.reporter_role) }}</p>
      </div>
    </template>
    <template #cell.engagement="{ row }">
      <div class="tnum whitespace-nowrap text-sm">
        <span v-if="!tickets" class="mr-3" title="Upvote">▲ {{ row.upvotes_count }}</span>
        <span title="Komentar">💬 {{ row.comments_count }}</span>
      </div>
    </template>
    <template #cell.status="{ value }">
      <span class="badge" :class="STATUS_BADGE[value]">{{ label(statuses, value) }}</span>
    </template>

    <template #row-actions="{ row }">
      <Link :href="route('admin.feedback.show', { feedback: row.id })" title="Detail & Balas" class="btn-icon text-primary">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" /></svg>
      </Link>
    </template>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import { formatDateTime, hasAccess } from "@/mixins";
import { isFounder } from "@/Pages/Admin/User/helpers";

const page = usePage();
const canOpenUser = (user) => user && !user.deleted_at && hasAccess("module.mobile-users.index", page.props.currentUser.role.permissions);

const props = defineProps({ tickets: Boolean, breadcrumbs: Array, statuses: Array, categories: Array, reporterRoles: Array, priorities: Array, admins: Array, summary: Array, reportedCount: Number, founderCount: Number });

const STATUS_BADGE = { new: "badge-warning", reviewing: "badge-info", in_progress: "badge-indigo", done: "badge-success" };

const index = ref(null);
const query = reactive({ "filters[status]": "", "filters[category]": "", "filters[is_hidden]": "", "filters[priority]": "", "filters[assigned_to]": "", reported: "", founder: "" });
const label = (options, value) => options.find((o) => o.value === value)?.label ?? value ?? "-";

function filterStatus(code) {
  query["filters[status]"] = query["filters[status]"] === code ? "" : code;
  index.value.reload(true);
}

function toggleReported() {
  query.reported = query.reported ? "" : "1";
  index.value.reload(true);
}

const columns = [
  { uniqid: "title", label: props.tickets ? "Tiket" : "Masukan", field: "title" },
  { uniqid: "user", label: "Pengirim", field: "user" },
  { uniqid: "engagement", label: props.tickets ? "Komentar" : "Up · Komentar", field: props.tickets ? "comments_count" : "upvotes_count" },
  { uniqid: "status", label: "Status", field: "status" },
  { uniqid: "created_at", label: "Dikirim", field: (row) => formatDateTime(row.created_at, true) },
];
</script>
