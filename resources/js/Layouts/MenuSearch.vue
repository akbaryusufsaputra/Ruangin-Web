<!--
  The sidebar's menu search box, used by the desktop sidebar and the mobile
  "More" sheet. Filtering itself is searchMenuGroups() in menuGroups.js;
  this only holds the text. Enter opens the first result, Esc clears.
-->
<template>
  <div class="relative">
    <svg
      class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none text-ink-faint"
      xmlns="http://www.w3.org/2000/svg"
      fill="none"
      viewBox="0 0 24 24"
      stroke="currentColor"
      stroke-width="2"
      stroke-linecap="round"
      stroke-linejoin="round"
    >
      <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
    </svg>
    <input
      ref="input"
      type="search"
      :value="modelValue"
      placeholder="Search menu"
      aria-label="Search menu"
      class="w-full pl-9 pr-14 py-2 text-sm rounded-xl border-hairline bg-canvas placeholder-ink-faint text-ink focus:bg-surface focus:ring-2 focus:ring-primary/20 focus:border-primary transition-shadow"
      @input="$emit('update:modelValue', $event.target.value)"
      @keydown.enter.prevent="$emit('submit')"
      @keydown.esc.prevent="clear()"
    />
    <button
      v-if="modelValue"
      type="button"
      aria-label="Clear search"
      class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-ink-faint hover:text-ink hover:bg-canvas transition-colors"
      @click="clear(true)"
    >
      <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
        <path d="M6 18L18 6M6 6l12 12" />
      </svg>
    </button>
    <kbd
      v-else-if="shortcut"
      class="absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none font-nav text-[10px] font-semibold text-ink-faint border border-hairline rounded-md px-1.5 py-0.5"
    >
      Ctrl K
    </kbd>
  </div>
</template>

<script setup>
import { ref } from "vue";

defineProps({
  modelValue: { type: String, default: "" },
  /* Show the keyboard hint — desktop only, a phone has no Ctrl. */
  shortcut: { type: Boolean, default: false },
});

const emit = defineEmits(["update:modelValue", "submit"]);

const input = ref(null);

/* Esc leaves the box; the X button keeps focus so the next query can be typed. */
function clear(keepFocus = false) {
  emit("update:modelValue", "");
  keepFocus ? input.value?.focus() : input.value?.blur();
}

defineExpose({
  focus: () => input.value?.focus(),
});
</script>
