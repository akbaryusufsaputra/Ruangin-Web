<template>
  <Head title="Reset Password" />

  <AuthLayout>
    <div class="mb-8">
      <div
        class="w-12 h-12 rounded-2xl flex items-center justify-center mb-4 bg-primary-wash"
      >
        <svg
          xmlns="http://www.w3.org/2000/svg"
          width="22"
          height="22"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
          viewBox="0 0 24 24"
        >
          <path
            d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"
          />
        </svg>
      </div>
      <h2 class="text-2xl font-bold text-ink-strong">Set new password</h2>
      <p class="text-sm text-ink-muted mt-1">
        Choose a new password that meets the requirements below.
      </p>
    </div>

    <form @submit.prevent="submit()" class="flex flex-col space-y-5">
      <div class="flex flex-col space-y-1.5">
        <label class="text-sm font-medium text-ink">
          Email Address <span class="text-red-400">*</span>
        </label>
        <div class="relative">
          <span class="absolute left-3 top-1/2 -translate-y-1/2 text-ink-faint">
            <svg
              xmlns="http://www.w3.org/2000/svg"
              width="16"
              height="16"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
              viewBox="0 0 24 24"
            >
              <path
                d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"
              />
              <polyline points="22,6 12,13 2,6" />
            </svg>
          </span>
          <input
            type="text"
            placeholder="Your email address"
            class="w-full pl-10 pr-4 py-2.5 text-sm rounded-xl border transition-shadow"
            :class="
              form.errors.email
                ? 'border-red-400 focus:ring-2 focus:ring-red-200 focus:border-red-400'
                : 'border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink'
            "
            v-model="form.email"
            readonly
            :disabled="form.processing"
          />
        </div>
        <span
          v-if="form.errors.email"
          class="text-xs text-red-500 flex items-center gap-1"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            width="12"
            height="12"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            viewBox="0 0 24 24"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          {{ form.errors.email }}
        </span>
      </div>

      <div class="flex flex-col space-y-1.5">
        <label class="text-sm font-medium text-ink">
          New Password <span class="text-red-400">*</span>
        </label>
        <input-password
          placeholder="Enter new password"
          :class="
            form.errors.password
              ? 'border-red-400 focus:ring-2 focus:ring-red-200 focus:border-red-400'
              : 'border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink rounded-xl'
          "
          v-model="form.password"
          :disabled="form.processing"
        />
        <PasswordRules :password="form.password" />
        <span
          v-if="form.errors.password"
          class="text-xs text-red-500 flex items-center gap-1"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            width="12"
            height="12"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            viewBox="0 0 24 24"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          {{ form.errors.password }}
        </span>
      </div>

      <div class="flex flex-col space-y-1.5">
        <label class="text-sm font-medium text-ink">
          Confirm Password <span class="text-red-400">*</span>
        </label>
        <input-password
          placeholder="Confirm new password"
          :class="
            form.errors.password_confirmation
              ? 'border-red-400 focus:ring-2 focus:ring-red-200 focus:border-red-400'
              : 'border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink rounded-xl'
          "
          v-model="form.password_confirmation"
          :disabled="form.processing"
        />
        <span
          v-if="form.errors.password_confirmation"
          class="text-xs text-red-500 flex items-center gap-1"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            width="12"
            height="12"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            viewBox="0 0 24 24"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          {{ form.errors.password_confirmation }}
        </span>
      </div>

      <button
        type="submit"
        class="btn-primary w-full py-3"
        :disabled="form.processing || !passwordValid"
      >
        <svg
          v-if="form.processing"
          class="animate-spin"
          xmlns="http://www.w3.org/2000/svg"
          width="16"
          height="16"
          fill="none"
          viewBox="0 0 24 24"
        >
          <circle
            class="opacity-25"
            cx="12"
            cy="12"
            r="10"
            stroke="currentColor"
            stroke-width="4"
          />
          <path
            class="opacity-75"
            fill="currentColor"
            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
          />
        </svg>
        <span>{{ form.processing ? "Resetting..." : "Reset Password" }}</span>
      </button>

      <div class="text-center">
        <Link
          :href="route('login')"
          class="text-sm text-ink-muted hover:text-ink flex items-center justify-center gap-1.5 transition-colors"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            width="14"
            height="14"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            viewBox="0 0 24 24"
          >
            <path d="M19 12H5" />
            <polyline points="12 19 5 12 12 5" />
          </svg>
          Back to sign in
        </Link>
      </div>
    </form>
  </AuthLayout>
</template>

<script>
import AuthLayout from "@/Layouts/AuthLayout.vue";
import { computed } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import InputPassword from "@/Components/Input/Password.vue";
import PasswordRules from "@/Components/Input/PasswordRules.vue";
import { passwordRules } from "@/formValidation";

export default {
  name: "ResetPasswordForm",
  components: {
    AuthLayout,
    Head,
    Link,
    InputPassword,
    PasswordRules,
  },
  props: {
    email: String,
    token: String,
  },
  setup(props) {
    const form = useForm({
      token: props.token,
      email: props.email,
      password: "",
      password_confirmation: "",
    });

    const passwordValid = computed(() =>
      passwordRules(form.password).every(rule => rule.met)
      && form.password === form.password_confirmation,
    );

    function submit() {
      if (form.processing || !passwordValid.value) return;
      form.post(route("password.update"));
    }

    return {
      form,
      passwordValid,
      submit,
    };
  },
};
</script>
