<template>
  <div>
    <a
      v-if="hasAccess(submenu.access, $page.props.currentUser.role.permissions)"
      href="javascript:;"
      :class="{
        'flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-all duration-150 cursor-pointer': true,
        'text-white font-semibold': submenu.active,
        'text-white/60 hover:text-white hover:bg-white/10': !submenu.active,
      }"
      @click.prevent="openSubMenu = !openSubMenu"
    >
      <span
        class="w-1.5 h-1.5 rounded-full shrink-0"
        :class="submenu.active ? 'bg-white' : 'bg-white/40'"
      ></span>
      <span class="flex-1 truncate">{{ submenu.text }}</span>
      <svg
        xmlns="http://www.w3.org/2000/svg"
        class="w-3.5 h-3.5 shrink-0 text-white/40 transition-transform duration-200"
        :class="{ 'rotate-180': openSubMenu }"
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

    <TransitionSlide :show="openSubMenu">
      <ul class="mt-0.5 ml-3 pl-3 border-l border-white/20 space-y-0.5">
        <li v-for="subsubmenu in submenu.children" :key="subsubmenu.uniqid">
          <Link
            v-if="
              hasAccess(
                subsubmenu.access,
                $page.props.currentUser.role.permissions,
              )
            "
            :href="subsubmenu.route === '#' ? '#' : route(subsubmenu.route)"
            :class="{
              'flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-all duration-150': true,
              'text-white font-semibold bg-white/15': subsubmenu.active,
              'text-white/50 hover:text-white hover:bg-white/10':
                !subsubmenu.active,
            }"
          >
            <span
              class="w-1 h-1 rounded-full shrink-0"
              :class="subsubmenu.active ? 'bg-white' : 'bg-white/30'"
            ></span>
            <span class="truncate">{{ subsubmenu.text }}</span>
          </Link>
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

export default {
  name: "ChildSubMenu",
  components: {
    Link,
    TransitionSlide,
    TransitionRotate,
  },
  props: {
    submenu: {
      type: Object,
    },
  },
  setup(props) {
    let openSubMenu = ref(false);

    function scopedHeaderSlotName(uniqid) {
      return "icon-menu-" + uniqid;
    }
    onMounted(() => {
      openSubMenu.value = props.submenu.open;
    });

    return {
      openSubMenu,
      scopedHeaderSlotName,
    };
  },
};
</script>
