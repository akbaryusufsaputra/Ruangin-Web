<template>
  <!--
    The password requirements, ticking off live, so the rules are not
    discovered one server error at a time. Lifted out of the profile's
    change-password screen, which used to draw it inline, so both public
    registration forms show the same list — see passwordRules() in
    formValidation.js for why there is only one.
  -->
  <ul class="mt-3 space-y-1.5">
    <li
      v-for="rule in rules"
      :key="rule.label"
      class="flex items-center gap-2 text-xs"
      :class="rule.met ? 'text-accent-dark' : 'text-ink-faint'"
    >
      <component
        :is="rule.met ? CheckIcon : CircleIcon"
        :size="14"
        class="shrink-0"
      />
      {{ rule.label }}
    </li>
  </ul>
</template>

<script setup>
import { computed, markRaw } from "vue";
import CheckCircleIcon from "vue-material-design-icons/CheckCircle.vue";
import CircleOutlineIcon from "vue-material-design-icons/CircleOutline.vue";
import { passwordRules } from "@/formValidation";

const props = defineProps({
  password: {
    type: String,
    default: "",
  },
});

// markRaw: a component held in reactive state gets proxied and warns otherwise.
const CheckIcon = markRaw(CheckCircleIcon);
const CircleIcon = markRaw(CircleOutlineIcon);

const rules = computed(() => passwordRules(props.password));
</script>
