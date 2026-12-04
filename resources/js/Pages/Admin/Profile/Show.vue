<template>
  <FormPage :breadcrumbs="breadcrumbs" title="Profil Saya" subtitle="Data akun yang dipakai untuk login ke panel" :back-route="route('admin.dashboard.index')" :form="form" @submit="form.put(route('admin.profile.update'))">
    <template #header-actions>
      <ProfileTabs />
    </template>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <Field v-model="form.name" name="name" label="Nama" :form="form" required />
      <Field v-model="form.email" name="email" label="Email" type="email" :form="form" required />
      <Field v-model="form.phone" name="phone" label="No. WhatsApp" :form="form" />
      <Field :model-value="$page.props.currentUser.role.name" name="role" label="Role Aktif" disabled />
    </div>
  </FormPage>
</template>

<script setup>
import { useForm, usePage } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import ProfileTabs from "@/Layouts/ProfileTabs.vue";

defineProps({ breadcrumbs: Array });

const user = usePage().props.currentUser;
const form = useForm({ name: user.name, email: user.email, phone: user.phone ?? "" });
</script>
