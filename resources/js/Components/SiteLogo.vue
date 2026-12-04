<template>
  <span class="inline-flex items-center gap-2.5 min-w-0">
    <img
      v-if="logo"
      :src="logo"
      :alt="site.name"
      :class="['w-auto object-contain shrink-0', s.img]"
    />
    <template v-else>
      <!-- No logo uploaded yet: the initial tile and the short name. -->
      <span
        :class="[
          'shrink-0 grid place-items-center font-extrabold leading-none',
          s.tile,
          inverse ? 'bg-white text-primary' : 'bg-primary text-white',
        ]"
        :style="tileStyle"
      >
        {{ initial }}
      </span>
      <span
        v-if="!iconOnly"
        :class="[
          'min-w-0 truncate font-bold leading-tight',
          s.text,
          inverse ? 'text-white' : 'text-ink-strong',
        ]"
      >
        {{ site.short_name || site.name }}
      </span>
    </template>
  </span>
</template>

<script setup>
/*
 * The event's logo, everywhere one is drawn: admin sidebar, sign-in, the
 * public site. Reads the shared `site` prop (SiteSetting::sharedProps), so a
 * site page in preview mode, which passes its own `site`, shows the draft.
 */
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

const props = defineProps({
  size: { type: String, default: "md" }, // sm | md | lg
  inverse: { type: Boolean, default: false }, // on a dark background
  iconOnly: { type: Boolean, default: false }, // collapsed sidebar
  /* Colour the tile with the site theme instead of the admin token. */
  themed: { type: Boolean, default: false },
});

const site = computed(() => usePage().props.site ?? {});

const logo = computed(() =>
  props.inverse
    ? site.value.logo_inverse_url || site.value.logo_url
    : site.value.logo_url
);

const initial = computed(() =>
  (site.value.short_name || site.value.name || "E").trim().charAt(0).toUpperCase()
);

const tileStyle = computed(() =>
  props.themed && !props.inverse ? { backgroundColor: site.value.primary } : null
);

const SIZES = {
  sm: { img: "h-8 max-w-[9rem]", tile: "h-8 w-8 rounded-lg text-sm", text: "text-sm" },
  md: { img: "h-10 max-w-[11rem]", tile: "h-9 w-9 rounded-lg text-base", text: "text-base" },
  lg: { img: "h-14 max-w-[14rem]", tile: "h-12 w-12 rounded-xl text-2xl", text: "text-2xl" },
};

const s = computed(() => SIZES[props.size] ?? SIZES.md);
</script>
