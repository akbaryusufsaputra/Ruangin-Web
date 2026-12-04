<template>
  <!-- data-field is the contract focusField() in formValidation.js queries on,
       so it stays on the wrapper and the control stays a descendant of it. -->
  <div :data-field="name" class="flex flex-col">
    <label
      :for="controlId"
      class="mb-1.5 font-nav text-[0.8125rem] font-semibold text-ink"
    >
      {{ label }}
      <span v-if="required" class="text-danger" aria-hidden="true">*</span>
      <span v-if="required" class="sr-only">(required)</span>
    </label>

    <slot :id="controlId" :invalid="Boolean(error)" />

    <!-- One message at a time, and the error wins: a hint explaining what to
         type is noise next to a message saying what is wrong with it. -->
    <p
      v-if="error"
      class="mt-1.5 flex items-start gap-1.5 text-xs font-medium text-danger"
      role="alert"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        class="w-3.5 h-3.5 shrink-0 mt-px"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        aria-hidden="true"
      >
        <circle cx="12" cy="12" r="9" />
        <path stroke-linecap="round" d="M12 7.5v5m0 3.5h.01" />
      </svg>
      {{ error }}
    </p>

    <template v-else>
      <!--
        A chip, not a line of coloured text: the note is an instruction the
        visitor has to notice (match your Satu Sehat record), and amber text
        alone reads as a subtitle. Amber, not red — a thing to do is not a
        report that something is wrong. ADMIN_DESIGN.md §2 reserves amber for
        attention without failure.
      -->
      <p
        v-if="note"
        class="mt-1.5 flex items-start gap-1.5 rounded-control border border-warn-tint bg-warn-wash px-2.5 py-1.5 text-xs text-warn-strong"
      >
        <svg
          xmlns="http://www.w3.org/2000/svg"
          class="mt-px h-3.5 w-3.5 shrink-0"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          aria-hidden="true"
        >
          <circle cx="12" cy="12" r="9" />
          <path stroke-linecap="round" d="M12 8h.01M11 12h1v4h1" />
        </svg>
        {{ note }}
      </p>
      <p v-if="hint" class="mt-1.5 text-xs text-ink-muted">{{ hint }}</p>
    </template>
  </div>
</template>

<script setup>
import { computed } from "vue";

/**
 * Label, control, and the one message underneath it.
 *
 * The registration form asks for up to eighteen things, and before this each
 * one carried its own hand-written label span, asterisk, hint and error line.
 * That is where the drift lived: three different reds, labels that were spans
 * rather than <label>, and an asterisk on a field the server did not require.
 *
 * The control comes in through the default slot rather than being rendered
 * here, because the form uses five different ones (plain input, textarea,
 * SelectSearch, InputDate, InputPassword, InputPhoneNumber) and a wrapper that
 * tried to own all of them would be a worse version of each.
 */
const props = defineProps({
  /* Doubles as the data-field key and the id the label points at, so the two
     can never drift apart. */
  name: { type: String, required: true },
  label: { type: String, required: true },
  required: { type: Boolean, default: false },
  error: { type: String, default: "" },
  hint: { type: String, default: "" },
  note: { type: String, default: "" },
});

const controlId = computed(() => `field-${props.name}`);
</script>
