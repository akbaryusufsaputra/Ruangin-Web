<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="`${user ? 'Edit' : 'Tambah'} ${kind.title}`" subtitle="Identitas akun, paket langganan mobile, dan status" :back-route="route(`admin.${kind.prefix}.index`)" :form="form" @submit="submit">
    <section class="space-y-4">
      <h2 class="font-nav font-semibold text-ink-strong">Informasi Akun</h2>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <Field v-model="form.name" name="name" label="Nama Lengkap" :form="form" required />
        <Field v-model="form.email" name="email" label="Alamat Email" type="email" :form="form" required />
        <Field v-model="form.phone" name="phone" label="No. WhatsApp" placeholder="Contoh: 081234567890" :form="form" />
        <Field v-model="form.password" name="password" label="Password" type="password" :form="form" :required="!user" :hint="user ? 'Kosongkan jika tidak ingin mengganti password.' : 'Minimal 8 karakter.'" />
      </div>
    </section>

    <section class="space-y-4">
      <h2 class="font-nav font-semibold text-ink-strong">Paket Langganan Mobile</h2>
      <p class="text-sm text-ink-muted">Untuk mencatat pembayaran manual lengkap dengan riwayat, gunakan tombol "Ubah Paket" di tabel.</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <Field v-model="form.package_id" name="package_id" label="Paket Aktif" type="select" :options="packages" :form="form" required />
        <Field v-model="form.package_expires_at" name="package_expires_at" label="Berlaku Sampai" type="datetime-local" hint="Kosong = selamanya (Lifetime / Free)." :form="form" />
        <Field v-model="form.package_note" name="package_note" label="Catatan Paket / WA" placeholder="Contoh: Lunas via WA 03/12" :form="form" />
      </div>
    </section>

    <section class="space-y-4">
      <h2 class="font-nav font-semibold text-ink-strong">{{ kind.withRoles ? "Hak Akses (Role) & Status Akun" : "Status Akun" }}</h2>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <FormField v-if="kind.withRoles" name="roles" label="Role / Jabatan" required :error="form.errors.roles">
          <div class="flex flex-wrap gap-x-5 gap-y-2 py-1.5">
            <label v-for="role in roles" :key="role.id" class="inline-flex items-center gap-2 text-sm text-ink">
              <input v-model="form.roles" type="checkbox" :value="role.id" class="rounded border-hairline text-primary focus:ring-primary/20" :disabled="form.processing" />
              {{ role.name }}
            </label>
          </div>
        </FormField>
        <Field v-model="form.is_active" name="is_active" label="Akun Aktif" type="switch" :disabled="isSelf" :form="form" hint="Jika dimatikan, sesi Web & Token API Mobile user ini langsung diputus." />
      </div>
    </section>
  </FormPage>
</template>

<script setup>
import { computed, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import FormField from "@/Components/Input/FormField.vue";

const props = defineProps({
  breadcrumbs: Array,
  kind: Object,
  user: Object,
  packages: Array,
  roles: Array,
  defaultPackageId: Number,
});

const isSelf = computed(() => props.user?.id === usePage().props.currentUser.id);
/* <input type="datetime-local"> wants "YYYY-MM-DDTHH:mm". */
const toLocal = (v) => (v ? String(v).replace(" ", "T").slice(0, 16) : "");

const form = useForm({
  name: props.user?.name ?? "",
  email: props.user?.email ?? "",
  phone: props.user?.phone ?? "",
  password: "",
  package_id: props.user?.package_id ?? props.defaultPackageId,
  package_expires_at: toLocal(props.user?.package_expires_at),
  package_note: props.user?.package_note ?? "",
  roles: props.user?.roles?.map((r) => r.id) ?? [],
  is_active: props.user?.is_active ?? true,
});

/* A Pro package with a duration pre-fills the expiry; anything else clears it. */
watch(() => form.package_id, (id) => {
  const pkg = props.packages.find((p) => p.value === id);
  if (pkg?.is_pro && pkg.duration_days) {
    const d = new Date(Date.now() + pkg.duration_days * 86400000);
    form.package_expires_at = new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  } else {
    form.package_expires_at = "";
  }
});

function submit() {
  const name = `admin.${props.kind.prefix}`;
  props.user ? form.put(route(`${name}.update`, { user: props.user.id })) : form.post(route(`${name}.store`));
}
</script>
