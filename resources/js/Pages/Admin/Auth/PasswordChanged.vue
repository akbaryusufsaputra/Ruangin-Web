<template>
  <Head title="Password Berhasil Diganti" />

  <LegalShell :whatsapp-number="whatsappNumber">
    <div class="mx-auto max-w-md rounded-xl border border-teal-200 bg-teal-50 p-6 text-teal-900" role="status">
      <h1 class="text-2xl font-bold tracking-tight">Password berhasil diganti.</h1>
      <p class="mt-2">Buka aplikasi {{ appName }} lalu masuk dengan password baru.</p>
    </div>
  </LegalShell>
</template>

<script setup>
import { Head } from "@inertiajs/vue3";
import LegalShell from "@/Components/LegalShell.vue";

defineProps({
  appName: { type: String, required: true },
  whatsappNumber: { type: String, required: true },
});
</script>
