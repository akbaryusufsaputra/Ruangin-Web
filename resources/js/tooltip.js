/*
 * One custom tooltip for the whole app, in place of the browser's own.
 *
 * Any element with a `title` gets it — the icon buttons in every table, the
 * sidebar while it is collapsed to icons — so no page has to opt in, and a
 * new button only needs the `title` it would have had anyway. Delegated from
 * `document` rather than a directive per element, because there are hundreds
 * of them across the pages and every one already carries a title.
 *
 * While the tooltip shows, the `title` attribute is moved aside so the native
 * one does not appear on top, and it is put back on leave. Put back, not
 * dropped: Vue still believes the attribute is there, and a sidebar that
 * expands sets it to null — which only works if the attribute exists to be
 * removed.
 *
 * `data-tooltip-placement="right"` on the element or an ancestor puts it to
 * the side instead of above, which is what the collapsed sidebar wants.
 */

const SHOW_DELAY = 200;
const GAP = 8;
const MARGIN = 8;

let tip = null;
let current = null;
let stashed = null;
let timer = null;

function element() {
  if (!tip) {
    tip = document.createElement("div");
    tip.id = "app-tooltip";
    tip.className = "app-tooltip";
    tip.setAttribute("role", "tooltip");
    document.body.appendChild(tip);
  }

  return tip;
}

function place(target) {
  const box = target.getBoundingClientRect();
  const placement = target.closest("[data-tooltip-placement]")?.dataset.tooltipPlacement ?? "top";
  const width = tip.offsetWidth;
  const height = tip.offsetHeight;

  let side = placement;
  let top;
  let left;

  if (side === "right") {
    top = box.top + box.height / 2 - height / 2;
    left = box.right + GAP;
  } else {
    /* Above unless there is no room, then below. */
    side = box.top - height - GAP < MARGIN ? "bottom" : "top";
    top = side === "top" ? box.top - height - GAP : box.bottom + GAP;
    left = box.left + box.width / 2 - width / 2;
  }

  left = Math.min(Math.max(left, MARGIN), window.innerWidth - width - MARGIN);
  top = Math.min(Math.max(top, MARGIN), window.innerHeight - height - MARGIN);

  tip.dataset.side = side;
  tip.style.top = `${top}px`;
  tip.style.left = `${left}px`;
}

function show(target) {
  const text = target.getAttribute("title");

  if (!text) {
    return;
  }

  current = target;
  stashed = text;
  target.removeAttribute("title");
  target.setAttribute("aria-describedby", "app-tooltip");

  timer = window.setTimeout(() => {
    if (current !== target || !target.isConnected) {
      return;
    }

    const box = element();
    box.textContent = text;
    box.classList.add("is-visible");
    place(target);
  }, SHOW_DELAY);
}

function hide() {
  window.clearTimeout(timer);

  if (current) {
    if (!current.hasAttribute("title") && stashed) {
      current.setAttribute("title", stashed);
    }
    current.removeAttribute("aria-describedby");
  }

  current = null;
  stashed = null;
  tip?.classList.remove("is-visible");
}

export function installTooltips() {
  const hoverable = window.matchMedia("(hover: hover)").matches;

  if (hoverable) {
    document.addEventListener("mouseover", (event) => {
      if (current && current.contains(event.target)) {
        return;
      }

      hide();

      const target = event.target.closest?.("[title]");

      if (target) {
        show(target);
      }
    });

    document.addEventListener("mouseout", (event) => {
      if (!event.relatedTarget) {
        hide();
      }
    });
  }

  /* Keyboard users get it on focus — only a visible focus, so a mouse click
     on a button does not leave a tooltip hanging after the pointer moves. */
  document.addEventListener("focusin", (event) => {
    const target = event.target.closest?.("[title]");

    if (target && target.matches(":focus-visible")) {
      hide();
      show(target);
    }
  });

  document.addEventListener("focusout", (event) => {
    if (current && current.contains(event.target)) {
      hide();
    }
  });

  document.addEventListener("mousedown", hide);
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
      hide();
    }
  });
  window.addEventListener("scroll", hide, true);
  window.addEventListener("resize", hide);

  /* An Inertia visit swaps the page under a hovered element without any
     mouse event. */
  document.addEventListener("inertia:start", hide);
}
