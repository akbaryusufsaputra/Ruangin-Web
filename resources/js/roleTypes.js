import { h } from "vue";

/*
 * How each kind of role (roles.type) is drawn wherever roles are listed: the
 * sidebar's "Viewing as", the profile menu and the Profile page. One table,
 * so the three cannot describe the same role differently.
 */
export const ROLE_BLURBS = {
  Administrator: "Run the event",
  Faculty: "Sessions & abstract scoring",
  Participant: "Schedule, badge & invoices",
  Sponsor: "Register & manage members",
  Exhibitor: "Booth & orders",
};

/* One line icon per type, 24×24 at stroke 2 like MenuIcon. */
const ICON_PATHS = {
  Administrator: ["M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"],
  Faculty: ["M2 3h20", "M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3", "m7 21 5-5 5 5"],
  Participant: [
    "M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z",
    "M13 5v2",
    "M13 17v2",
    "M13 11v2",
  ],
  Sponsor: [
    "M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z",
    "M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2",
    "M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2",
    "M10 6h4",
    "M10 10h4",
    "M10 14h4",
    "M10 18h4",
  ],
  Exhibitor: [
    "M3 9l1.5-5h15L21 9",
    "M3 9a3 3 0 0 0 6 0a3 3 0 0 0 6 0a3 3 0 0 0 6 0",
    "M5 12v9h14v-9",
    "M10 21v-5h4v5",
  ],
};

export const RoleIcon = (props) =>
  h(
    "svg",
    {
      width: 15,
      height: 15,
      viewBox: "0 0 24 24",
      fill: "none",
      stroke: "currentColor",
      "stroke-width": 2,
      "stroke-linecap": "round",
      "stroke-linejoin": "round",
      "aria-hidden": "true",
    },
    (ICON_PATHS[props.type] ?? ICON_PATHS.Administrator).map((d) => h("path", { d })),
  );
RoleIcon.props = ["type"];
