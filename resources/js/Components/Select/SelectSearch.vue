<template>
  <div class="flex flex-col">
    <div class="relative" ref="anchor">
      <input
        :id="id"
        ref="input"
        type="text"
        class="w-full pr-8"
        :class="class"
        :style="style"
        :value="selectLabel"
        readonly
        @focus="showOptions()"
        :placeholder="placeholder"
        :disabled="disabled"
      />
      <svg
        v-show="clearable && modelValue != null && modelValue !== ''"
        xmlns="http://www.w3.org/2000/svg"
        width="14"
        height="14"
        fill="currentColor"
        class="w-3.5 h-3.5 absolute right-8 top-1/2 -translate-y-1/2 cursor-pointer text-ink-faint hover:text-ink-muted"
        viewBox="0 0 16 16"
        @click="clear()"
      >
        <path
          d="M8.086 2.207a2 2 0 0 1 2.828 0l3.879 3.879a2 2 0 0 1 0 2.828l-5.5 5.5A2 2 0 0 1 7.879 15H5.12a2 2 0 0 1-1.414-.586l-2.5-2.5a2 2 0 0 1 0-2.828l6.879-6.879zm2.121.707a1 1 0 0 0-1.414 0L4.16 7.547l5.293 5.293 4.633-4.633a1 1 0 0 0 0-1.414l-3.879-3.879zM8.746 13.547 3.453 8.254 1.914 9.793a1 1 0 0 0 0 1.414l2.5 2.5a1 1 0 0 0 .707.293H7.88a1 1 0 0 0 .707-.293l.16-.16z"
        />
      </svg>
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="14"
        height="14"
        fill="currentColor"
        class="w-3.5 h-3.5 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-ink-faint"
        viewBox="0 0 16 16"
      >
        <path
          fill-rule="evenodd"
          d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z"
        />
      </svg>
      <div v-show="show" class="fixed inset-0 z-40" @click="show = false"></div>
      <transition
        enter-active-class="transition duration-150 ease-out"
        enter-from-class="transform scale-95 opacity-0"
        enter-to-class="transform scale-100 opacity-100"
        leave-active-class="transition duration-75 ease-in"
        leave-from-class="transform scale-100 opacity-100"
        leave-to-class="transform scale-95 opacity-0"
      >
        <div
          v-show="show"
          ref="panel"
          class="absolute z-[56] w-full bg-white border border-hairline rounded-xl shadow-xl overflow-hidden"
          :class="
            dropUp
              ? 'bottom-full mb-1.5 origin-bottom'
              : 'top-full mt-1.5 origin-top'
          "
          style="min-width: 100%"
        >
          <div v-if="!disableSearch" class="px-3 pt-3 pb-2">
            <div class="relative">
              <input
                ref="searchInput"
                type="text"
                v-model="search"
                :placeholder="allowCreate ? 'Search or type a new one...' : 'Search...'"
                @keydown.enter.prevent="onEnter()"
                class="w-full pl-8 pr-3 py-2 text-sm text-ink placeholder-ink-faint border border-hairline rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-shadow"
              />
              <svg
                class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none text-ink-faint"
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                />
              </svg>
            </div>
            <p v-if="allowCreate" class="mt-1.5 text-xs text-ink-faint">
              Not listed? Type the name and press Enter to add it.
            </p>
          </div>
          <div
            v-show="dropdown.length === 0 && !canCreate"
            class="px-4 py-3 text-sm text-ink-faint text-center"
          >
            No results found.
          </div>
          <div
            v-show="canCreate"
            class="flex flex-col py-1 border-b border-hairline"
          >
            <span
              class="flex items-center justify-between gap-2 px-4 py-2.5 text-sm cursor-pointer transition-colors text-primary hover:bg-canvas font-medium"
              @click="onCreate()"
            >
              <span>+ Add "{{ search.trim() }}"</span>
              <kbd class="text-xs font-normal text-ink-faint">Enter</kbd>
            </span>
          </div>
          <div
            v-show="dropdown.length > 0"
            class="flex flex-col overflow-y-auto max-h-48 py-1"
          >
            <span
              v-for="option in dropdown"
              :key="option.value"
              class="px-4 py-2.5 text-sm cursor-pointer transition-colors"
              :class="
                option.value == modelValue
                  ? 'font-medium text-white'
                  : 'text-ink hover:bg-canvas'
              "
              :style="
                option.value == modelValue ? 'background-color:var(--color-primary)' : ''
              "
              @click="select(option)"
            >
              <slot name="option" :option="option">
                <span v-html="option[label]"></span>
              </slot>
            </span>
          </div>
        </div>
      </transition>
    </div>
  </div>
  <!--  -->
</template>

<script>
import _ from "lodash";
import { ref, computed, nextTick, watch, onBeforeUnmount } from "vue";

/* Breathing room kept between the panel and the edge of the viewport. */
const VIEWPORT_MARGIN = 8;

export default {
  name: "SelectSearch",
  props: {
    /* So a <label for> can point at the field the visitor clicks, rather than
       at the wrapper div the root element would otherwise take it. */
    id: {
      type: String,
      default: undefined,
    },
    modelValue: {
      type: [String, Number],
      default: "",
    },
    class: {
      type: [String, Object, Array],
    },
    style: {
      type: [String, Object, Array],
    },
    label: {
      type: String,
      default: () => "label",
    },
    disabled: {
      type: Boolean,
      default: () => false,
    },
    placeholder: {
      type: String,
    },
    disableSearch: {
      type: Boolean,
      default: () => false,
    },
    clearable: {
      type: Boolean,
      default: () => false,
    },
    allowCreate: {
      type: Boolean,
      default: () => false,
    },
    options: {
      type: Array,
      default: () => [],
    },
  },

  setup(props, { emit }) {
    const show = ref(false);

    const search = ref("");

    const anchor = ref(null);
    const panel = ref(null);
    const input = ref(null);
    const searchInput = ref(null);
    const dropUp = ref(false);

    /* Exposed so a parent can focus this field programmatically — e.g.
       jumping to the first invalid field after a failed submit. */
    function focus() {
      input.value?.focus();
    }

    /*
     * Opens upward when the panel would not fit below. Measures the rendered
     * panel rather than assuming a height, because it grows with the option
     * list and shrinks as the search filters it.
     */
    async function placePanel() {
      if (!show.value) {
        return;
      }

      await nextTick();

      if (!anchor.value || !panel.value) {
        return;
      }

      const rect = anchor.value.getBoundingClientRect();
      const panelHeight = panel.value.offsetHeight;
      const spaceBelow = window.innerHeight - rect.bottom - VIEWPORT_MARGIN;
      const spaceAbove = rect.top - VIEWPORT_MARGIN;

      /* Only flip when up is genuinely roomier — a cramped flip helps nobody. */
      dropUp.value = spaceBelow < panelHeight && spaceAbove > spaceBelow;
    }

    /* The anchor moves under the panel when either of these fires. */
    function watchViewport(active) {
      const method = active ? "addEventListener" : "removeEventListener";

      window[method]("resize", placePanel);
      window[method]("scroll", placePanel, true);
    }

    watch(show, (open) => {
      watchViewport(open);

      if (open) {
        placePanel();
      }
    });

    /* Filtering changes the panel height, so the side may need to change too. */
    watch(
      () => search.value,
      () => placePanel(),
    );

    onBeforeUnmount(() => watchViewport(false));

    const dropdown = computed(() => {
      if (search.value) {
        return _.filter(props.options, (opsi) => {
          return _.includes(
            _.toLower(opsi[props.label]),
            _.toLower(search.value),
          );
        });
      }
      return props.options;
    });

    /* Offered while nothing matches the search exactly, so "Chair" can still
       be added when "Chairman" is in the list. */
    const canCreate = computed(() => {
      const term = _.toLower(search.value.trim());
      return (
        props.allowCreate &&
        term !== "" &&
        !props.options.some((option) => _.toLower(option[props.label]) === term)
      );
    });

    const selectLabel = computed(() => {
      if (props.modelValue) {
        const obj = props.options.find(
          (option) => option.value == props.modelValue,
        );
        return obj?.selectedLabel ?? obj?.label ?? "";
      }
      return "";
    });

    function showOptions() {
      search.value = "";
      show.value = true;
      /* Straight into the search box, so typing filters without a second click. */
      nextTick(() => searchInput.value?.focus());
    }

    function select(option) {
      emit("update:modelValue", _.toString(option.value));
      emit("change");
      show.value = false;
    }

    function clear() {
      emit("update:modelValue", "");
    }

    function onCreate() {
      emit("create", search.value.trim());
      show.value = false;
      search.value = "";
    }

    /* Enter inside the search box never submits the surrounding form: it adds
       the typed name when that is on offer, otherwise picks the first match. */
    function onEnter() {
      if (canCreate.value) {
        onCreate();
      } else if (search.value && dropdown.value.length > 0) {
        select(dropdown.value[0]);
      }
    }

    return {
      onEnter,
      showOptions,
      search,
      show,
      dropdown,
      select,
      clear,
      onCreate,
      canCreate,
      selectLabel,
      anchor,
      panel,
      input,
      searchInput,
      dropUp,
      focus,
    };
  },
};
</script>
