<template>
  <Head title="Lupa Password" />

  <!-- Shared by app users and admins, so it uses the public shell and never mentions the panel. -->
  <LegalShell :whatsapp-number="whatsappNumber">
    <div class="mx-auto max-w-md space-y-6">
      <div>
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">Lupa password?</h1>
        <p class="mt-3">
          Masukkan email akun SketYuk! kamu. Kami kirim link untuk membuat password baru.
        </p>
      </div>

      <div v-if="status" class="rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900" role="status">
        {{ status }}
      </div>

      <form class="space-y-4 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="submit">
        <div>
          <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
          <input
            id="email"
            v-model="form.email"
            type="email"
            autocomplete="email"
            required
            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/30"
            :aria-invalid="!!form.errors.email"
            aria-describedby="email-error"
          />
          <p v-if="form.errors.email" id="email-error" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
        </div>

        <button
          type="submit"
          class="w-full rounded-lg bg-slate-950 px-4 py-2.5 font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
          :disabled="form.processing"
        >{{ form.processing ? "Mengirim..." : "Kirim link ganti password" }}</button>
      </form>
    </div>
  </LegalShell>
</template>

<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import LegalShell from "@/Components/LegalShell.vue";

defineProps({
  status: { type: String, default: "" },
  whatsappNumber: { type: String, required: true },
});

const form = useForm({ email: "" });

function submit() {
  form.post(route("password.email"), { preserveScroll: true });
}
</script>
