<template>
  <Head title="Buat Password Baru" />

  <!-- Shared by app users and admins, so it uses the public shell and never mentions the panel. -->
  <LegalShell :whatsapp-number="whatsappNumber">
    <div class="mx-auto max-w-md space-y-6">
      <div>
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">Buat password baru</h1>
        <p class="mt-3">Password baru untuk akun SketYuk! {{ email }}.</p>
      </div>

      <form class="space-y-4 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="submit">
        <p v-if="form.errors.email" class="rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">
          {{ form.errors.email }}
          <Link :href="route('password.request')" class="font-medium underline">Minta link baru</Link>
        </p>

        <div>
          <label for="password" class="mb-1 block text-sm font-medium text-slate-700">Password baru</label>
          <InputPassword
            id="password"
            v-model="form.password"
            class="rounded-lg border border-slate-300 py-2 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/30"
            :disabled="form.processing"
          />
          <p class="mt-1 text-sm" :class="form.errors.password ? 'text-red-600' : 'text-slate-500'">
            {{ form.errors.password || "Minimal 8 karakter." }}
          </p>
        </div>

        <div>
          <label for="password_confirmation" class="mb-1 block text-sm font-medium text-slate-700">Ulangi password baru</label>
          <InputPassword
            id="password_confirmation"
            v-model="form.password_confirmation"
            class="rounded-lg border border-slate-300 py-2 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/30"
            :disabled="form.processing"
          />
          <p v-if="mismatch" class="mt-1 text-sm text-red-600">Password belum sama.</p>
        </div>

        <button
          type="submit"
          class="w-full rounded-lg bg-slate-950 px-4 py-2.5 font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
          :disabled="form.processing || !valid"
        >{{ form.processing ? "Menyimpan..." : "Simpan password" }}</button>
      </form>
    </div>
  </LegalShell>
</template>

<script setup>
import { computed } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import LegalShell from "@/Components/LegalShell.vue";
import InputPassword from "@/Components/Input/Password.vue";

const props = defineProps({
  email: { type: String, default: "" },
  token: { type: String, required: true },
  whatsappNumber: { type: String, required: true },
});

const form = useForm({
  token: props.token,
  email: props.email,
  password: "",
  password_confirmation: "",
});

// Same rule as App\Actions\Fortify\ResetUserPassword (and app sign-up): at least 8 characters.
const mismatch = computed(() => form.password_confirmation !== "" && form.password !== form.password_confirmation);
const valid = computed(() => form.password.length >= 8 && form.password === form.password_confirmation);

function submit() {
  if (form.processing || !valid.value) return;
  form.post(route("password.update"));
}
</script>
