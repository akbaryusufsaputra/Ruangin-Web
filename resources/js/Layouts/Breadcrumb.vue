<template>
  <nav class="flex items-center gap-1.5 text-sm min-w-0">
    <Link
      :href="homeRoute"
      class="flex items-center p-1 rounded-lg text-primary transition-colors hover:bg-canvas"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        class="w-4 h-4"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
        stroke-width="2"
      >
        <path
          stroke-linecap="round"
          stroke-linejoin="round"
          d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"
        />
      </svg>
    </Link>
    <template v-for="(breadcrumb, idx) in breadcrumbs" :key="idx">
      <svg
        xmlns="http://www.w3.org/2000/svg"
        class="w-3.5 h-3.5 text-ink-faint shrink-0"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
        stroke-width="2"
      >
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
      </svg>
      <Link
        :href="breadcrumb.route"
        :class="{
          'px-1 py-0.5 rounded transition-colors truncate max-w-[160px]': true,
          'text-ink-strong font-semibold': idx === breadcrumbs.length - 1,
          'text-ink-muted hover:text-ink': idx < breadcrumbs.length - 1,
        }"
      >
        {{ breadcrumb.text }}
      </Link>
    </template>
  </nav>
</template>

<script>
import { Link } from "@inertiajs/vue3";

export default {
  name: "Breadcrumbs",
  components: {
    Link,
  },
  props: {
    breadcrumbs: {
      type: Array,
      default: () => [],
    },
  },
  computed: {
    /*
     * Home is wherever the signed-in person actually lives: /sponsor for a
     * PIC, /backend/my for a participant, the organiser's dashboard for
     * everyone else. The answer comes from the server (home_for(), shared as
     * `homeRoute`) rather than being decided again here — a second copy of
     * that rule in the browser is a second place for it to go stale. The
     * fallback keeps the component renderable outside an authenticated page.
     */
    homeRoute() {
      return (
        this.$page?.props?.homeRoute || this.route("admin.dashboard.index")
      );
    },
  },
};
</script>
