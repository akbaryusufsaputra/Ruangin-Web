<template>
  <button
    type="button"
    role="switch"
    :aria-checked="modelValue"
    :aria-busy="loading"
    :disabled="disabled || loading"
    @click="toggle"
    :class="[
      'relative w-12 h-6 flex items-center rounded-full p-1 transition-colors duration-300',
      modelValue ? 'bg-green-500' : 'bg-hairline',
      disabled || loading
        ? 'cursor-not-allowed opacity-60'
        : 'cursor-pointer',
    ]"
  >
    <div
      :class="[
        'bg-white w-4 h-4 rounded-full shadow-md transform transition duration-300',
        modelValue ? 'translate-x-6' : 'translate-x-0',
      ]"
    >
      <!-- Spins in place on the knob, so the switch itself shows it is busy. -->
      <svg
        v-if="loading"
        class="w-4 h-4 animate-spin text-ink-muted"
        viewBox="0 0 24 24"
        fill="none"
      >
        <circle
          cx="12"
          cy="12"
          r="9"
          stroke="currentColor"
          stroke-width="4"
          class="opacity-25"
        />
        <path
          d="M21 12a9 9 0 0 0-9-9"
          stroke="currentColor"
          stroke-width="4"
          stroke-linecap="round"
        />
      </svg>
    </div>
  </button>
</template>

<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    required: true,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  /** Shows a spinner on the knob and blocks input while a save is in flight. */
  loading: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(["update:modelValue"]);

function toggle() {
  if (props.disabled || props.loading) {
    return;
  }
  emit("update:modelValue", !props.modelValue);
}
</script>
