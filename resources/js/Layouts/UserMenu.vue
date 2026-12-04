<template>
  <div class="relative">
    <div role="button" tabindex="0" aria-label="Account menu" :aria-expanded="menu" @click="menu = !menu" @keydown.enter.prevent="menu = !menu" @keydown.space.prevent="menu = !menu">
      <slot />
    </div>
    <div v-show="menu" class="fixed inset-0 z-40" @click="menu = false"></div>
    <transition
      enter-active-class="transition ease-out duration-200"
      enter-from-class="transform opacity-0 scale-95"
      enter-to-class="transform opacity-100 scale-100"
      leave-active-class="transition ease-in duration-75"
      leave-from-class="transform opacity-100 scale-100"
      leave-to-class="transform opacity-0 scale-95"
    >
      <div
        v-show="menu"
        class="absolute z-50"
        :class="[dropDown ? 'top-full mt-2' : 'bottom-full mb-2', menuClass]"
        @click="menu = false"
      >
        <div
          class="w-full bg-surface rounded-xl shadow-xl border border-hairline"
        >
          <div
            v-show="!hideNamecard"
            class="px-4 py-3 border-b border-hairline flex items-center gap-3"
          >
            <img
              :src="$page.props.currentUser.profile_photo_url"
              :alt="$page.props.currentUser.name"
              class="rounded-full h-9 w-9 object-cover shrink-0"
            />
            <div class="min-w-0">
              <div class="text-sm font-semibold text-ink-strong truncate">
                {{ $page.props.currentUser.name }}
              </div>
              <div class="text-xs text-ink-muted truncate">
                {{ $page.props.currentUser.role.name }}
              </div>
            </div>
          </div>
          <div class="p-1.5">
            <Link
              class="flex items-center gap-2.5 px-3 py-2 text-sm text-ink rounded-lg hover:bg-canvas transition-colors"
              :href="route('admin.profile.show')"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                class="w-4 h-4 text-ink-faint"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                stroke-width="2"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"
                />
              </svg>
              Profile
            </Link>
            <Link
              class="flex items-center gap-2.5 px-3 py-2 text-sm text-ink rounded-lg hover:bg-canvas transition-colors"
              :href="route('admin.profile.password')"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                class="w-4 h-4 text-ink-faint"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                stroke-width="2"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                />
              </svg>
              Change Password
            </Link>
          </div>

          <!--
            Only worth showing to someone who actually holds more than one
            role; a single-role user has nothing to switch to.
          -->
          <!-- Keep the list open until the role switch finishes. -->
          <div
            v-if="roles.length > 1"
            class="px-3 py-3 border-t border-hairline"
            @click.stop
          >
            <p
              class="font-nav text-xs uppercase tracking-wide text-ink-faint mb-1.5"
            >
              Switch Role
            </p>
            <RoleList :roles="roles" :active-id="activeRoleId" :disabled="switching" @select="onRoleChange" />
          </div>

          <div class="p-1.5 border-t border-hairline">
            <Link
              class="w-full flex items-center gap-2.5 px-3 py-2 text-sm text-red-600 rounded-lg hover:bg-red-50 transition-colors"
              :href="route('logout')"
              method="post"
              as="button"
            >
              <svg
                xmlns="http://www.w3.org/2000/svg"
                class="w-4 h-4"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                stroke-width="2"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"
                />
              </svg>
              Log out
            </Link>
          </div>
        </div>
      </div>
    </transition>
  </div>
</template>

<script>
import { computed, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import RoleList from "@/Components/RoleList.vue";

export default {
  name: "UserMenu",
  components: {
    Link,
    RoleList,
  },
  props: {
    menuClass: [String, Array, Object],
    hideNamecard: {
      type: Boolean,
      default: () => false,
    },
    dropDown: {
      type: Boolean,
      default: () => false,
    },
  },
  setup() {
    const page = usePage();
    const menu = ref(false);
    const switching = ref(false);

    const roles = computed(() => page.props.availableRoles ?? []);
    const activeRoleId = computed(() => page.props.currentUser?.role?.id);

    function onRoleChange(role) {
      const id = role.id;

      if (!id || id === activeRoleId.value) {
        return;
      }

      switching.value = true;

      router.post(
        route("admin.switch-role"),
        { role_id: id },
        {
          preserveScroll: true,
          onFinish: () => {
            switching.value = false;
            menu.value = false;
          },
        },
      );
    }

    return {
      menu,
      roles,
      switching,
      activeRoleId,
      onRoleChange,
    };
  },
};
</script>
