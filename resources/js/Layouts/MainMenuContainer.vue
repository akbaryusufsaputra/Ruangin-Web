<!--
  The sidebar menu. Icons come from MenuIcon.vue by `uniqid`, drawn by
  MainMenu and SubMenu themselves — a new top-level entry needs only a branch
  there. It used to need a slot here too, and an entry with children whose
  slot was missing got an empty one forwarded, which blanked its icon.
-->
<template>
  <main-menu :class="class" :collapsed="collapsed" :query="query" @expand="$emit('expand')" />
</template>

<script>
import MainMenu from "@/Layouts/MainMenu.vue";

export default {
  name: "MainMenuContainer",
  components: {
    MainMenu,
  },
  props: {
    class: [String, Array, Object],
    collapsed: { type: Boolean, default: false },
    query: { type: String, default: "" },
  },
  emits: ["expand"],
};
</script>
