<template>
  <Head title="Forgot Password" />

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
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
          <path d="M7 11V7a5 5 0 0 1 9.9-1" />
        </svg>
      </div>
      <h2 class="text-2xl font-bold text-ink-strong">Forgot password?</h2>
      <p class="text-sm text-ink-muted mt-1">
        No worries, we'll send you reset instructions.
      </p>
    </div>

    <div
      v-if="status"
      role="status"
      class="flex items-start gap-3 p-4 rounded-xl mb-5 bg-accent-wash border border-accent/20"
    >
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
        class="mt-0.5 flex-shrink-0"
      >
        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
        <polyline points="22 4 12 14.01 9 11.01" />
      </svg>
      <p class="text-sm text-primary">{{ status }}</p>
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
            type="email"
            placeholder="Enter your email address"
            class="w-full pl-10 pr-4 py-2.5 text-sm rounded-xl border transition-shadow"
            :class="
              form.errors.email
                ? 'border-red-400 focus:ring-2 focus:ring-red-200 focus:border-red-400'
                : 'border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink'
            "
            v-model="form.email"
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

      <button
        type="submit"
        class="btn-primary w-full py-3"
        :disabled="form.processing"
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
        <span>{{
          form.processing ? "Sending..." : "Send Reset Instructions"
        }}</span>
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
import { Head, Link, useForm } from "@inertiajs/vue3";

export default {
  name: "ForgotPasswordForm",
  components: {
    AuthLayout,
    Link,
    Head,
  },
  props: {
    status: String,
  },
  setup() {
    const form = useForm({
      email: "",
    });

    function submit() {
      form.post(route("password.email"));
    }

    return {
      form,
      submit,
    };
  },
};
</script>
