<template>
  <div class="flex flex-col space-y-4">
    <!-- Toolbar: search, quick filter, expand/collapse -->
    <div class="flex flex-col md:flex-row md:items-center gap-3">
      <div class="relative flex-1 min-w-0">
        <svg
          class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none text-ink-muted"
          xmlns="http://www.w3.org/2000/svg"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <input
          v-model="query"
          type="search"
          :placeholder="searchPlaceholder"
          class="w-full pl-9 rounded-xl border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink text-sm disabled:cursor-not-allowed disabled:bg-canvas transition-shadow"
          :disabled="disabled"
          @keydown.enter.prevent
        />
      </div>

      <div class="flex flex-row flex-wrap items-center gap-2">
        <button
          v-for="option in filterOptions"
          :key="option.value"
          type="button"
          :class="filter === option.value ? 'btn-primary btn-pill' : 'btn-secondary btn-pill'"
          @click.prevent="filter = option.value"
        >
          {{ option.label }}
          <span class="ml-1.5 opacity-75">{{ option.count }}</span>
        </button>
        <button
          type="button"
          class="text-sm font-medium text-primary hover:underline px-1"
          @click.prevent="setAllOpen(!allOpen)"
          :disabled="searching"
        >
          {{ allOpen ? "Collapse all" : "Expand all" }}
        </button>
      </div>
    </div>

    <p v-if="!visible.length" class="text-sm italic text-ink-faint py-6 text-center">
      <template v-if="query">No access right matches "{{ query }}".</template>
      <template v-else-if="filter === 'selected'">Nothing selected yet.</template>
      <template v-else-if="filter === 'unmapped'">Every access right here already belongs to a feature.</template>
      <template v-else>No access rights to choose from.</template>
    </p>

    <!-- Sections -->
    <section
      v-for="section in visible"
      :key="section.module"
      class="rounded-xl border border-hairline"
    >
      <div class="flex items-center gap-3 px-4 py-3">
        <input
          type="checkbox"
          :class="tickClass"
          :checked="stateOf(section.activities) === 'all'"
          :indeterminate.prop="stateOf(section.activities) === 'some'"
          :disabled="disabled"
          :aria-label="`Select every access right in ${section.module}`"
          @change="toggle(section.activities, $event.target.checked)"
        />
        <button
          type="button"
          class="flex-1 min-w-0 flex items-center gap-2 text-left"
          :aria-expanded="isOpen(section)"
          @click.prevent="toggleOpen(section)"
        >
          <span class="font-nav font-semibold text-ink truncate">{{ section.module }}</span>
          <span
            class="tnum text-xs"
            :class="countIn(section.all) ? 'text-primary font-semibold' : 'text-ink-faint'"
          >
            {{ countIn(section.all) }}/{{ section.all.length }}
          </span>
          <svg
            xmlns="http://www.w3.org/2000/svg"
            class="w-4 h-4 ml-auto shrink-0 text-ink-faint transition-transform duration-200"
            :class="{ 'rotate-180': isOpen(section) }"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
            stroke-width="2"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
          </svg>
        </button>
      </div>

      <div
        v-if="isOpen(section)"
        class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 px-4 pb-4"
      >
        <div
          v-for="module in section.modules"
          :key="module.module"
          class="rounded-xl bg-canvas p-3 flex flex-col space-y-2"
        >
          <label class="flex items-center gap-2 cursor-pointer">
            <input
              type="checkbox"
              :class="tickClass"
              :checked="stateOf(module.activities) === 'all'"
              :indeterminate.prop="stateOf(module.activities) === 'some'"
              :disabled="disabled"
              @change="toggle(module.activities, $event.target.checked)"
            />
            <span class="flex-1 min-w-0 font-medium text-sm text-ink truncate">{{ module.module }}</span>
            <span class="tnum text-xs text-ink-faint">
              {{ countIn(module.all) }}/{{ module.all.length }}
            </span>
          </label>

          <div class="flex flex-col space-y-1.5 pl-6">
            <label
              v-for="activity in module.activities"
              :key="activity.value"
              class="flex items-start gap-2 cursor-pointer"
              :title="activity.value"
            >
              <input
                type="checkbox"
                :class="[tickClass, 'mt-0.5']"
                :checked="selected.has(activity.value)"
                :disabled="disabled"
                @change="toggle([activity], $event.target.checked)"
              />
              <span class="min-w-0 text-sm">
                <span class="text-ink">{{ activity.label }}</span>
                <span
                  v-if="othersFor(activity.value).length"
                  class="block text-xs text-ink-faint truncate"
                >
                  Also in: {{ othersFor(activity.value).join(", ") }}
                </span>
              </span>
            </label>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";

/*
 * One role type's access-right tree — section › module › activity, the
 * shape of config/user-access*.php — as a searchable, collapsible checklist.
 * Shared by the Role form and the Feature form, so both pick permissions the
 * same way.
 *
 * Toggling a section or a module ticks what is *visible*: with a search
 * typed, "select" means the matches, not everything hidden behind them.
 */
const props = defineProps({
  tree: { type: Array, default: () => [] },
  modelValue: { type: Array, default: () => [] },
  /* With usedBy, the role type the keys are prefixed with ("type|value"). */
  type: { type: String, default: "" },
  /* `{ "type|permission": ["Other feature", …] }` — shows overlap and
     enables the Unmapped filter. */
  usedBy: { type: Object, default: null },
  disabled: { type: Boolean, default: false },
  searchPlaceholder: { type: String, default: "Search access rights…" },
});

const emit = defineEmits(["update:modelValue"]);

const tickClass =
  "form-tick appearance-none h-4 w-4 shrink-0 border border-hairline rounded-md checked:bg-primary checked:border-transparent indeterminate:bg-primary indeterminate:border-transparent focus:outline-none disabled:cursor-not-allowed disabled:bg-hairline";

const query = ref("");
const filter = ref("all");
const openState = ref({});

const selected = computed(() => new Set(props.modelValue));
const searching = computed(() => query.value.trim() !== "" || filter.value !== "all");

function othersFor(value) {
  return props.usedBy?.[`${props.type}|${value}`] ?? [];
}

function isUnmapped(value) {
  return !selected.value.has(value) && othersFor(value).length === 0;
}

const allActivities = computed(() =>
  props.tree.flatMap((section) => section.sub_module.flatMap((module) => module.activities)),
);

const filterOptions = computed(() => {
  const options = [
    { value: "all", label: "All", count: allActivities.value.length },
    { value: "selected", label: "Selected", count: countIn(allActivities.value) },
  ];

  if (props.usedBy) {
    options.push({
      value: "unmapped",
      label: "Unmapped",
      count: allActivities.value.filter((activity) => isUnmapped(activity.value)).length,
    });
  }

  return options;
});

function passesFilter(activity) {
  if (filter.value === "selected") return selected.value.has(activity.value);
  if (filter.value === "unmapped") return isUnmapped(activity.value);
  return true;
}

/* The tree as drawn: search and filter applied, with each level keeping its
   full list (`all`) for the counts. */
const visible = computed(() => {
  const needle = query.value.trim().toLowerCase();
  const hit = (text) => (text ?? "").toLowerCase().includes(needle);

  return props.tree
    .map((section) => {
      const sectionHit = needle !== "" && hit(section.module);

      const modules = section.sub_module
        .map((module) => {
          const moduleHit = sectionHit || (needle !== "" && hit(module.module));
          const activities = module.activities.filter(
            (activity) =>
              (needle === "" || moduleHit || hit(activity.label) || hit(activity.value)) &&
              passesFilter(activity),
          );

          return { module: module.module, all: module.activities, activities };
        })
        .filter((module) => module.activities.length);

      return {
        module: section.module,
        all: section.sub_module.flatMap((module) => module.activities),
        activities: modules.flatMap((module) => module.activities),
        modules,
      };
    })
    .filter((section) => section.modules.length);
});

function countIn(activities) {
  return activities.filter((activity) => selected.value.has(activity.value)).length;
}

function stateOf(activities) {
  const count = countIn(activities);
  if (count === 0) return "none";
  return count === activities.length ? "all" : "some";
}

function toggle(activities, on) {
  const next = new Set(props.modelValue);
  activities.forEach((activity) => (on ? next.add(activity.value) : next.delete(activity.value)));
  emit("update:modelValue", [...next]);
}

/* A short tree opens whole; a long one starts folded, its counts saying
   where the ticks are. A search or filter always opens what it found. */
const openByDefault = computed(() => props.tree.length <= 3);

function isOpen(section) {
  return searching.value || (openState.value[section.module] ?? openByDefault.value);
}

function toggleOpen(section) {
  openState.value = { ...openState.value, [section.module]: !isOpen(section) };
}

const allOpen = computed(() => props.tree.every((section) => isOpen(section)));

function setAllOpen(open) {
  openState.value = Object.fromEntries(props.tree.map((section) => [section.module, open]));
}
</script>
