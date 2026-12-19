<template>
  <div class="relative h-[560px] overflow-hidden rounded-xl border border-hairline bg-canvas">
    <iframe
      ref="frame"
      :src="viewerSrc"
      title="Tampilan 3D proyek"
      class="block h-full w-full"
      allow="fullscreen"
      @load="tryLoad"
    />
    <div
      v-if="status !== 'loaded'"
      class="absolute inset-0 flex items-center justify-center bg-canvas/90 p-6 text-center text-sm"
      :class="status === 'error' ? 'text-danger' : 'text-ink-muted'"
    >
      {{ message }}
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";

/**
 * The app's own realistic 3D viewer (public/viewer3d, copied from sketyuk_app/assets/web_3d),
 * fed with the Scene3DData the app sent on sync. Same origin, so the page calls
 * window.SketYuk.load() inside the frame; the viewer answers with postMessage JSON.
 */
const props = defineProps({
  sceneUrl: { type: String, required: true },
  fileName: { type: String, default: "proyek-3d" },
});

const viewerSrc = "/viewer3d/index.html";
const frame = ref(null);
const status = ref("loading");
const message = ref("Memuat 3D…");
let started = false;

async function tryLoad() {
  const viewer = frame.value?.contentWindow?.SketYuk;
  if (started || !viewer) return;
  started = true;
  try {
    const res = await fetch(props.sceneUrl, { headers: { Accept: "application/json" }, credentials: "same-origin" });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    viewer.load(await res.text(), { quality: "auto" });
  } catch (e) {
    status.value = "error";
    message.value = `Data 3D gagal dimuat (${e.message}).`;
  }
}

function onMessage(e) {
  if (e.origin !== window.location.origin || e.source !== frame.value?.contentWindow) return;
  let msg;
  try {
    msg = typeof e.data === "string" ? JSON.parse(e.data) : e.data;
  } catch {
    return;
  }
  switch (msg?.type) {
    case "ready":
      tryLoad();
      break;
    case "loaded":
      status.value = "loaded";
      break;
    case "noWebGL2":
      status.value = "error";
      message.value = "Browser ini tidak mendukung WebGL2, jadi tampilan 3D tidak bisa dibuka.";
      break;
    case "error":
      if (status.value !== "loaded") {
        status.value = "error";
        message.value = `Tampilan 3D gagal: ${msg.message}`;
      }
      break;
    case "photo":
      if (typeof msg.dataUrl === "string" && msg.dataUrl.startsWith("data:image/")) {
        const a = document.createElement("a");
        a.href = msg.dataUrl;
        a.download = `${props.fileName}.png`;
        a.click();
      }
      break;
  }
}

onMounted(() => window.addEventListener("message", onMessage));
onBeforeUnmount(() => window.removeEventListener("message", onMessage));
</script>
