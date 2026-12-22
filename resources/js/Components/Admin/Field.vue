<!--
  One labelled control in the med-expo look: FormField (label, required mark,
  error/hint) around an .admin-input. Covers the controls SketYuk!'s forms need;
  anything special goes in the default slot instead.

  <Field v-model="form.name" name="name" label="Nama" :form="form" required />
  <Field v-model="form.type" name="type" label="Tipe" type="select" :options="[{label, value}]" :form="form" />
-->
<template>
  <FormField :name="name" :label="label" :required="required" :error="form?.errors?.[name] ?? error" :hint="hint" :class="wide ? 'md:col-span-2' : ''">
    <template #default="{ id, invalid }">
      <slot :id="id" :invalid="invalid">
        <div v-if="type === 'switch'" class="flex items-center gap-3 py-1.5">
          <SwitchRadio :model-value="Boolean(modelValue)" :disabled="disabled || form?.processing" @update:model-value="emit('update:modelValue', $event)" />
          <span class="text-sm text-ink-muted">{{ modelValue ? onLabel : offLabel }}</span>
        </div>
        <select v-else-if="type === 'select'" :id="id" class="admin-input" :class="{ 'border-danger': invalid }" :value="modelValue ?? ''" :disabled="disabled || form?.processing" @change="emit('update:modelValue', cast($event.target.value))">
          <option v-if="placeholder !== null" value="">{{ placeholder || "— Pilih —" }}</option>
          <option v-for="opt in options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
        </select>
        <textarea v-else-if="type === 'textarea'" :id="id" class="admin-input" :class="{ 'border-danger': invalid }" :rows="rows" :value="modelValue ?? ''" :placeholder="placeholder" :disabled="disabled || form?.processing" @input="emit('update:modelValue', $event.target.value)" />
        <input v-else :id="id" :type="type" class="admin-input" :class="{ 'border-danger': invalid }" :value="modelValue ?? ''" :placeholder="placeholder" :disabled="disabled || form?.processing" :min="min" :step="step" @input="emit('update:modelValue', type === 'number' ? numberOrNull($event.target.value) : $event.target.value)" />
      </slot>
    </template>
  </FormField>
</template>

<script setup>
import FormField from "@/Components/Input/FormField.vue";
import SwitchRadio from "@/Components/Input/SwitchRadio.vue";

const props = defineProps({
  modelValue: null,
  name: { type: String, required: true },
  label: { type: String, required: true },
  type: { type: String, default: "text" },
  form: Object,
  error: String,
  hint: String,
  placeholder: { type: String, default: "" },
  options: { type: Array, default: () => [] },
  required: Boolean,
  disabled: Boolean,
  wide: Boolean,
  rows: { type: Number, default: 4 },
  min: [String, Number],
  step: [String, Number],
  onLabel: { type: String, default: "Aktif" },
  offLabel: { type: String, default: "Nonaktif" },
});

const emit = defineEmits(["update:modelValue"]);

const numberOrNull = (v) => (v === "" ? null : Number(v));

/* Keep numeric option values numeric so ids round-trip unchanged. */
function cast(value) {
  if (value === "") return null;
  const match = props.options.find((o) => String(o.value) === value);
  return match ? match.value : value;
}
</script>
