<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    :title="kind.title"
    :subtitle="kind.withRoles ? 'Akun tim yang dapat login ke panel admin' : 'Pengguna yang mendaftar dari aplikasi Mobile'"
    noun="User"
    :permission="kind.permission"
    :table-route="route(`admin.${kind.prefix}.table`)"
    :query="query"
    :create-route="route(`admin.${kind.prefix}.create`)"
    :edit-route="(row) => route(`admin.${kind.prefix}.edit`, { user: row.id })"
    :destroy-route="(row) => route(`admin.${kind.prefix}.destroy`, { user: row.id })"
    :row-deletable="(row) => row.id !== me.id"
    :columns="columns"
  >
    <template #header-actions>
      <button v-if="can('module.packages.run-expire')" type="button" class="btn-secondary" :disabled="cron.processing" @click="cron.post(route('admin.packages.run-expire'), { preserveScroll: true })">
        Jalankan Cron Expire
      </button>
    </template>

    <template #filters>
      <div class="flex flex-wrap gap-2">
        <select v-model="query['filters[package_id]']" class="admin-input w-auto" @change="index.reload(true)">
          <option value="">Semua paket</option>
          <option v-for="p in packages" :key="p.value" :value="p.value">{{ p.label }}</option>
        </select>
        <select v-model="query['filters[is_active]']" class="admin-input w-auto" @change="index.reload(true)">
          <option value="">Semua status</option>
          <option value="1">Aktif</option>
          <option value="0">Nonaktif</option>
        </select>
      </div>
    </template>

    <template #cell.name="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">
          <Link v-if="!kind.withRoles" :href="route('admin.mobile-users.show', { user: row.id })" class="hover:underline">{{ row.name }}</Link>
          <template v-else>{{ row.name }}</template>
        </p>
        <p class="text-xs text-ink-muted">{{ row.email }}</p>
      </div>
    </template>
    <template #cell.login_method="{ row }">
      <span
        class="badge"
        :class="row.google_id ? 'badge-primary' : 'badge-neutral'"
        :title="row.google_id ? 'Akun terhubung ke Google (bisa juga login email jika pernah daftar manual)' : 'Daftar & login manual dengan email + password'"
      >{{ row.google_id ? "Google" : "Email" }}</span>
    </template>
    <template #cell.roles="{ row }">
      <div class="flex flex-wrap gap-1 justify-center">
        <span v-for="r in row.roles" :key="r.id" class="badge" :class="r.slug === 'super-admin' ? 'badge-danger' : 'badge-primary'">{{ r.name }}</span>
      </div>
    </template>
    <template #cell.package="{ row }">
      <span class="badge" :class="packageBadge(row).cls">{{ packageBadge(row).text }}</span>
      <span v-if="isFounder(row)" class="badge badge-warning ml-1" title="Pemilik Lifetime Founder (Bantuan Prioritas)">Founder</span>
    </template>
    <template #cell.is_active="{ row }">
      <span class="badge" :class="row.is_active ? 'badge-state-on' : 'badge-state-off'">{{ row.is_active ? "Aktif" : "Nonaktif" }}</span>
    </template>

    <template #row-actions="{ row }">
      <button v-if="can('module.packages.assign')" type="button" class="btn-icon text-primary" title="Ubah Paket (WA)" @click="openAssign(row)">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l2.5 5 5.5.8-4 3.9.9 5.5L12 15.6 7.1 18.2 8 12.7 4 8.8 9.5 8z" /></svg>
      </button>
      <a v-if="row.phone" :href="waLink(row)" target="_blank" rel="noopener" class="btn-icon text-accent" title="Chat WhatsApp">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-12.3 7.4L3 21l2.1-5.6A8.4 8.4 0 1 1 21 11.5z" /></svg>
      </a>
      <button v-if="can(`${kind.permission}.edit`) && row.id !== me.id" type="button" class="btn-icon" :class="row.is_active ? 'btn-icon--danger text-danger' : 'text-accent'" :title="row.is_active ? 'Nonaktifkan' : 'Aktifkan'" @click="confirmToggle(row)">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9" /><path v-if="row.is_active" d="M5.6 5.6l12.8 12.8" /><path v-else d="M8 12l3 3 5-6" /></svg>
      </button>
    </template>

    <DialogModal :show="assign.show" max-width="2xl" @close="assign.show = false">
      <form class="p-8 space-y-5" @submit.prevent="submitAssign">
        <div>
          <h3 class="font-nav text-lg font-semibold text-ink-strong">Ubah Paket Langganan — {{ assign.user?.name }}</h3>
          <p class="text-sm text-ink-muted">Gunakan setelah user request & konfirmasi pembayaran manual via WhatsApp.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <Field v-model="assignForm.package_id" name="package_id" label="Paket Baru" type="select" :options="packages" :form="assignForm" wide required />
          <Field v-model="assignForm.payment_method" name="payment_method" label="Metode Pembayaran / Aktivasi" type="select" :options="paymentMethods" :placeholder="null" :form="assignForm" required />
          <Field v-model="assignForm.amount_paid_idr" name="amount_paid_idr" label="Nominal Dibayar (Rp)" type="number" min="0" :form="assignForm" required />
          <Field v-model="assignForm.custom_expires_at" name="custom_expires_at" label="Tanggal Berakhir Kustom" type="datetime-local" hint="Kosongkan agar dihitung otomatis sesuai durasi paket." :form="assignForm" wide />
          <Field v-model="assignForm.notes" name="notes" label="Catatan Konfirmasi WA / Bukti Pembayaran" type="textarea" :rows="2" :form="assignForm" wide />
        </div>
        <div class="flex justify-end gap-3">
          <button type="button" class="btn-secondary" @click="assign.show = false">Batal</button>
          <button type="submit" class="btn-primary" :disabled="assignForm.processing">Simpan Paket</button>
        </div>
      </form>
    </DialogModal>

    <DialogModal :show="toggle.show" @close="toggle.show = false">
      <div class="flex flex-col space-y-4 p-10 items-center text-center">
        <p class="md:text-lg">
          {{ toggle.user?.is_active ? `Nonaktifkan akun ${toggle.user?.name}? Seluruh sesi web & token API akan langsung dicabut.` : `Aktifkan kembali akun ${toggle.user?.name}?` }}
        </p>
        <div class="flex justify-center gap-4 pt-4">
          <button type="button" class="btn-secondary" @click="toggle.show = false">Batal</button>
          <button type="button" :class="toggle.user?.is_active ? 'btn-danger' : 'btn-primary'" :disabled="toggleForm.processing" @click="submitToggle">Ya, lanjutkan</button>
        </div>
      </div>
    </DialogModal>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref, watch } from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";
import Field from "@/Components/Admin/Field.vue";
import { formatDate, formatDateTime, hasAccess } from "@/mixins";
import { waLink, packageBadge, isFounder } from "@/Pages/Admin/User/helpers";

const props = defineProps({ breadcrumbs: Array, kind: Object, packages: Array });

const page = usePage();
const me = page.props.currentUser;
const can = (p) => hasAccess(p, page.props.currentUser.role.permissions);
const index = ref(null);
const query = reactive({ "filters[package_id]": "", "filters[is_active]": "" });

const columns = [
  { uniqid: "name", label: "Nama", field: "name", sortable: true },
  ...(props.kind.withRoles ? [] : [{ uniqid: "login_method", label: "Cara Login", field: (row) => (row.google_id ? "Google" : "Email") }]),
  { uniqid: "phone", label: "No. WA", field: (row) => row.phone ?? "-" },
  ...(props.kind.withRoles ? [{ uniqid: "roles", label: "Role", field: "roles" }] : [{ uniqid: "projects_count", label: "Proyek Sync", field: "projects_count" }]),
  { uniqid: "package", label: "Paket Mobile", field: "package" },
  { uniqid: "expires", label: "Masa Aktif", field: (row) => (!row.package?.is_pro ? "Free" : row.package_expires_at ? formatDate(row.package_expires_at) : "Selamanya") },
  { uniqid: "is_active", label: "Status", field: "is_active" },
  props.kind.withRoles
    ? { uniqid: "last_login_at", label: "Login Terakhir", field: (row) => (row.last_login_at ? formatDateTime(row.last_login_at) : "Belum pernah") }
    : { uniqid: "created_at", label: "Mendaftar", field: (row) => formatDate(row.created_at) },
];

const paymentMethods = [
  { value: "manual_wa", label: "Konfirmasi WhatsApp Manual" },
  { value: "transfer_bank", label: "Transfer Bank / QRIS Manual" },
  { value: "promo_admin", label: "Complimentary / Tim Internal" },
];

/* Run-expire cron, assign-package and toggle all reload the table on success. */
const refresh = { preserveScroll: true, onSuccess: () => index.value.reload() };
const cron = useForm({});

const assign = reactive({ show: false, user: null });
const assignForm = useForm({ package_id: null, payment_method: "manual_wa", amount_paid_idr: 0, custom_expires_at: "", notes: "" });
watch(() => assignForm.package_id, (id) => {
  const pkg = props.packages.find((p) => p.value === id);
  if (pkg) assignForm.amount_paid_idr = pkg.price_idr ?? 0;
});

function openAssign(row) {
  assignForm.reset();
  assignForm.clearErrors();
  assignForm.package_id = row.package_id;
  assign.user = row;
  assign.show = true;
}

function submitAssign() {
  assignForm.post(route(`admin.${props.kind.prefix}.assign-package`, { user: assign.user.id }), {
    ...refresh,
    onSuccess: () => {
      assign.show = false;
      index.value.reload();
    },
  });
}

const toggle = reactive({ show: false, user: null });
const toggleForm = useForm({});
function confirmToggle(row) {
  toggle.user = row;
  toggle.show = true;
}
function submitToggle() {
  toggleForm.post(route(`admin.${props.kind.prefix}.toggle-active`, { user: toggle.user.id }), {
    ...refresh,
    onSuccess: () => {
      toggle.show = false;
      index.value.reload();
    },
  });
}
</script>
