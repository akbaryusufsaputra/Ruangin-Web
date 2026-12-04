<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="role ? 'Edit Role' : 'Tambah Role'" subtitle="Nama role, tipe, dan hak akses yang diberikan" :back-route="route('admin.roles.index')" :form="form" @submit="submit">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.name" name="name" label="Role" :form="form" :disabled="isLocked" required />
      <Field v-model="form.type" name="type" label="Tipe User" type="select" :options="userTypes" :form="form" :disabled="isLocked" required />
      <Field v-model="form.allow_mobile_login" name="allow_mobile_login" label="Login Aplikasi Mobile" type="switch" on-label="Diizinkan" off-label="Tidak diizinkan" :form="form" />
      <Field v-model="form.description" name="description" label="Deskripsi" type="textarea" :rows="3" :form="form" />
    </div>

    <div>
      <div class="flex flex-col space-y-2">
        <span class="font-medium text-ink">Hak Akses</span>
        <div class="flex flex-row space-x-5">
          <button type="button" class="btn-primary max-w-max" :disabled="form.processing || !currentAccess.length" @click.prevent="form.permissions = allValues">Pilih Semua</button>
          <button type="button" class="btn-danger max-w-max" :disabled="form.processing || !currentAccess.length" @click.prevent="form.permissions = []">Reset</button>
        </div>
      </div>

      <p v-if="!currentAccess.length" class="text-xs italic text-ink-faint my-8">Tipe ini tidak memiliki hak akses panel.</p>
      <PermissionPicker v-else class="mt-4" :tree="currentAccess" v-model="form.permissions" :disabled="form.processing" search-placeholder="Cari hak akses…" />
      <span v-if="form.errors.permissions" class="text-red-500 text-sm">{{ form.errors.permissions }}</span>
    </div>
  </FormPage>
</template>

<script setup>
import { computed, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import PermissionPicker from "@/Components/Permission/PermissionPicker.vue";

const props = defineProps({
  breadcrumbs: Array,
  role: Object,
  userTypes: Array,
  userAccess: Object,
});

const isLocked = computed(() => ["super-admin", "admin", "staff"].includes(props.role?.slug));

const form = useForm({
  name: props.role?.name ?? "",
  type: props.role?.type ?? "Administrator",
  description: props.role?.description ?? "",
  allow_mobile_login: props.role?.allow_mobile_login ?? false,
  permissions: props.role?.permissions ?? [],
});

const currentAccess = computed(() => props.userAccess?.[form.type] ?? []);
const allValues = computed(() =>
  currentAccess.value.flatMap((m) => m.sub_module.flatMap((s) => s.activities.map((a) => a.value))),
);

/* Drop stored permissions no longer in the catalogue, or saving would be refused. */
form.permissions = form.permissions.filter((p) => allValues.value.includes(p));
form.defaults();

/* A permission from another type's catalogue would be refused by the server. */
watch(() => form.type, () => (form.permissions = form.permissions.filter((p) => allValues.value.includes(p))));

function submit() {
  props.role ? form.put(route("admin.roles.update", { role: props.role.id })) : form.post(route("admin.roles.store"));
}
</script>
