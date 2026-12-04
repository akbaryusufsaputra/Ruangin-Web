<template>
  <Head title="Sign In" />

  <AuthLayout>
    <div class="mb-8">
      <h2 class="text-2xl font-bold text-ink-strong tracking-tight">
        Welcome back
      </h2>
      <p class="text-sm text-ink-muted mt-1.5">
        Sign in to your account to continue
      </p>
    </div>

    <p v-if="status" role="status" class="mb-5 rounded-xl border border-accent/20 bg-accent-wash p-4 text-sm text-accent-dark">
      {{ status }}
    </p>

    <form @submit.prevent="submit()" class="flex flex-col space-y-5">
      <div>
        <label for="login-email" class="admin-label">
          Email <span class="text-danger">*</span>
        </label>
        <div class="relative">
          <span
            class="absolute left-3.5 top-1/2 -translate-y-1/2 text-ink-faint pointer-events-none"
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
            >
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
              <circle cx="12" cy="7" r="4" />
            </svg>
          </span>
          <input
            id="login-email"
            type="text"
            placeholder="Enter your username or email"
            class="admin-input pl-10 py-3"
            :class="{ 'border-danger': form.errors.email }"
            v-model="form.email"
            :disabled="form.processing"
            autocomplete="username"
          />
        </div>
        <span v-if="form.errors.email" class="form-error">
          <AlertIcon :size="13" />
          {{ form.errors.email }}
        </span>
      </div>

      <div>
        <div class="flex items-center justify-between">
          <label for="login-password" class="admin-label">
            Password <span class="text-danger">*</span>
          </label>
          <Link
            :href="route('password.request')"
            class="text-xs font-semibold text-primary hover:text-primary-dark transition-colors mb-1.5"
          >
            Forgot password?
          </Link>
        </div>
        <input-password
          id="login-password"
          placeholder="Enter your password"
          class="admin-input py-3"
          :class="{ 'border-danger': form.errors.password }"
          v-model="form.password"
          :disabled="form.processing"
          autocomplete="current-password"
        />
        <span v-if="form.errors.password" class="form-error">
          <AlertIcon :size="13" />
          {{ form.errors.password }}
        </span>
      </div>

      <div class="flex items-center gap-2.5 pt-1">
        <input
          id="remember"
          type="checkbox"
          v-model="form.remember"
          class="w-4 h-4 rounded border-hairline text-primary cursor-pointer focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed"
        />
        <label
          for="remember"
          class="text-sm text-ink-muted cursor-pointer select-none"
        >
          Remember me
        </label>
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
        <span>{{ form.processing ? "Signing in..." : "Sign In" }}</span>
      </button>
    </form>

  </AuthLayout>
</template>

<script>
import AuthLayout from "@/Layouts/AuthLayout.vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import InputPassword from "@/Components/Input/Password.vue";
import AlertIcon from "vue-material-design-icons/AlertCircleOutline.vue";

export default {
  name: "LoginForm",
  components: {
    AuthLayout,
    Head,
    Link,
    InputPassword,
    AlertIcon,
  },
  props: {
    status: String,
    email: String,
  },
  setup(props) {
    const form = useForm({
      email: props.email || "",
      password: "",
      remember: false,
    });

    function submit() {
      form
        .transform((data) => ({
          ...data,
          remember: form.remember ? "on" : "",
        }))
        .post(route("login"));
    }

    return {
      form,
      submit,
    };
  },
};
</script>
