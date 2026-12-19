<template>
  <div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2">
      <div v-if="floors.length > 1" class="flex flex-wrap gap-1 rounded-lg bg-canvas p-1">
        <button
          v-for="(f, i) in floors"
          :key="f.id"
          type="button"
          class="rounded-md px-3 py-1.5 text-sm font-medium transition"
          :class="i === active ? 'bg-surface text-primary shadow-sm' : 'text-ink-muted hover:text-ink'"
          @click="selectFloor(i)"
        >
          {{ f.name }}
        </button>
      </div>
      <label class="ml-auto flex items-center gap-2 text-sm text-ink-muted">
        <input v-model="showLengths" type="checkbox" class="rounded border-hairline text-primary" />
        Ukuran dinding
      </label>
      <div class="flex gap-1">
        <button type="button" class="btn-secondary !px-3" title="Perbesar" @click="zoomBy(0.8)">+</button>
        <button type="button" class="btn-secondary !px-3" title="Perkecil" @click="zoomBy(1.25)">−</button>
        <button type="button" class="btn-secondary !px-3" title="Pas layar" @click="fit">Pas</button>
      </div>
    </div>

    <div
      class="relative overflow-hidden rounded-xl border border-hairline bg-white"
      :class="dragging ? 'cursor-grabbing' : 'cursor-grab'"
    >
      <p v-if="!floor || !floor.bounds" class="p-10 text-center text-sm text-ink-muted">Lantai ini belum punya ruangan.</p>
      <svg
        v-else
        ref="svg"
        class="block h-[520px] w-full touch-none select-none"
        :viewBox="viewBoxAttr"
        preserveAspectRatio="xMidYMid meet"
        @wheel.prevent="onWheel"
        @pointerdown="onDown"
        @pointermove="onMove"
        @pointerup="onUp"
        @pointerleave="onUp"
      >
        <defs>
          <pattern id="plan-grid" :width="1" :height="1" patternUnits="userSpaceOnUse">
            <path d="M 1 0 L 0 0 0 1" fill="none" stroke="#eef2f7" :stroke-width="0.01" />
          </pattern>
        </defs>
        <rect :x="view.x - view.w" :y="view.y - view.h" :width="view.w * 3" :height="view.h * 3" fill="url(#plan-grid)" />

        <!-- Room fills -->
        <polygon
          v-for="room in floor.rooms"
          :key="'fill-' + room.id"
          :points="room.polygon.map((p) => p.join(',')).join(' ')"
          fill="#fdf4f7"
          stroke="none"
        />

        <!-- Walls -->
        <g stroke="#1e293b" stroke-linecap="square">
          <line
            v-for="(w, i) in allWalls"
            :key="'w-' + i"
            :x1="w.x1" :y1="w.y1" :x2="w.x2" :y2="w.y2"
            :stroke-width="w.thickness"
          />
        </g>

        <!-- Columns -->
        <rect
          v-for="(c, i) in allColumns"
          :key="'c-' + i"
          :x="c.x - c.width / 2"
          :y="c.y - c.depth / 2"
          :width="c.width"
          :height="c.depth"
          :transform="`rotate(${c.rotation} ${c.x} ${c.y})`"
          fill="#475569"
        />

        <!-- Openings: cut the wall, then the symbol -->
        <g v-for="(o, i) in allOpenings" :key="'o-' + i">
          <line :x1="o.x1" :y1="o.y1" :x2="o.x2" :y2="o.y2" stroke="#ffffff" :stroke-width="o.thickness + 0.01" />
          <path :d="openingPath(o)" fill="none" :stroke="o.type === 'door' ? '#7c4a1e' : '#0284c7'" :stroke-width="stroke" />
        </g>

        <!-- Wall lengths -->
        <g v-if="showLengths" :font-size="font * 0.7" fill="#64748b" text-anchor="middle" dominant-baseline="middle">
          <text v-for="(l, i) in lengthLabels" :key="'l-' + i" :x="l.x" :y="l.y" :transform="`rotate(${l.angle} ${l.x} ${l.y})`">
            {{ l.text }}
          </text>
        </g>

        <!-- Room labels -->
        <g text-anchor="middle" dominant-baseline="middle">
          <g v-for="room in floor.rooms" :key="'t-' + room.id">
            <text :x="centroid(room)[0]" :y="centroid(room)[1] - font * 0.55" :font-size="font" font-weight="600" fill="#0f172a">
              {{ room.name }}
            </text>
            <text :x="centroid(room)[0]" :y="centroid(room)[1] + font * 0.6" :font-size="font * 0.8" fill="#64748b">
              {{ formatArea(room.area) }}
            </text>
          </g>
        </g>
      </svg>
      <p class="pointer-events-none absolute bottom-2 left-3 text-xs text-ink-faint">Scroll untuk zoom · seret untuk geser · ukuran dalam meter</p>
    </div>

    <div v-if="floor" class="flex flex-wrap gap-x-6 gap-y-1 text-sm text-ink-muted">
      <span>{{ floor.rooms.length }} ruangan</span>
      <span>Luas lantai {{ formatArea(floorArea) }}</span>
      <span>{{ doorCount }} pintu · {{ windowCount }} jendela</span>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from "vue";

const props = defineProps({ plan: { type: Object, required: true } });

const floors = computed(() => props.plan.floors ?? []);
const active = ref(Math.max(0, floors.value.findIndex((f) => f.rooms.length > 0)));
const floor = computed(() => floors.value[active.value] ?? null);
const showLengths = ref(false);

const allWalls = computed(() => floor.value?.rooms.flatMap((r) => r.walls) ?? []);
const allOpenings = computed(() => floor.value?.rooms.flatMap((r) => r.openings) ?? []);
const allColumns = computed(() => floor.value?.rooms.flatMap((r) => r.columns) ?? []);
const floorArea = computed(() => floor.value?.rooms.reduce((s, r) => s + r.area, 0) ?? 0);
const doorCount = computed(() => allOpenings.value.filter((o) => o.type === "door").length);
const windowCount = computed(() => allOpenings.value.filter((o) => o.type === "window").length);

// ---- view box (metres) ----
const view = reactive({ x: 0, y: 0, w: 10, h: 10 });
const viewBoxAttr = computed(() => `${view.x} ${view.y} ${view.w} ${view.h}`);
const span = computed(() => {
  const b = floor.value?.bounds;
  return b ? Math.max(b.max_x - b.min_x, b.max_y - b.min_y, 1) : 10;
});
const font = computed(() => Math.max(0.2, span.value * 0.034));
const stroke = computed(() => Math.max(0.01, span.value * 0.0025));

function fit() {
  const b = floor.value?.bounds;
  if (!b) return;
  const pad = span.value * 0.08 + 0.5;
  view.x = b.min_x - pad;
  view.y = b.min_y - pad;
  view.w = b.max_x - b.min_x + pad * 2;
  view.h = b.max_y - b.min_y + pad * 2;
}

function selectFloor(i) {
  active.value = i;
  fit();
}

function zoomBy(k, cx = view.x + view.w / 2, cy = view.y + view.h / 2) {
  const w = Math.min(Math.max(view.w * k, 0.5), span.value * 20);
  const h = (view.h * w) / view.w;
  view.x = cx - ((cx - view.x) * w) / view.w;
  view.y = cy - ((cy - view.y) * h) / view.h;
  view.w = w;
  view.h = h;
}

const svg = ref(null);
const dragging = ref(false);
let last = null;

function toWorld(e) {
  const pt = svg.value.createSVGPoint();
  pt.x = e.clientX;
  pt.y = e.clientY;
  const p = pt.matrixTransform(svg.value.getScreenCTM().inverse());
  return [p.x, p.y];
}

function onWheel(e) {
  const [x, y] = toWorld(e);
  zoomBy(e.deltaY > 0 ? 1.15 : 1 / 1.15, x, y);
}

function onDown(e) {
  dragging.value = true;
  last = toWorld(e);
  e.currentTarget.setPointerCapture?.(e.pointerId);
}

function onMove(e) {
  if (!dragging.value || !last) return;
  const [x, y] = toWorld(e);
  view.x -= x - last[0];
  view.y -= y - last[1];
}

function onUp() {
  dragging.value = false;
  last = null;
}

watch(floor, fit, { immediate: true });

// ---- drawing helpers ----
function centroid(room) {
  const pts = room.polygon.length ? room.polygon : room.walls.map((w) => [w.x1, w.y1]);
  if (!pts.length) return [0, 0];
  const x = pts.reduce((s, p) => s + p[0], 0) / pts.length;
  const y = pts.reduce((s, p) => s + p[1], 0) / pts.length;
  return [x, y];
}

const lengthLabels = computed(() =>
  allWalls.value
    .filter((w) => w.length >= 0.3)
    .map((w) => {
      const dx = w.x2 - w.x1;
      const dy = w.y2 - w.y1;
      const len = Math.hypot(dx, dy) || 1;
      const off = w.thickness / 2 + font.value * 0.55;
      let angle = (Math.atan2(dy, dx) * 180) / Math.PI;
      if (angle > 90) angle -= 180;
      if (angle < -90) angle += 180;
      return {
        x: (w.x1 + w.x2) / 2 - (dy / len) * off,
        y: (w.y1 + w.y2) / 2 + (dx / len) * off,
        angle,
        text: w.length.toLocaleString("id-ID", { maximumFractionDigits: 2 }),
      };
    }),
);

/** Same symbols as the app's "gambar kerja" view (sketch_canvas_painter.dart). */
function openingPath(o) {
  const vx = o.x2 - o.x1;
  const vy = o.y2 - o.y1;
  const w = Math.hypot(vx, vy);
  if (w < 0.01) return "";
  const u = [vx / w, vy / w];
  const left = [-u[1], u[0]];
  const half = o.thickness / 2;
  const m = (x, y) => `M ${x} ${y}`;
  const l = (x, y) => `L ${x} ${y}`;

  if (o.type === "window") {
    return [-0.35, 0, 0.35]
      .map((k) => `${m(o.x1 + left[0] * half * k, o.y1 + left[1] * half * k)} ${l(o.x2 + left[0] * half * k, o.y2 + left[1] * half * k)}`)
      .join(" ");
  }

  const side = o.swings_left ? left : [-left[0], -left[1]];
  if (o.style === "slidingDoor") {
    const off = [side[0] * half * 0.5, side[1] * half * 0.5];
    const a = `${m(o.x1 + off[0], o.y1 + off[1])} ${l(o.x1 + off[0] + u[0] * w * 0.6, o.y1 + off[1] + u[1] * w * 0.6)}`;
    const b = `${m(o.x2 - off[0], o.y2 - off[1])} ${l(o.x2 - off[0] - u[0] * w * 0.6, o.y2 - off[1] - u[1] * w * 0.6)}`;
    return `${a} ${b}`;
  }

  // Swinging door(s): from the wall face on the opening side.
  const s1 = [o.x1 + side[0] * half, o.y1 + side[1] * half];
  const s2 = [o.x2 + side[0] * half, o.y2 + side[1] * half];
  const leaves =
    o.style === "doubleDoor"
      ? [[s1, w / 2, 1], [s2, w / 2, -1]]
      : [o.hinge_at_end ? [s2, w, -1] : [s1, w, 1]];

  return leaves
    .map(([h, r, dir]) => {
      const closed = [h[0] + u[0] * r * dir, h[1] + u[1] * r * dir];
      const open = [h[0] + side[0] * r, h[1] + side[1] * r];
      const cross = (closed[0] - h[0]) * (open[1] - h[1]) - (closed[1] - h[1]) * (open[0] - h[0]);
      const sweep = cross > 0 ? 1 : 0;
      return `${m(h[0], h[1])} ${l(open[0], open[1])} ${m(closed[0], closed[1])} A ${r} ${r} 0 0 ${sweep} ${open[0]} ${open[1]}`;
    })
    .join(" ");
}

function formatArea(v) {
  return `${Number(v || 0).toLocaleString("id-ID", { maximumFractionDigits: 2 })} m²`;
}
</script>
