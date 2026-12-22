<template>
  <div class="min-h-screen bg-slate-50 text-slate-800 text-[15px] leading-relaxed">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-4">
        <Link :href="route('landing')" class="flex items-center gap-2.5">
          <span class="grid h-8 w-8 place-items-center rounded-lg bg-slate-950 text-sm font-extrabold text-teal-400">S</span>
          <span class="font-semibold text-slate-950">SketYuk!</span>
        </Link>
        <slot name="actions" />
      </div>
    </header>

    <main class="mx-auto max-w-3xl px-5 py-10">
      <slot />
    </main>

    <footer class="border-t border-slate-200 bg-white">
      <div class="mx-auto flex max-w-3xl flex-wrap gap-x-5 gap-y-2 px-5 py-6 text-sm text-slate-500">
        <Link :href="route('privacy')" class="hover:text-slate-900">Kebijakan Privasi</Link>
        <Link :href="route('terms')" class="hover:text-slate-900">Syarat &amp; Ketentuan</Link>
        <Link :href="route('account-deletion')" class="hover:text-slate-900">Hapus Akun</Link>
        <a :href="`https://wa.me/${whatsappNumber}`" target="_blank" rel="noopener" class="hover:text-slate-900">WhatsApp</a>
      </div>
    </footer>
  </div>
</template>

<script setup>
import { Link } from "@inertiajs/vue3";

defineProps({
  whatsappNumber: { type: String, required: true },
});
</script>
