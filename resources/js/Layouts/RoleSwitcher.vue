<!--
  "Viewing as" — the active role at the top of the sidebar, for anyone holding
  more than one, so a second role cannot go unnoticed in the profile menu.
  The profile menu keeps its own list; both post to admin.switch-role.

  Roles arrive already ordered (HandleInertiaRequests::availableRoles). The
  one-time tip is remembered per browser in localStorage, keyed by the role
  ids it was shown for, so a newly granted role brings it back.
-->
<template>
  <div v-if="roles.length > 1" class="relative" :class="collapsed ? 'px-2 pb-3' : 'px-3 pb-3'">
    <p v-if="!collapsed" class="nav-section mb-1.5">Viewing as</p>

    <button
      type="button"
      class="w-full flex items-center gap-2.5 rounded-xl border-[1.5px] border-primary bg-primary-tint text-left transition-colors hover:bg-primary-wash"
      :class="collapsed ? 'justify-center p-1.5' : 'px-2.5 py-2'"
      :title="collapsed ? `Viewing as ${active?.name} · ${roles.length} roles` : null"
      :aria-expanded="open"
      :disabled="switching"
      @click="toggle"
    >
      <span class="w-7 h-7 shrink-0 rounded-lg bg-primary text-white grid place-items-center">
        <RoleIcon :type="active?.type" />
      </span>
      <template v-if="!collapsed">
        <span class="flex-1 min-w-0">
          <span class="block text-sm font-bold text-primary truncate">{{ active?.name }}</span>
          <span class="block text-xs text-ink-muted">{{ roles.length }} roles · tap to switch</span>
        </span>
        <svg class="w-4 h-4 shrink-0 text-primary transition-transform" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
        </svg>
      </template>
    </button>

    <div v-if="open" class="fixed inset-0 z-40" @click="open = false"></div>
    <div
      v-if="open"
      class="absolute z-50 left-3 right-3 top-full -mt-1.5 rounded-xl border border-hairline bg-white shadow-xl p-1.5"
    >
      <RoleList :roles="roles" :active-id="active?.id" @select="choose" />
    </div>

    <div
      v-if="showTip && !collapsed && !open"
      class="relative mt-2 rounded-xl bg-ink-strong text-white text-xs px-3 py-2.5"
    >
      <span class="absolute -top-1.5 left-1/2 -translate-x-1/2 w-3 h-3 rotate-45 bg-ink-strong"></span>
      You have {{ roles.length }} roles. {{ tipText }}
      <button type="button" class="block mt-1 font-semibold text-primary-tint hover:underline" @click="dismissTip">
        Got it
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import RoleList from "@/Components/RoleList.vue";
import { RoleIcon } from "@/roleTypes";

const props = defineProps({
  collapsed: { type: Boolean, default: false },
});

const emit = defineEmits(["expand"]);

const page = usePage();
const roles = computed(() => page.props.availableRoles ?? []);
const active = computed(() => roles.value.find((role) => role.id === page.props.currentUser?.role?.id));

const open = ref(false);
const switching = ref(false);

function toggle() {
  if (props.collapsed) {
    emit("expand");
  }
  open.value = !open.value;
  dismissTip();
}

function choose(role) {
  open.value = false;

  if (role.id === active.value?.id) {
    return;
  }

  switching.value = true;
  router.post(route("admin.switch-role"), { role_id: role.id }, { onFinish: () => (switching.value = false) });
}

/* The one-time tip. */
const TIP_KEY = "roleSwitcherSeen";
const roleKey = computed(() => roles.value.map((role) => role.id).sort((a, b) => a - b).join(","));

function seenKey() {
  try {
    return window.localStorage.getItem(TIP_KEY);
  } catch {
    return roleKey.value;
  }
}

const tipSeen = ref(seenKey());
const showTip = computed(() => roles.value.length > 1 && tipSeen.value !== roleKey.value);

const tipText = computed(() =>
  roles.value.some((role) => role.type === "Participant") && active.value?.type !== "Participant"
    ? "Switch here to see your attendee schedule, badge and invoices."
    : "Switch here to change which role you are working as.",
);

function dismissTip() {
  tipSeen.value = roleKey.value;
  try {
    window.localStorage.setItem(TIP_KEY, roleKey.value);
  } catch {
    /* Private mode: the tip simply shows again next time. */
  }
}
</script>
