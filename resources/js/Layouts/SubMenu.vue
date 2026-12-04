<template>
  <div
    v-if="hasAccess(menu.access, $page.props.currentUser.role.permissions)"
    class="mb-0.5"
  >
    <a
      href="javascript:;"
      class="nav-item cursor-pointer"
      :class="{
        'nav-item--active': menu.active,
        'nav-item--compact': collapsed,
      }"
      :title="collapsed ? menu.text : null"
      @click.prevent="collapsed ? $emit('expand') : (openMenu = !openMenu)"
    >
      <span class="shrink-0 w-5 h-5 flex items-center justify-center">
        <menu-icon :uniqid="menu.uniqid" />
      </span>
      <span v-if="!collapsed" class="flex-1 truncate">{{ menu.text }}</span>
      <svg
        v-if="!collapsed"
        xmlns="http://www.w3.org/2000/svg"
        class="w-4 h-4 shrink-0 text-ink-faint transition-transform duration-200"
        :class="{ 'rotate-180': openMenu || forceOpen }"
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
    </a>

    <TransitionSlide :show="(openMenu || forceOpen) && !collapsed">
      <ul class="mt-0.5 ml-4 pl-3 border-l border-hairline space-y-0.5">
        <li v-for="submenu in menu.children" :key="submenu.uniqid">
          <div v-if="!submenu.children">
            <Link
              v-if="
                hasAccess(
                  submenu.access,
                  $page.props.currentUser.role.permissions,
                )
              "
              :href="submenu.route === '#' ? '#' : route(submenu.route)"
              :class="{
                'flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors duration-150': true,
                'text-primary font-semibold bg-primary-tint': submenu.active,
                'text-ink-muted hover:text-ink hover:bg-canvas':
                  !submenu.active,
              }"
            >
              <span
                class="w-1.5 h-1.5 rounded-full shrink-0"
                :class="submenu.active ? 'bg-primary' : 'bg-ink-faint'"
              ></span>
              <span class="truncate">{{ submenu.text }}</span>
            </Link>
          </div>
          <div v-else>
            <ChildSubMenu :submenu="submenu" />
          </div>
        </li>
      </ul>
    </TransitionSlide>
  </div>
</template>

<script>
import { ref, onMounted } from "vue";
import { usePage, Link } from "@inertiajs/vue3";
import TransitionSlide from "@/Transitions/Slide.vue";
import TransitionRotate from "@/Transitions/Rotate.vue";
import ChildSubMenu from "@/Layouts/ChildSubMenu.vue";
import MenuIcon from "@/Components/MenuIcon.vue";

export default {
  name: "SubMenu",
  components: {
    Link,
    TransitionSlide,
    TransitionRotate,
    ChildSubMenu,
    MenuIcon,
  },
  props: {
    menu: {
      type: Object,
    },
    collapsed: { type: Boolean, default: false },
    /* While the sidebar search has a query, every group it kept is open:
       its children are the results. */
    forceOpen: { type: Boolean, default: false },
  },
  emits: ["expand"],
  setup(props) {
    let openMenu = ref(false);
    let openSubMenu = ref(false);

    onMounted(() => {
      ((openMenu.value = props.menu.open),
        (openSubMenu.value = props.menu.open));
    });

    return {
      openMenu,
      openSubMenu,
    };
  },
};
</script>
