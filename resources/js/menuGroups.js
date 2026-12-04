import { hasAccess } from "@/mixins";

/*
 * Turns the flat `mainMenu` prop into the groups the sidebar draws.
 *
 * config/main-menu.php lists section headings inline with the entries they
 * head, because a nested shape would make `prepare_main_menu()` walk one level
 * deeper for no gain. Grouping is therefore a view concern, and it lives here
 * so the desktop sidebar and the mobile "More" sheet cannot drift apart.
 *
 * A group whose every entry is out of reach for the current role is dropped
 * whole, so a heading never sits above nothing.
 */
export function groupMenu(menu, permissions) {
  const groups = [];
  let current = { section: null, items: [] };

  (menu || []).forEach((entry) => {
    if (entry.type === "section") {
      if (current.items.length) {
        groups.push(current);
      }
      current = { section: entry, items: [] };
      return;
    }

    current.items.push(entry);
  });

  if (current.items.length) {
    groups.push(current);
  }

  return groups.filter((group) =>
    group.items.some((item) => hasAccess(item.access, permissions)),
  );
}

/*
 * Narrows grouped menu to what matches the sidebar search. Case-insensitive,
 * on the text the reader sees:
 *
 * - a section heading that matches keeps its whole section;
 * - an entry that matches keeps all of its children;
 * - otherwise a group stays only for its matching children (a grandchild
 *   match keeps its parent child), and only those are shown.
 *
 * Unreachable entries are dropped *before* matching, so a search can never
 * surface a menu the role cannot open. Shared by the desktop sidebar and the
 * mobile "More" sheet for the same reason groupMenu() is.
 */
export function searchMenuGroups(groups, query, permissions) {
  const needle = (query || "").trim().toLowerCase();

  if (!needle) {
    return groups;
  }

  const hit = (text) => (text || "").toLowerCase().includes(needle);
  const reachable = (item) => hasAccess(item.access, permissions);

  return groups
    .map((group) => {
      const items = group.items.filter(reachable);

      if (group.section && hit(group.section.text)) {
        return { ...group, items };
      }

      return {
        ...group,
        items: items
          .map((item) => {
            if (hit(item.text)) {
              return item;
            }

            const children = (item.children || []).filter(
              (child) =>
                reachable(child) &&
                (hit(child.text) ||
                  (child.children || []).some((grand) => reachable(grand) && hit(grand.text))),
            );

            return children.length ? { ...item, children } : null;
          })
          .filter(Boolean),
      };
    })
    .filter((group) => group.items.length);
}

/* The first page a search result leads to — what Enter opens. */
export function firstMenuRoute(groups, permissions) {
  for (const group of groups) {
    for (const item of group.items) {
      if (!hasAccess(item.access, permissions)) continue;
      if (!item.children && item.route && item.route !== "#") return item.route;

      const child = (item.children || []).find(
        (entry) => hasAccess(entry.access, permissions) && entry.route && entry.route !== "#",
      );
      if (child) return child.route;
    }
  }

  return null;
}
