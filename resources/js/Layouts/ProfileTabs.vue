<template>
  <!--
    Profile and Change Password are two halves of one task. A segmented switch
    lets someone move between them without going back out to the sidebar.
  -->
  <nav
    class="sidebar-type inline-flex items-center gap-1 p-1 rounded-xl bg-canvas border border-hairline"
    aria-label="Account settings"
  >
    <Link
      v-for="tab in tabs"
      :key="tab.route"
      :href="route(tab.route)"
      :aria-current="isActive(tab.route) ? 'page' : null"
      :class="[
        'px-3.5 py-1.5 rounded-lg text-[0.845rem] font-semibold transition-colors',
        isActive(tab.route)
          ? 'bg-surface text-primary shadow-card'
          : 'text-ink-muted hover:text-ink',
      ]"
    >
      {{ tab.label }}
    </Link>
  </nav>
</template>

<script>
import { Link } from "@inertiajs/vue3";

export default {
  name: "ProfileTabs",
  components: { Link },
  data() {
    return {
      tabs: [
        { label: "Profile", route: "admin.profile.show" },
        { label: "Password", route: "admin.profile.password" },
        { label: "2 Langkah", route: "admin.profile.two-factor" },
      ],
    };
  },
  methods: {
    isActive(name) {
      return route().current(name);
    },
  },
};
</script>
