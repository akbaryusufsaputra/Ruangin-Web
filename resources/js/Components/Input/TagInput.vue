<template>
  <div
    ref="root"
    tabindex="-1"
    class="flex flex-wrap gap-2 rounded-xl border border-hairline bg-white px-3 py-2.5 focus-within:ring-2 focus-within:ring-primary/20 focus-within:border-primary transition-shadow focus:outline-none"
    :class="{ 'border-red-400': hasError, 'opacity-60 pointer-events-none': disabled }"
  >
    <span
      v-for="(word, index) in modelValue"
      :key="index"
      class="chip inline-flex items-center gap-1"
    >
      {{ word }}
      <button
        type="button"
        class="text-ink-faint hover:text-red-500 transition-colors"
        :disabled="disabled"
        @click="removeAt(index)"
      >
        &times;
      </button>
    </span>
    <input
      v-if="!atMax"
      ref="draftInput"
      type="text"
      class="flex-1 min-w-[8rem] border-none outline-none bg-transparent text-sm text-ink placeholder-ink-faint p-0 focus:ring-0"
      :placeholder="modelValue.length ? '' : placeholder"
      :disabled="disabled"
      v-model="draft"
      @keydown.enter.prevent="commit"
      @keydown="onKeydown"
      @blur="commit"
    />
  </div>
</template>

<script setup>
import { computed, ref } from "vue";

const props = defineProps({
  modelValue: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: "Type a keyword and press Enter",
  },
  hasError: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  /* null means no limit, same convention as the rest of this codebase
     (max_additional, quota, …). Enforced here so a participant hits the
     wall while typing, not only when the form is submitted. */
  max: {
    type: Number,
    default: null,
  },
});

const emit = defineEmits(["update:modelValue", "max-reached"]);

const draft = ref("");
const root = ref(null);
const draftInput = ref(null);

const atMax = computed(() => props.max != null && props.modelValue.length >= props.max);

function onKeydown(event) {
  if (event.key === ",") {
    event.preventDefault();
    commit();
  }
}

function commit() {
  const value = draft.value.trim();
  draft.value = "";

  if (!value || props.modelValue.includes(value)) {
    return;
  }

  if (atMax.value) {
    emit("max-reached", props.max);
    return;
  }

  emit("update:modelValue", [...props.modelValue, value]);
}

function removeAt(index) {
  const next = [...props.modelValue];
  next.splice(index, 1);
  emit("update:modelValue", next);
}

/* Exposed so a parent can focus this field programmatically — e.g. jumping
   to the first invalid field after a failed submit. Falls back to the
   container when the draft input is hidden at the max. */
defineExpose({
  focus() {
    (draftInput.value ?? root.value)?.focus();
  },
  root,
});
</script>
