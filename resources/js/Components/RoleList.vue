<!-- One role per row, shared by the sidebar, avatar menu and Profile. -->
<template>
  <div class="overflow-y-auto space-y-1" :class="maxHeightClass">
    <button
      v-for="role in roles"
      :key="role.id"
      type="button"
      class="w-full flex items-start gap-2.5 rounded-lg p-2.5 text-left text-sm transition-colors disabled:cursor-not-allowed"
      :class="role.id === activeId ? 'bg-primary-tint text-primary' : 'text-ink hover:bg-canvas'"
      :aria-current="role.id === activeId ? 'true' : null"
      :disabled="disabled"
      @click="$emit('select', role)"
    >
      <span class="w-7 h-7 shrink-0 rounded-lg bg-canvas grid place-items-center" aria-hidden="true">
        <RoleIcon :type="role.type" />
      </span>
      <span class="flex-1 min-w-0">
        <span class="block font-semibold wrap-break-word">{{ role.name }}</span>
        <span class="block mt-0.5 text-xs font-normal text-ink-muted whitespace-normal wrap-break-word">{{ ROLE_BLURBS[role.type] ?? '' }}</span>
      </span>
      <span v-if="role.id === activeId" class="shrink-0" aria-hidden="true">✓</span>
    </button>
  </div>
</template>

<script setup>
import { ROLE_BLURBS, RoleIcon } from '@/roleTypes';

defineProps({
  roles: { type: Array, required: true },
  activeId: { type: Number, default: null },
  disabled: { type: Boolean, default: false },
  maxHeightClass: { type: String, default: 'max-h-72' },
});

defineEmits(['select']);
</script>
