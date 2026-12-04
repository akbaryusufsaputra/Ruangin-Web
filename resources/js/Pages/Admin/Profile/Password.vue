<template>
  <Head title="Change Password" />

  <admin-layout>
    <template #breadcrumbs>
      <Breadcrumb :breadcrumbs="breadcrumbs" />
    </template>

    <template #page-title>
      <header class="page-header">
        <div class="min-w-0">
          <h1 class="page-header__title">Account</h1>
          <p class="page-header__subtitle">
            Your details and how you sign in to the portal
          </p>
        </div>
        <ProfileTabs />
      </header>
    </template>

    <form @submit.prevent="submit()" class="space-y-5">
      <section class="admin-card max-w-2xl">
        <h2 class="sidebar-type text-sm font-bold text-ink-strong mb-1">
          Change password
        </h2>
        <p class="text-sm text-ink-muted mb-6">
          You will stay signed in on this device after changing it.
        </p>

        <div class="space-y-5">
          <div>
            <label for="pw-current" class="admin-label">
              Current Password <span class="text-danger">*</span>
            </label>
            <input-password
              id="pw-current"
              class="admin-input"
              :class="{ 'border-danger': form.errors.password_saat_ini }"
              v-model="form.password_saat_ini"
              :disabled="form.processing"
              placeholder="Enter your current password"
            />
            <span v-if="form.errors.password_saat_ini" class="form-error">
              <AlertIcon :size="13" />{{ form.errors.password_saat_ini }}
            </span>
          </div>

          <div class="pt-5 border-t border-hairline">
            <label for="pw-new" class="admin-label">
              New Password <span class="text-danger">*</span>
            </label>
            <input-password
              id="pw-new"
              class="admin-input"
              :class="{ 'border-danger': form.errors.password }"
              v-model="form.password"
              :disabled="form.processing"
              placeholder="Choose a new password"
            />
            <span v-if="form.errors.password" class="form-error">
              <AlertIcon :size="13" />{{ form.errors.password }}
            </span>

            <PasswordRules :password="form.password" />
          </div>

          <div>
            <label for="pw-confirm" class="admin-label">
              Confirm New Password <span class="text-danger">*</span>
            </label>
            <input-password
              id="pw-confirm"
              class="admin-input"
              :class="{
                'border-danger':
                  form.errors.password_confirmation || confirmMismatch,
              }"
              v-model="form.password_confirmation"
              :disabled="form.processing"
              placeholder="Repeat the new password"
            />
            <span v-if="form.errors.password_confirmation" class="form-error">
              <AlertIcon :size="13" />{{ form.errors.password_confirmation }}
            </span>
            <!-- Flag the mismatch while typing instead of on submit. -->
            <span
              v-else-if="confirmMismatch"
              class="form-error"
            >
              <AlertIcon :size="13" />Both passwords must match.
            </span>
          </div>
        </div>

        <div
          class="flex flex-wrap items-center justify-end gap-2 pt-6 mt-6 border-t border-hairline"
        >
          <button
            type="button"
            class="btn-secondary"
            @click.prevent="resetForm()"
            :disabled="form.processing"
          >
            Reset
          </button>
          <button
            type="submit"
            class="btn-primary"
            :disabled="form.processing || !canSubmit"
          >
            {{ form.processing ? "Updating..." : "Update password" }}
          </button>
        </div>
      </section>
    </form>
  </admin-layout>
</template>

<script>
import { computed } from "vue";
import { Head, useForm } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import ProfileTabs from "@/Layouts/ProfileTabs.vue";
import InputPassword from "@/Components/Input/Password.vue";
import PasswordRules from "@/Components/Input/PasswordRules.vue";
import AlertIcon from "vue-material-design-icons/AlertCircleOutline.vue";
import { passwordRules } from "@/formValidation";

export default {
  name: "ProfilePassword",
  components: {
    Head,
    AdminLayout,
    Breadcrumb,
    ProfileTabs,
    InputPassword,
    PasswordRules,
    AlertIcon,
  },
  props: {
    breadcrumbs: { type: Array, default: () => [] },
  },
  setup() {
    const form = useForm({
      password_saat_ini: "",
      password: "",
      password_confirmation: "",
    });

    const confirmMismatch = computed(
      () =>
        form.password_confirmation.length > 0 &&
        form.password !== form.password_confirmation,
    );

    /*
     * Requires every rule the checklist shows. It used to require only a
     * non-empty password, so two of the three bullets could stay unticked and
     * the form still submitted — and the server accepted it.
     */
    const canSubmit = computed(
      () =>
        form.password_saat_ini.length > 0 &&
        passwordRules(form.password).every((rule) => rule.met) &&
        !confirmMismatch.value,
    );

    function resetForm() {
      form.reset();
      form.clearErrors();
    }

    function submit() {
      form.put(route("admin.profile.password-update"), {
        errorBag: "updatePassword",
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
          if (form.errors.password) {
            form.reset("password", "password_confirmation");
          }
          if (form.errors.password_saat_ini) {
            form.reset("password_saat_ini");
          }
        },
      });
    }

    return {
      form,
      confirmMismatch,
      canSubmit,
      resetForm,
      submit,
    };
  },
};
</script>
