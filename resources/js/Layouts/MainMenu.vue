<template>
  <div>
    <div
      v-for="(group, index) in groups"
      :key="group.section ? group.section.uniqid : 'group-' + index"
      :class="index > 0 ? 'mt-4' : ''"
    >
      <!--
        Collapsed, there is no room for a heading, so the groups are separated
        by a rule instead — the reader still sees where one ends.
      -->
      <p v-if="group.section && !collapsed" class="nav-section">
        {{ group.section.text }}
      </p>
      <div
        v-else-if="group.section && collapsed && index > 0"
        class="mx-2 mb-3 border-t border-hairline"
      ></div>

      <ul class="space-y-0.5">
        <li v-for="menu in group.items" :key="menu.uniqid">
          <div>
            <Link
              v-if="
                !menu.children &&
                hasAccess(menu.access, $page.props.currentUser.role.permissions)
              "
              :href="menu.route === '#' ? '#' : route(menu.route)"
              class="nav-item"
              :class="{
                'nav-item--active': menu.active,
                'nav-item--compact': collapsed,
              }"
              :title="collapsed ? menu.text : null"
            >
              <span class="relative shrink-0 w-5 h-5 flex items-center justify-center">
                <menu-icon :uniqid="menu.uniqid" />
                <span
                  v-if="collapsed && badgeFor(menu)"
                  class="absolute -top-1 -right-1 w-2 h-2 rounded-full bg-primary"
                ></span>
              </span>
              <span v-if="!collapsed" class="flex-1 truncate">{{
                menu.text
              }}</span>
              <span v-if="!collapsed && badgeFor(menu)" class="nav-count">{{
                badgeFor(menu)
              }}</span>
            </Link>
            <SubMenu
              v-else-if="menu.children"
              :menu="menu"
              :collapsed="collapsed"
              :force-open="!!query.trim()"
              @expand="$emit('expand')"
            />
          </div>
        </li>
      </ul>
    </div>

    <p
      v-if="query.trim() && !groups.length && !collapsed"
      class="px-3 py-6 text-sm text-ink-muted text-center"
    >
      No menu matches "{{ query.trim() }}".
    </p>
  </div>
</template>

<script>
import { computed } from "vue";
import { usePage, Link } from "@inertiajs/vue3";
import SubMenu from "@/Layouts/SubMenu.vue";
import MenuIcon from "@/Components/MenuIcon.vue";
import { groupMenu, searchMenuGroups } from "@/menuGroups";

export default {
  name: "MainMenu",
  components: {
    Link,
    SubMenu,
    MenuIcon,
  },
  props: {
    collapsed: { type: Boolean, default: false },
    /* The sidebar search, owned by AdminLayout. */
    query: { type: String, default: "" },
  },
  emits: ["expand"],
  setup(props) {
    const page = usePage();

    const groups = computed(() =>
      searchMenuGroups(
        groupMenu(page.props.mainMenu, page.props.currentUser.role.permissions),
        props.query,
        page.props.currentUser.role.permissions,
      ),
    );

    /* A count shared per uniqid by HandleInertiaRequests (menuBadges). */
    function badgeFor(menu) {
      return page.props.menuBadges?.[menu.uniqid] || 0;
    }

    return {
      groups,
      badgeFor,
    };
  },
};
</script>
