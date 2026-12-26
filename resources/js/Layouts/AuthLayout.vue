<template>
  <div class="min-h-screen lg:grid lg:grid-cols-[1.1fr_1fr]">
    <!--
      Brand panel. Hidden on small screens, where the compact header inside the
      form column carries the identity instead.
    -->
    <aside
      class="hidden lg:flex flex-col justify-between bg-primary text-white p-12 relative overflow-hidden"
    >
      <!-- Soft wash so the flat brand colour does not read as a solid block. -->
      <div
        class="absolute inset-0 pointer-events-none"
        aria-hidden="true"
        style="
          background:
            radial-gradient(
              circle at 15% 20%,
              rgba(255, 255, 255, 0.16) 0%,
              transparent 55%
            ),
            radial-gradient(
              circle at 85% 85%,
              rgba(13, 148, 136, 0.28) 0%,
              transparent 55%
            );
        "
      ></div>

      <div class="relative flex items-center">
        <site-logo size="lg" inverse />
      </div>

      <div class="relative max-w-md">
        <h1 class="text-4xl font-bold leading-[1.15] tracking-tight">
          Kelola SketYuk! dari satu panel.
        </h1>
        <p class="mt-5 text-white/75 leading-relaxed">
          Paket langganan, upgrade manual via WhatsApp, pricebook material, dan proyek yang tersinkron dari aplikasi mobile.
        </p>

        <ul class="mt-10 space-y-3.5 text-sm text-white/85">
          <li
            v-for="point in highlights"
            :key="point"
            class="flex items-center gap-3"
          >
            <span
              class="h-5 w-5 shrink-0 rounded-full bg-white/15 grid place-items-center"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                class="w-3 h-3"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="3"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <path d="M20 6 9 17l-5-5" />
              </svg>
            </span>
            {{ point }}
          </li>
        </ul>
      </div>

      <p class="relative text-xs text-white/50">
        {{ new Date().getFullYear() }} &copy; {{ $page.props.site?.name }}
      </p>
    </aside>

    <!-- Form panel -->
    <main
      class="flex flex-col justify-center px-5 py-12 sm:px-10 lg:px-16 bg-canvas lg:bg-surface"
    >
      <div class="w-full max-w-md mx-auto">
        <!-- Compact brand for small screens. -->
        <div class="flex items-center mb-10 lg:hidden">
          <site-logo size="lg" />
        </div>

        <div
          class="bg-surface rounded-card border border-hairline shadow-card p-7 sm:p-9 lg:border-0 lg:shadow-none lg:p-0"
        >
          <slot />
        </div>

        <p class="mt-10 text-xs text-center text-ink-faint lg:hidden">
          {{ new Date().getFullYear() }} &copy; {{ $page.props.site?.name }}
        </p>
      </div>
    </main>
  </div>
</template>

<script>
import SiteLogo from "@/Components/SiteLogo.vue";

export default {
  name: "AuthLayout",
  components: { SiteLogo },
  data() {
    return {
      highlights: [
        "Pengguna mobile & paket langganan",
        "Master harga material & App Config",
        "Proyek & RAB tersinkronisasi",
      ],
    };
  },
};
</script>
