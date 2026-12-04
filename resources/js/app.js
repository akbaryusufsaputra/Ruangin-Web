import "./bootstrap";
import "../css/app.css";
import { createApp, h } from "vue";
import { createInertiaApp } from "@inertiajs/vue3";
import {
  formatMoney,
  hasAccess,
  lang,
  formatDate,
  formatDateTime,
} from "./mixins";
import Multiselect from "vue-multiselect";
import Toast from "vue-toastification";
import "vue-toastification/dist/index.css";
import { installTooltips } from "./tooltip";

const titleEl = window.document.getElementsByTagName("title")[0];
const appName = titleEl ? titleEl.innerText : "Laravel";

const mixins = {
  methods: {
    route,
    formatMoney,
    hasAccess,
    lang,
    formatDate,
    formatDateTime,
  },
  components: {
    Multiselect,
  },
};

createInertiaApp({
  title: (title) => `${title} - ${appName}`,
  progress: {
    color: "#9B1B4A",
    showSpinner: true,
  },
  resolve: (name) => {
    const pages = import.meta.glob("./Pages/**/*.vue", { eager: true });
    return pages[`./Pages/${name}.vue`];
  },
  setup({ el, App, props, plugin }) {
    return createApp({ render: () => h(App, props) })
      .use(plugin)
      .use(Toast)
      .mixin(mixins)
      .mount(el);
  },
});

installTooltips();
