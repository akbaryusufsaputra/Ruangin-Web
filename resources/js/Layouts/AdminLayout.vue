<template>
  <!-- Mobile Header -->
  <div
    class="fixed top-0 left-0 right-0 z-50 h-14 flex items-center justify-between px-4 md:hidden bg-white border-b border-hairline"
  >
    <a href="/" class="font-sans flex items-center min-w-0">
      <site-logo size="sm" />
    </a>
    <user-menu menu-class="w-52 origin-top-right right-0" drop-down>
      <img
        :src="$page.props.currentUser.profile_photo_url"
        :alt="$page.props.currentUser.name"
        class="rounded-full h-8 w-8 object-cover ring-2 ring-hairline"
      />
    </user-menu>
  </div>

  <!-- Mobile Bottom Navigation -->
  <nav
    class="fixed bottom-0 left-0 right-0 z-50 md:hidden bg-white border-t border-hairline/80 safe-area-bottom shadow-[0_-2px_10px_rgba(0,0,0,0.06)]"
  >
    <div class="flex items-stretch justify-around h-16">
      <!-- Dashboard -->
      <Link
        v-if="
          hasAccess(
            'module.dashboard.index',
            $page.props.currentUser.role.permissions,
          )
        "
        :href="route('admin.dashboard.index')"
        :class="[
          'flex flex-col items-center justify-center flex-1 gap-0.5 text-[10px] font-medium transition-colors',
          isRouteActive('admin.dashboard.index')
            ? 'text-primary'
            : 'text-ink-faint',
        ]"
      >
        <menu-icon uniqid="menuDashboard" size="20" />
        <span>Home</span>
      </Link>

      <!-- More menu -->
      <button
        @click="openMobileMenu = !openMobileMenu"
        :class="[
          'flex flex-col items-center justify-center flex-1 gap-0.5 text-[10px] font-medium transition-colors',
          openMobileMenu ? 'text-primary' : 'text-ink-faint',
        ]"
      >
        <svg
          xmlns="http://www.w3.org/2000/svg"
          class="w-5 h-5"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
          stroke-width="2"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            d="M4 6h16M4 12h16M4 18h16"
          />
        </svg>
        <span>More</span>
      </button>
    </div>
  </nav>

  <!-- Mobile "More" Bottom Sheet Overlay -->
  <transition name="fade">
    <div
      v-if="openMobileMenu"
      class="fixed inset-0 z-40 md:hidden bg-black/40"
      @click="openMobileMenu = false"
    ></div>
  </transition>

  <!-- Mobile "More" Bottom Sheet -->
  <transition name="slide-up">
    <div
      v-if="openMobileMenu"
      class="fixed bottom-16 left-0 right-0 z-50 md:hidden bg-white rounded-t-2xl shadow-2xl max-h-[70vh] overflow-y-auto safe-area-bottom"
    >
      <div class="w-10 h-1 bg-hairline rounded-full mx-auto mt-3 mb-2"></div>

      <!-- User card -->
      <div class="px-5 py-3 flex items-center gap-3">
        <img
          :src="$page.props.currentUser.profile_photo_url"
          :alt="$page.props.currentUser.name"
          class="rounded-full h-10 w-10 object-cover"
        />
        <div class="min-w-0 flex-1">
          <div class="text-sm font-semibold text-ink-strong truncate">
            {{ $page.props.currentUser.name }}
          </div>
          <div class="text-xs text-ink-muted truncate">
            {{ $page.props.currentUser.role.name }}
          </div>
        </div>
      </div>

      <div class="border-t border-hairline mx-4"></div>

      <div class="px-4 pt-3">
        <menu-search v-model="menuQuery" @submit="openFirstMenu()" />
      </div>

      <!-- Mobile menu items -->
      <div class="px-4 py-3 space-y-1">
        <p v-if="menuQuery.trim() && !menuGroups.length" class="py-6 text-sm text-ink-muted text-center">
          No menu matches "{{ menuQuery.trim() }}".
        </p>
        <template
          v-for="(group, groupIndex) in menuGroups"
          :key="group.section ? group.section.uniqid : 'group-' + groupIndex"
        >
          <p
            v-if="group.section"
            class="nav-section"
            :class="groupIndex > 0 ? 'pt-4' : ''"
          >
            {{ group.section.text }}
          </p>

          <template v-for="menu in group.items" :key="menu.uniqid">
            <!-- Simple menu item (no children) -->
            <Link
              v-if="
                !menu.children &&
                hasAccess(menu.access, $page.props.currentUser.role.permissions)
              "
              :href="menu.route === '#' ? '#' : route(menu.route)"
              @click="openMobileMenu = false"
              :class="[
                'flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium transition-colors',
                menu.active
                  ? 'bg-primary/10 text-primary'
                  : 'text-ink active:bg-hairline',
              ]"
            >
              <span
                class="w-5 h-5 flex items-center justify-center shrink-0 text-ink-faint"
                :class="{ 'text-primary': menu.active }"
              >
                <menu-icon :uniqid="menu.uniqid" size="18" />
              </span>
              <span>{{ menu.text }}</span>
              <span
                v-if="menu.active"
                class="ml-auto w-2 h-2 rounded-full bg-primary"
              ></span>
            </Link>

            <!-- Menu with children (expandable) -->
            <div
              v-else-if="
                menu.children &&
                hasAccess(menu.access, $page.props.currentUser.role.permissions)
              "
            >
              <button
                @click="toggleMobileSubmenu(menu.uniqid)"
                :class="[
                  'w-full flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium transition-colors',
                  menu.active
                    ? 'bg-primary/10 text-primary'
                    : 'text-ink active:bg-hairline',
                ]"
              >
                <span
                  class="w-5 h-5 flex items-center justify-center shrink-0 text-ink-faint"
                  :class="{ 'text-primary': menu.active }"
                >
                  <menu-icon :uniqid="menu.uniqid" size="18" />
                </span>
                <span class="flex-1 text-left">{{ menu.text }}</span>
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  class="w-4 h-4 text-ink-faint transition-transform duration-200"
                  :class="{ 'rotate-180': mobileSubmenus[menu.uniqid] || menuQuery.trim() }"
                  fill="none"
                  viewBox="0 0 24 24"
                  stroke="currentColor"
                  stroke-width="2"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M19 9l-7 7-7-7"
                  />
                </svg>
              </button>
              <div
                v-if="mobileSubmenus[menu.uniqid] || menuQuery.trim()"
                class="ml-8 mt-1 space-y-0.5 border-l-2 border-hairline pl-3"
              >
                <template v-for="child in menu.children" :key="child.uniqid">
                  <Link
                    v-if="
                      hasAccess(
                        child.access,
                        $page.props.currentUser.role.permissions,
                      )
                    "
                    :href="child.route === '#' ? '#' : route(child.route)"
                    @click="openMobileMenu = false"
                    :class="[
                      'block px-3 py-2.5 rounded-lg text-sm transition-colors',
                      child.active
                        ? 'text-primary font-semibold bg-primary/5'
                        : 'text-ink-muted active:bg-hairline',
                    ]"
                  >
                    {{ child.text }}
                  </Link>
                </template>
              </div>
            </div>
          </template>
        </template>
      </div>

      <!-- Logout -->
      <div class="border-t border-hairline px-4 py-3">
        <Link
          :href="route('logout')"
          method="post"
          as="button"
          class="w-full flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium text-red-600 active:bg-red-50 transition-colors"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            class="w-[18px] h-[18px]"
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
          <span>Logout</span>
        </Link>
      </div>
    </div>
  </transition>

  <!-- Main Layout -->
  <div class="flex min-h-screen bg-canvas">
    <!-- Desktop Sidebar -->
    <!-- Tooltips beside the sidebar, not above it: collapsed, the icons are
         stacked and a label on top would cover the one above. -->
    <aside
      class="sidebar-type hidden md:flex flex-col fixed inset-y-0 left-0 z-40 bg-surface border-r border-hairline transition-[width] duration-200"
      :class="sidebarCollapsed ? 'w-20' : 'w-64'"
      data-tooltip-placement="right"
    >
      <!-- Brand -->
      <div
        class="flex items-center h-16 shrink-0"
        :class="sidebarCollapsed ? 'justify-center px-0' : 'gap-2.5 px-4'"
      >
        <a href="/" class="font-sans flex items-center min-w-0">
          <site-logo :icon-only="sidebarCollapsed" />
        </a>
        <button
          v-if="!sidebarCollapsed"
          type="button"
          class="ml-auto btn-icon"
          title="Collapse sidebar"
          aria-label="Collapse sidebar"
          @click="toggleSidebar()"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            class="w-4 h-4"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M15 18l-6-6 6-6" />
          </svg>
        </button>
      </div>

      <!-- Expand control, shown only while collapsed -->
      <button
        v-if="sidebarCollapsed"
        type="button"
        class="btn-icon mx-auto mb-1"
        title="Expand sidebar"
        aria-label="Expand sidebar"
        @click="toggleSidebar()"
      >
        <svg
          xmlns="http://www.w3.org/2000/svg"
          class="w-4 h-4"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M9 18l6-6-6-6" />
        </svg>
      </button>

      <role-switcher
        :collapsed="sidebarCollapsed"
        @expand="sidebarCollapsed = false"
      />

      <!-- Menu search: the list is long enough that finding beats scrolling -->
      <div v-if="!sidebarCollapsed" class="px-3 pb-3 shrink-0">
        <menu-search
          ref="menuSearch"
          v-model="menuQuery"
          shortcut
          @submit="openFirstMenu()"
        />
      </div>
      <button
        v-else
        type="button"
        class="btn-icon mx-auto mb-2 shrink-0"
        title="Search menu (Ctrl+K)"
        aria-label="Search menu"
        @click="focusMenuSearch()"
      >
        <svg
          xmlns="http://www.w3.org/2000/svg"
          class="w-4 h-4"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </button>

      <!-- Nav -->
      <div
        class="flex-1 overflow-y-auto pb-4 border-t border-hairline pt-4"
        :class="sidebarCollapsed ? 'px-2' : 'px-3'"
      >
        <main-menu
          :collapsed="sidebarCollapsed"
          :query="menuQuery"
          @expand="sidebarCollapsed = false"
        />
      </div>

      <!-- User Footer -->
      <div
        class="border-t border-hairline shrink-0"
        :class="sidebarCollapsed ? 'p-2' : 'p-3'"
      >
        <user-menu hide-namecard menu-class="w-56 origin-bottom-left left-0">
          <div
            class="flex items-center gap-2.5 rounded-xl hover:bg-canvas transition-colors cursor-pointer"
            :class="sidebarCollapsed ? 'justify-center p-1.5' : 'px-2 py-2'"
          >
            <img
              :src="$page.props.currentUser.profile_photo_url"
              :alt="$page.props.currentUser.name"
              class="h-9 w-9 rounded-full object-cover shrink-0"
              :title="
                sidebarCollapsed ? $page.props.currentUser.name : null
              "
            />
            <template v-if="!sidebarCollapsed">
              <div class="min-w-0 flex-1">
                <div class="text-sm font-bold text-ink-strong truncate">
                  {{ $page.props.currentUser.name }}
                </div>
                <div class="text-xs text-ink-muted truncate">
                  {{ $page.props.currentUser.role.name }}
                  <span
                    v-if="($page.props.availableRoles ?? []).length > 1"
                    class="ml-1 rounded-full bg-primary-tint px-1.5 font-semibold text-primary"
                    >+{{ $page.props.availableRoles.length - 1 }}
                    {{ $page.props.availableRoles.length > 2 ? "roles" : "role" }}</span
                  >
                </div>
              </div>
              <svg
                xmlns="http://www.w3.org/2000/svg"
                class="w-4 h-4 text-ink-faint shrink-0"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                stroke-width="2"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M8 9l4-4 4 4M8 15l4 4 4-4"
                />
              </svg>
            </template>
          </div>
        </user-menu>
      </div>
    </aside>

    <!-- Content Area -->
    <div
      class="flex-1 flex flex-col min-w-0 transition-[margin] duration-200"
      :class="sidebarCollapsed ? 'md:ml-20' : 'md:ml-64'"
    >
      <!--
        The mockup has no top bar; the page header card carries the title.
        Breadcrumbs still render here so every page's #breadcrumbs slot keeps
        working, just as a light row above the content instead of a chrome bar.
      -->
      <div class="hidden md:flex items-center px-6 pt-5 pb-1">
        <slot name="breadcrumbs">
          <breadcrumb />
        </slot>
      </div>

      <!-- Page Content -->
      <main class="flex-1 p-4 md:px-6 md:pt-3 md:pb-6 pt-18 pb-24">
        <!-- Alert -->
        <div
          v-if="$page.props.flash.alertMessage && !$page.props.flash.toastMessage"
          :class="{
            'border-red-300 bg-red-50 text-red-800':
              $page.props.flash.alertState === 'error',
            'border-blue-300 bg-blue-50 text-blue-800':
              $page.props.flash.alertState === 'info',
            'border-yellow-300 bg-yellow-50 text-yellow-800':
              $page.props.flash.alertState === 'warning',
            'border-green-300 bg-green-50 text-green-800':
              $page.props.flash.alertState === 'success',
            'mb-4 flex items-center gap-3 border rounded-xl px-4 py-3 text-sm font-medium': true,
          }"
        >
          <svg
            v-if="$page.props.flash.alertState === 'success'"
            xmlns="http://www.w3.org/2000/svg"
            class="w-5 h-5 shrink-0"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
            stroke-width="2"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
            />
          </svg>
          <svg
            v-else-if="$page.props.flash.alertState === 'error'"
            xmlns="http://www.w3.org/2000/svg"
            class="w-5 h-5 shrink-0"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
            stroke-width="2"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
            />
          </svg>
          <svg
            v-else
            xmlns="http://www.w3.org/2000/svg"
            class="w-5 h-5 shrink-0"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
            stroke-width="2"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
            />
          </svg>
          <span>
            {{ $page.props.flash.alertMessage }}
            <template v-if="$page.props.flash.alertLinks?.length">
              <br />
              <template
                v-for="(link, index) in $page.props.flash.alertLinks"
                :key="link.href"
              >
                <span v-if="index">, </span>
                <Link :href="link.href" class="underline hover:no-underline">{{
                  link.label
                }}</Link>
              </template>
            </template>
          </span>
        </div>

        <!-- Page Title -->
        <div v-if="$slots['page-title']" class="mb-4">
          <slot name="page-title" />
        </div>

        <!-- Slot -->
        <slot />
      </main>
    </div>
  </div>
</template>

<script>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useToast } from "vue-toastification";
import { Link, router, usePage } from "@inertiajs/vue3";
import MenuSearch from "@/Layouts/MenuSearch.vue";
import UserMenu from "@/Layouts/UserMenu.vue";
import MainMenu from "@/Layouts/MainMenuContainer.vue";
import RoleSwitcher from "@/Layouts/RoleSwitcher.vue";
import MenuIcon from "@/Components/MenuIcon.vue";
import SiteLogo from "@/Components/SiteLogo.vue";
import Breadcrumb from "@/Layouts/Breadcrumb.vue";
import TransitionSlide from "@/Transitions/Slide.vue";
import { firstMenuRoute, groupMenu, searchMenuGroups } from "@/menuGroups";

export default {
  name: "AdminLayout",
  props: {
    totalBerita: {
      type: Array,
      default: () => [],
    },
    labelTotalBerita: {
      type: Array,
      default: () => [],
    },
    chartUri: {
      type: String,
      default: () => "",
    },
  },
  components: {
    Link,
    UserMenu,
    MainMenu,
    RoleSwitcher,
    MenuIcon,
    SiteLogo,
    TransitionSlide,
    Breadcrumb,
    MenuSearch,
  },
  setup() {
    const page = usePage();
    const toast = useToast();
    watch(() => page.props.flash, flash => {
      if (flash?.toastMessage && flash.alertState === 'success') toast.success(flash.toastMessage);
    }, { immediate: true });
    const userMenu = ref(false);
    const openMobileMenu = ref(false);
    const mobileSubmenus = ref({});

    /*
     * The sidebar search. One query for both the desktop sidebar and the
     * mobile "More" sheet; every page mounts its own layout, so it starts
     * empty after each visit.
     */
    const menuQuery = ref("");
    const menuSearch = ref(null);

    // Same grouping the desktop sidebar draws, so the two cannot drift apart.
    const menuGroups = computed(() =>
      searchMenuGroups(
        groupMenu(page.props.mainMenu, page.props.currentUser.role.permissions),
        menuQuery.value,
        page.props.currentUser.role.permissions,
      ),
    );

    function openFirstMenu() {
      if (!menuQuery.value.trim()) return;

      const name = firstMenuRoute(menuGroups.value, page.props.currentUser.role.permissions);
      if (name) {
        openMobileMenu.value = false;
        router.visit(route(name));
      }
    }

    const SIDEBAR_KEY = "medexpo.sidebar.collapsed";

    // localStorage can throw in private windows, so never let it break render.
    function readCollapsed() {
      try {
        return window.localStorage.getItem(SIDEBAR_KEY) === "1";
      } catch {
        return false;
      }
    }

    const sidebarCollapsed = ref(readCollapsed());

    function toggleSidebar() {
      sidebarCollapsed.value = !sidebarCollapsed.value;
      try {
        window.localStorage.setItem(
          SIDEBAR_KEY,
          sidebarCollapsed.value ? "1" : "0",
        );
      } catch {
        /* preference simply will not persist */
      }
    }

    function isRouteActive(routeName) {
      return route().current(routeName);
    }

    function toggleMobileSubmenu(uniqid) {
      mobileSubmenus.value[uniqid] = !mobileSubmenus.value[uniqid];
    }

    /* Collapsed, the box is not drawn: open the sidebar first, then focus. */
    async function focusMenuSearch() {
      if (sidebarCollapsed.value) {
        toggleSidebar();
        await nextTick();
      }
      menuSearch.value?.focus();
    }

    /* Ctrl/⌘+K anywhere, or "/" when not already typing — desktop only,
       where the box exists. */
    function onShortcut(event) {
      if (window.innerWidth < 768) return;

      const typing = event.target.closest?.("input, textarea, select, [contenteditable]");
      const ctrlK = (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k";

      if (ctrlK || (event.key === "/" && !typing)) {
        event.preventDefault();
        focusMenuSearch();
      }
    }

    onMounted(() => window.addEventListener("keydown", onShortcut));
    onBeforeUnmount(() => window.removeEventListener("keydown", onShortcut));

    return {
      userMenu,
      openMobileMenu,
      mobileSubmenus,
      menuQuery,
      menuSearch,
      openFirstMenu,
      focusMenuSearch,
      menuGroups,
      sidebarCollapsed,
      toggleSidebar,
      isRouteActive,
      toggleMobileSubmenu,
    };
  },
};
</script>

<style scoped>
.safe-area-bottom {
  padding-bottom: env(safe-area-inset-bottom, 0px);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

.slide-up-enter-active,
.slide-up-leave-active {
  transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}
.slide-up-enter-from,
.slide-up-leave-to {
  transform: translateY(100%);
}
</style>
