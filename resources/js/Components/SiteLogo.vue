<template>
  <span class="inline-flex items-center gap-2.5 min-w-0">
    <img src="../../images/sketyuk-logo.png" :alt="iconOnly ? name : ''" :class="['shrink-0', s.img]" />
    <span
      v-if="!iconOnly"
      :class="[
        'min-w-0 truncate font-bold leading-tight',
        s.text,
        inverse ? 'text-white' : 'text-ink-strong',
      ]"
    >
      {{ name }}
    </span>
  </span>
</template>

<script setup>
/* The app icon and name: admin sidebar and the sign-in pages. */
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

const props = defineProps({
  size: { type: String, default: "md" }, // sm | md | lg
  inverse: { type: Boolean, default: false }, // on a dark background
  iconOnly: { type: Boolean, default: false }, // collapsed sidebar
});

const name = computed(() => usePage().props.site?.short_name);

const SIZES = {
  sm: { img: "h-8 w-8", text: "text-sm" },
  md: { img: "h-9 w-9", text: "text-base" },
  lg: { img: "h-12 w-12", text: "text-2xl" },
};

const s = computed(() => SIZES[props.size] ?? SIZES.md);
</script>
