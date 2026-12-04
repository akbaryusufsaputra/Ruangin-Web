<template>
  <ResourceIndex
    ref="index"
    :breadcrumbs="breadcrumbs"
    title="Upgrade Requests"
    subtitle="Permintaan upgrade paket dari aplikasi & konfirmasi WhatsApp"
    noun="Request"
    permission="module.upgrade-requests"
    :table-route="route('admin.upgrade-requests.table')"
    :query="query"
    :create-route="route('admin.upgrade-requests.create')"
    :columns="columns"
  >
    <template #filters>
      <select v-model="query['filters[status]']" class="admin-input w-auto" @change="index.reload(true)">
        <option value="">Semua status</option>
        <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
      </select>
    </template>
    <template #cell.user="{ row }">
      <div class="text-left">
        <p class="font-semibold text-ink-strong">{{ row.user?.name }}</p>
        <p class="text-xs text-ink-muted">{{ row.user?.email }}</p>
      </div>
    </template>
    <template #cell.requested="{ row }">
      <span class="badge badge-primary">{{ row.requested_package?.name }}</span>
      <p class="text-xs text-ink-muted mt-1">Rp{{ formatMoney(row.requested_package?.price_idr ?? 0) }}</p>
    </template>
    <template #cell.status="{ value }">
      <span class="badge" :class="{ pending: 'badge-warning', approved: 'badge-success', rejected: 'badge-danger' }[value]">{{ statusLabel(value) }}</span>
    </template>

    <template #row-actions="{ row }">
      <template v-if="row.status === 'pending' && can('module.upgrade-requests.approve')">
        <button type="button" class="btn-icon text-accent" title="Approve & Aktifkan" @click="openApprove(row)">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7" /></svg>
        </button>
        <button type="button" class="btn-icon btn-icon--danger text-danger" title="Tolak" @click="openReject(row)">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6L6 18M6 6l12 12" /></svg>
        </button>
      </template>
      <a v-if="row.user?.phone" :href="waLink(row)" target="_blank" rel="noopener" class="btn-icon text-accent" title="Chat WhatsApp">
        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-12.3 7.4L3 21l2.1-5.6A8.4 8.4 0 1 1 21 11.5z" /></svg>
      </a>
    </template>

    <DialogModal :show="approve.show" max-width="2xl" @close="approve.show = false">
      <form class="p-8 space-y-5" @submit.prevent="submitApprove">
        <div>
          <h3 class="font-nav text-lg font-semibold text-ink-strong">Approve & Aktifkan — {{ approve.row?.user?.name }}</h3>
          <p class="text-sm text-ink-muted">Paket {{ approve.row?.requested_package?.name }} langsung aktif dan user menerima email konfirmasi.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <Field v-model="approveForm.amount_paid_idr" name="amount_paid_idr" label="Nominal Dibayar (Rp)" type="number" min="0" :form="approveForm" required />
          <Field v-model="approveForm.payment_method" name="payment_method" label="Metode Pembayaran" type="select" :options="paymentMethods" :placeholder="null" :form="approveForm" required />
          <Field v-model="approveForm.custom_expires_at" name="custom_expires_at" label="Tanggal Berakhir Kustom" type="datetime-local" hint="Kosongkan agar dihitung otomatis." :form="approveForm" wide />
          <Field v-model="approveForm.admin_note" name="admin_note" label="Catatan Admin" type="textarea" :rows="2" :form="approveForm" wide />
        </div>
        <div class="flex justify-end gap-3">
          <button type="button" class="btn-secondary" @click="approve.show = false">Batal</button>
          <button type="submit" class="btn-primary" :disabled="approveForm.processing">Approve</button>
        </div>
      </form>
    </DialogModal>

    <DialogModal :show="reject.show" @close="reject.show = false">
      <form class="p-8 space-y-5" @submit.prevent="submitReject">
        <h3 class="font-nav text-lg font-semibold text-ink-strong">Tolak Request — {{ reject.row?.user?.name }}</h3>
        <Field v-model="rejectForm.admin_note" name="admin_note" label="Alasan Penolakan" type="textarea" :rows="3" :form="rejectForm" required />
        <div class="flex justify-end gap-3">
          <button type="button" class="btn-secondary" @click="reject.show = false">Batal</button>
          <button type="submit" class="btn-danger" :disabled="rejectForm.processing">Tolak</button>
        </div>
      </form>
    </DialogModal>
  </ResourceIndex>
</template>

<script setup>
import { reactive, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import ResourceIndex from "@/Components/Admin/ResourceIndex.vue";
import DialogModal from "@/Components/Modal/DialogModal.vue";
import Field from "@/Components/Admin/Field.vue";
import { formatDateTime, formatMoney, hasAccess } from "@/mixins";

const props = defineProps({ breadcrumbs: Array, statuses: Array });

const page = usePage();
const can = (p) => hasAccess(p, page.props.currentUser.role.permissions);
const index = ref(null);
const query = reactive({ "filters[status]": "" });
const statusLabel = (v) => props.statuses.find((s) => s.value === v)?.label ?? v;

const columns = [
  { uniqid: "created_at", label: "Waktu Request", field: (row) => formatDateTime(row.created_at) },
  { uniqid: "user", label: "Pengguna", field: "user" },
  { uniqid: "current", label: "Paket Lama", field: (row) => row.current_package?.name ?? "-" },
  { uniqid: "requested", label: "Paket Diminta", field: "requested_package" },
  { uniqid: "status", label: "Status", field: "status" },
  { uniqid: "user_note", label: "Catatan User", field: (row) => row.user_note ?? "-" },
  { uniqid: "processor", label: "Diproses Oleh", field: (row) => row.processor?.name ?? "-" },
];

const paymentMethods = [
  { value: "manual_wa", label: "Konfirmasi WhatsApp Manual" },
  { value: "transfer_bank", label: "Transfer Bank / QRIS Manual" },
  { value: "promo_admin", label: "Complimentary / Tim Internal" },
];

function waLink(row) {
  let digits = String(row.user.phone).replace(/\D+/g, "");
  if (digits.startsWith("0")) digits = "62" + digits.slice(1);
  const msg = `Halo ${row.user.name}, kami menerima request upgrade Anda ke *${row.requested_package?.name ?? "Pro"}*.`;
  return `https://wa.me/${digits}?text=${encodeURIComponent(msg)}`;
}

const done = (state) => ({
  preserveScroll: true,
  onSuccess: () => {
    state.show = false;
    index.value.reload();
  },
});

const approve = reactive({ show: false, row: null });
const approveForm = useForm({ amount_paid_idr: 0, payment_method: "manual_wa", custom_expires_at: "", admin_note: "" });
function openApprove(row) {
  approveForm.reset();
  approveForm.clearErrors();
  approveForm.amount_paid_idr = row.requested_package?.price_idr ?? 0;
  approve.row = row;
  approve.show = true;
}
function submitApprove() {
  approveForm.post(route("admin.upgrade-requests.approve", { upgradeRequest: approve.row.id }), done(approve));
}

const reject = reactive({ show: false, row: null });
const rejectForm = useForm({ admin_note: "" });
function openReject(row) {
  rejectForm.reset();
  rejectForm.clearErrors();
  reject.row = row;
  reject.show = true;
}
function submitReject() {
  rejectForm.post(route("admin.upgrade-requests.reject", { upgradeRequest: reject.row.id }), done(reject));
}
</script>
