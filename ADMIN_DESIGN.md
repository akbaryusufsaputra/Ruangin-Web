# ADMIN_DESIGN.md — Med Expo admin panel design rules

> The binding reference for every screen under `/backend`. Read it before
> creating or changing an admin layout, page, table or form. Do not invent a
> new pattern: find the closest archetype below, copy it, and change only the
> data.
>
> Scope: `resources/js/Layouts/`, `resources/js/Pages/Admin/`,
> `resources/js/Components/`, and the `@layer components` block in
> `resources/css/app.css`. The public-facing frontend
> (`resources/js/Pages/Frontend/`, `routes/frontend.php`) is not covered here.

---

## 1. Non-negotiables

These are the rules that break the product when ignored, in the order they get
broken most often.

1. **No hex literals in components.** Every colour comes from a token in the
   `@theme` block of `resources/css/app.css`, used through its generated
   utility (`bg-primary`, `text-ink-muted`, `border-hairline`,
   `ring-primary/20`). One exception already in the tree —
   `bg-primary` avatars pass `background=9B1B4A` to `ui-avatars.com`, because a
   remote URL cannot read a CSS variable.
2. **No `slate-*`, `gray-*`, `zinc-*` or `neutral-*` utilities.** The greys are
   `canvas`, `surface`, `hairline`, `ink`, `ink-strong`, `ink-muted`,
   `ink-faint`. Using the generic palette means recolouring the product stops
   being a single edit.
3. **New component classes go inside `@layer components`.** Unlayered CSS
   outranks Tailwind utilities in the cascade, so an unlayered `.admin-input`
   would override a `pl-10` written on the same element. That is the bug that
   once drew the login field's icon on top of its placeholder text.
4. **Every page uses `AdminLayout`** and fills the `#breadcrumbs` and
   `#page-title` slots. A page without a `page-header` card looks like a
   different application.
5. **Every action is permission-gated** with
   `hasAccess('module.…', $page.props.currentUser.role.permissions)`, including
   the buttons inside a datatable row.
6. **Reuse before adding.** Check `resources/js/Components/` first — there is
   already a datatable, a modal, image/file upload, money, phone, date, time,
   colour picker, switch, searchable select and a Tiptap editor.
7. **Icons are inline SVG**, `stroke="currentColor"` or `fill="currentColor"`,
   sized with utilities. Copy the icon out of the nearest sibling page so the
   set stays visually consistent. The sidebar's `MenuIcon` is inline SVG too;
   `vue-material-design-icons` is installed but used only by the Tiptap
   toolbar in `Components/Input/TextEditor.vue`.
8. **Wrap a component reference in `markRaw`** before putting it in `data()` or
   a `ref` (for `<component :is>`). Vue otherwise proxies it as reactive state
   and the render churn restarts animations in a loop.

---

## 2. Tokens

All of these live in the `@theme` block at the top of
`resources/css/app.css`. That block is the only place a value is defined.

### Colour roles

| Role | Tokens | Means |
| --- | --- | --- |
| Wine — brand | `primary` `primary-dark` `primary-tint` `primary-wash` | Logo, primary action, active navigation, focus ring |
| Teal — accent | `accent` `accent-dark` `accent-tint` `accent-wash` | Success, live state, paid, chart series |
| Indigo | `brand-indigo` `brand-indigo-dark` `brand-indigo-tint` | Secondary action that must not compete with the brand |
| Amber | `warn` `warn-strong` `warn-tint` `warn-wash` | Pending, deadlines, attention without failure |
| Red | `danger` `danger-tint` `danger-wash` | Unpaid, destructive |
| Surfaces | `canvas` (page) `surface` (card) `hairline` (borders) | — |
| Ink | `ink` `ink-strong` `ink-muted` `ink-faint` | Body, headings, secondary text, hints |

Hex values are documented in `resources/css/app.css`; do not copy them into a
component.

### Shape and depth

| Token | Value | Used for |
| --- | --- | --- |
| `--radius-card` | `1rem` (`rounded-card`) | Cards, page header, notice, table wrapper |
| `--radius-control` | `0.75rem` (`rounded-control`, matches `rounded-xl`) | Inputs, buttons, dropdowns |
| `--shadow-card` | soft two-layer | Every resting card |
| `--shadow-lifted` | stronger | Hover/floating surfaces only |

Pills (`rounded-full` / `9999px`) are reserved for state: `status-pill`,
`badge-*`, `state-*`, `btn-outline`, `btn-pill`. A pill-shaped form input or a
square badge both read as a different design system.

### Typography

Three faces plus a mono, each with exactly one job. A face without a job gets
removed — that is what stops three families from reading as decoration.

| Token | Face | Job |
| --- | --- | --- |
| `--font-sans` (`font-sans`) | Poppins | Base. Body copy, headings, page titles, wordmark |
| `--font-nav` (`font-nav`) | Manrope | Chrome. Navigation, buttons, labels, table headers |
| `--font-data` | Geist | Figures and table cells, for its tabular numerals |
| `--font-mono` | Geist Mono | Identifiers — registration codes, tokens |

- `--font-nav` reaches components through `.nav-item`, `.sidebar-type` and the
  `.btn*` classes. Anything inside the sidebar inherits Manrope, so an element
  that must keep the base face there needs an explicit `font-sans`.
- `--font-data` reaches figures through `.tnum`, `.admin-table td`,
  `.admin-card table tbody td` and `.page-btn`. That third selector matters:
  the datatable renders a plain `<table>`, not `.admin-table`, so a rule aimed
  only at `.admin-table` never touches a real data column. Any new number
  display outside a table gets `class="tnum"`.
- The four families load from a `<link>` in `resources/views/app.blade.php`,
  not a CSS `@import`. Adding a weight means editing that link, and only
  weights actually painted get requested.

---

## 3. Layout skeleton

`resources/js/Layouts/AdminLayout.vue` owns the chrome. A page never draws its
own sidebar, top bar or flash message.

```
Desktop                              Mobile (< md)
┌───────────┬──────────────────────┐ ┌──────────────────────┐
│ sidebar   │ breadcrumb row       │ │ fixed header + avatar│
│ w-64      ├──────────────────────┤ ├──────────────────────┤
│ (w-20     │ flash alert          │ │ flash alert          │
│ collapsed)│ #page-title          │ │ #page-title          │
│           │ default slot         │ │ default slot         │
│ user card │                      │ ├──────────────────────┤
└───────────┴──────────────────────┘ │ bottom nav + "More"  │
```

What the layout already provides — never reimplement it in a page:

- Collapsible desktop sidebar, persisted in `localStorage` under
  `medexpo.sidebar.collapsed`, wrapped in `try/catch` because private windows
  throw.
- Mobile fixed header, bottom navigation, and the "More" bottom sheet built
  from `$page.props.mainMenu`.
- Breadcrumb row (desktop only), overridable through the `#breadcrumbs` slot.
- Flash alert rendered from `$page.props.flash.alertMessage` /
  `alertState` (`success` `error` `warning` `info`). Controllers flash it;
  pages do not draw their own banner for a redirect result. `vue-toastification`
  stays for client-side, non-redirect feedback.
- Content padding: `p-4 md:px-6 md:pt-3 md:pb-6 pt-18 pb-24`. The mobile top
  and bottom padding clears the fixed header and bottom nav — do not remove it.

Menu entries come from `config/main-menu.php`; permissions from
`config/user-access.php`. A page never hardcodes a menu item.

### 3.1 Sidebar menu

The sidebar is grouped, and the grouping is what keeps twenty-odd modules
findable. Five sections, ordered by how the event is actually run — what an
operator touches daily first, configuration later, the audit trail last:

| Section | Holds |
| --- | --- |
| Overview | Dashboard |
| Event | Abstract (group), Venue & Rooms (group), Program Book, Feedback |
| People | User, Participant Category, Board of Member, Division |
| Website | Site Menu, Gallery, Partner, Term & Service |
| System | Role, Feature, Edition, Setup Project, Settings (group), Activity Log |

Feature, Edition and Setup Project are vendor-only (`'vendor' => true` in
`config/main-menu.php`, `access => true`): `prepare_main_menu()` drops them
for anyone without `users.is_vendor`, and the `vendor` middleware guards their
routes. They carry no permission on purpose — see `EnsureVendor`.

The attendee's and the sponsor's own areas are sections in the same list, and
each is the whole sidebar for its role:

| Section | Holds |
| --- | --- |
| My Event | My Dashboard, My Schedule, My Orders |
| Buy | Buy Package, Buy Add-on, Hotel Reservation |
| Submissions | Abstract, Poster |
| My Sponsorship | Sponsor Dashboard, My Participants, Buy Additional Program, Assign Hotel, My Transactions |

The participant's three are split by intent: what they already hold, the
screens that create a new bill, and papers sent to the committee. My Orders is
a record of what was bought, so it sits under My Event, not Buy.

Rules for changing it:

- **Sections are entries**, not nesting: `type => 'section'` with a `uniqid`
  and `text`, sitting inline above the items it heads. `prepare_main_menu()`
  passes them through untouched.
- **Nest only at three items or more.** A section heading already groups; a
  dropdown holding two items just costs a click. That is why User and
  Participant Category sit flat under People while Abstract's four children
  live in a group.
- **Feedback has three children:** Question Feedback, Category Feedback and
  Report Feedback. Report summarizes parent categories and drills into existing
  form previews; Category Feedback remains the category-management screen.
- A group's `access` is the union of its children's permissions, so the whole
  group disappears once none of them is reachable.
- A section heading hides itself when every item under it is out of reach.
  That decision lives in `resources/js/menuGroups.js`, which both the desktop
  sidebar and the mobile "More" sheet call — put nothing menu-shaped in only
  one of the two.
- Collapsed, the sidebar has no room for headings, so groups are separated by
  a hairline rule instead.
- **Menu search** sits above the nav (`Layouts/MenuSearch.vue`) and in the
  mobile "More" sheet; both filter through `searchMenuGroups()` in
  `menuGroups.js`. A matching section heading keeps its section, a matching
  entry keeps its children, otherwise only matching children stay and their
  group is forced open (`SubMenu`'s `forceOpen`). Unreachable entries are
  removed before matching. Enter opens the first result, Esc clears,
  `Ctrl/⌘+K` or `/` focuses it on desktop; collapsed, it is an icon that
  expands the sidebar. The query is not persisted.
- **Every top-level `uniqid` needs an icon**: a branch in
  `resources/js/Components/MenuIcon.vue` and a matching
  `#icon-menu-{uniqid}` slot in `MainMenuContainer.vue`. Missing either one
  draws the question-mark fallback. Icons are 24×24 line drawings,
  `currentColor` at stroke-width 2, so the active state recolours them for
  free. Children are marked with a dot and need no icon.
- Two entries must not carry the same picture. Activity Log is a history
  arrow, not a second document icon, because Abstract and Term & Service are
  already documents.

---

## 4. Page archetypes

Four shapes cover every module: **Index** (table), **Create**, **Edit**, and
the **Form** partial the last two share. Copy from
`resources/js/Pages/Admin/DataMaster/AbstractCategory/` — it is the smallest
complete set — or from `HotelRoom/` when the module has a relation, or
`User/` when the form is long enough to need sections.

### 4.1 Page header

Every page opens with this block, in the `#page-title` slot. Title is
sentence-specific, subtitle is one short line saying what the data is for. The
same subtitle text repeats across a module's Index, Create and Edit.

```vue
<template #page-title>
  <header class="page-header">
    <div class="min-w-0">
      <h1 class="page-header__title">Master Abstract Category</h1>
      <p class="page-header__subtitle">Categories available for abstract submissions</p>
    </div>
    <span class="status-pill">Portal Live</span>
  </header>
</template>
```

Rules:

- Title prefixes: `Master {Thing}` on an Index, `Create {Thing}` and
  `Edit {Thing}` on the form pages.
- `<div class="min-w-0">` is required — without it a long title stops the
  header's flex row from wrapping.
- The `status-pill` appears on Index pages only. Create and Edit end at the
  title block.
- `<Head title="…" />` carries the module name, unprefixed.

### 4.2 Index page

Structure: `Head` → `#breadcrumbs` → `#page-title` → `<datatables>` →
`DialogModal` for delete → optionally a second `DialogModal` for filters.

```vue
<datatables
  ref="datatables"
  class="admin-card overflow-hidden p-5"
  :route-uri="route('admin.data-master.abstract-category.table')"
  v-model:columns="columns"
  table-class="w-full table-auto border-collapse"
  thead-class="bg-canvas text-ink-muted border-b border-hairline"
  search-class="border border-hairline bg-white text-ink placeholder-ink-faint rounded-xl px-4 py-2.5 pl-9 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-shadow"
  hover-class="group-hover:bg-canvas transition-colors"
  disable-rows-per-page
  reload-button-class="btn-secondary p-2.5"
  search-label="Search Abstract Category"
>
```

Those overrides are the house style and must be passed on every table —
`Datatables.vue`'s own prop defaults are the boilerplate's older look
(`bg-primary` reload button, different search padding). Pass the overrides
rather than editing the defaults, so the component stays shared.

Slots to fill, in the order they appear in the existing pages:

| Slot | Content |
| --- | --- |
| `#label.no-record` | `<div class="py-2">No data to display.</div>` |
| `#label.no-result` | `<div class="py-2">No data matches the search criteria.</div>` |
| `#icon.search` | magnifier SVG, `class="w-4 h-4 absolute left-2.5 top-3.5 pointer-events-none text-ink-muted"` |
| `#label.reload-button` | reload SVG, `w-4 h-4` |
| `#after.reload-button` | `FilterButton` (if the module filters) then the gated `btn-primary` "Add {Thing}" link |
| `#grid.content.body.action` | row actions for the mobile card grid |
| `#table.cell.content.action` | row actions for the desktop table |

The two action slots hold **identical** markup. The duplication is deliberate:
`grid="responsive"` renders cards below `md` and the table above it, and each
gets its own slot. Change one, change the other.

Add button, gated and icon-only on mobile:

```vue
<Link
  v-if="hasAccess('module.data-master.abstract-category.create', $page.props.currentUser.role.permissions)"
  :href="route('admin.data-master.abstract-category.create')"
  class="btn-primary"
>
  <div class="flex content-center items-center">
    <svg class="w-4 h-4 md:w-3 md:h-3 stroke-current" …>…</svg>
    <span class="hidden md:inline-flex ml-2">Add Abstract Category</span>
  </div>
</Link>
```

Row actions: `btn-icon text-primary` for edit, `btn-icon btn-icon--danger
text-danger` for delete, wrapped in
`<div class="flex flex-row justify-center gap-1">`. Both icons are 15×15
`stroke-width="2"` line icons. `btn-icon` hover already tints itself to match
the button's own colour, so no hover classes are added at the call site.

Past about four actions this stops working — a strip of bare icons becomes a
puzzle — and the row moves to one named action plus the overflow menu in
§6.1 instead.

Column definitions: a `ref([])` of objects. Keep the shape exactly as it is —
`#` first with `field: "rowIndex"`, data columns next, `action` last.

```js
{
  uniqid: "name",
  label: "Name",
  field: "name",
  sortable: false,
  sortOrder: "asc",
  align: "center",
  classes: "px-4 py-2 md:py-4 text-left md:text-center",
  headerClass: "text-center p-4",
}
```

Reload the table after a successful mutation with
`datatables.value.getData()`, not `router.reload()`.

### 4.3 Create and Edit pages

Both are thin: header, then one `admin-card` wrapping the shared form partial.
No page-level state, no submit logic.

```vue
<div class="admin-card">
  <abstract-category-form
    http-method="post"
    :action-uri="route('admin.data-master.abstract-category.store')"
  />
</div>
```

Edit passes `http-method="put"`, the update route, and the record. The form
partial converts that to a `POST` with `_method`, because a `PUT` cannot carry
a multipart file upload.

### 4.4 Form partial

`Form.vue` owns `useForm()`, validation display and submission. Its props are
always `httpMethod` (validated), `actionUri`, and the record (`default: () =>
null`), and it hydrates in `onMounted` when the record is present.

```js
function submit() {
  form
    .transform((data) => ({ ...data, _method: props.httpMethod }))
    .post(props.actionUri);
}
```

Layout: `<div class="flex flex-col space-y-4">` holding a
`grid grid-cols-1 md:grid-cols-2 gap-4`. One column on mobile, two from `md`.
A field that needs the full width takes `md:col-span-2`; a textarea or editor
usually does.

Footer, identical on every form:

```vue
<div class="flex flex-row justify-end space-x-4 mt-10">
  <Link
    class="px-5 py-2.5 font-medium text-sm text-ink-muted bg-hairline rounded-xl border border-hairline hover:bg-hairline focus:outline-none focus:ring-2 focus:ring-hairline disabled:cursor-not-allowed disabled:opacity-50 transition-colors"
    :href="route('admin.data-master.abstract-category.index')"
    :disabled="form.processing"
  >
    Back
  </Link>
  <button type="submit" class="btn-primary" :disabled="form.processing">Save</button>
</div>
```

Back on the left, Save on the right, `mt-10` above, and `form.processing`
disabling both.

**Long forms get sections.** Past roughly eight fields, group them the way
`User/Form.vue` does — outer spacing widens to `space-y-6` and each group is:

```vue
<section class="rounded-xl border border-hairline p-5 flex flex-col space-y-4">
  <div>
    <h3 class="font-nav font-semibold text-ink">Account</h3>
    <p class="text-sm text-ink-muted">How this person signs in.</p>
  </div>
  …fields…
</section>
```

A section is a bordered box with no shadow — the enclosing `admin-card`
already carries the elevation. Nesting a second `admin-card` inside one is
wrong.

### 4.5 Detail page

One record, read mostly and acted on occasionally: `Sponsor/Participant/Show.vue`,
`Admin/Sales/*/Show.vue`, `Admin/Participant/Detail.vue`. Not one of the
original four archetypes, but there are now enough of them to have a shape.

Header per §4.1, with the record's identifiers in the subtitle (`font-data`
for a number) and its state badges on the line below. The trailing slot holds
at most one `btn-primary` — and only when the page is *asking* for something,
not merely permitting it — then quiet controls, then the §6.1 menu.

A standing condition that changes what the page means goes **above every
card**, full width, before the first one. A rejection reason is the example:
found halfway down the page it is a detail, at the top it is the answer.

Body is `flex flex-col space-y-5`, or a `grid grid-cols-1 lg:grid-cols-3
gap-5` when there is a sidebar of smaller cards. Each card is one
`admin-card overflow-hidden` with a `border-b border-hairline px-6 py-4`
header strip and an `<h2 class="text-lg font-semibold text-ink">`. Field grids
inside are a `<dl>` with `dt` as
`text-xs font-semibold uppercase tracking-wider text-ink-muted` over a `dd`
of `mt-1 wrap-break-word text-ink`, and `"—"` for an empty value.

A field that cannot be edited is shown as text with a sentence explaining
why, not as a disabled input. A control that can never be enabled is worse
than its absence.

### 4.6 Tab row

A row of pills above a table or a list, narrowing it to one slice. Copy
`HistoryUploadFaculty/Index.vue` — it is the original and every other tab row
follows it.

```vue
<div class="flex flex-row flex-wrap gap-2 mb-4">
  <button
    v-for="tab in tabs"
    :key="tab.value"
    type="button"
    :class="active === tab.value ? 'btn-primary btn-pill' : 'btn-secondary btn-pill'"
    @click.prevent="select(tab.value)"
  >
    {{ tab.label }}
    <span class="ml-1.5 opacity-75">{{ tab.count }}</span>
  </button>
</div>
```

Fixed points:

- **`btn-primary btn-pill` active, `btn-secondary btn-pill` otherwise.** No
  bespoke padding, radius or colour: a tab row written by hand drifts from
  every other one within two screens.
- The count is optional, but when it is there it is a plain `<span>` inside
  the button at `opacity-75` — not a `badge`, which would put a pill inside a
  pill.
- **An "All" tab first** whenever the tabs are a filter rather than a set of
  views, so there is a way back to the unfiltered list.
- `@click.prevent`, because these sit inside a `<form>` often enough that a
  submit on click is a real bug.
- `mb-4` above a datatable; inside a `<section>` use
  `border-b border-hairline pb-3` instead, so the row reads as a heading for
  what follows rather than as a floating control.

**Counts are computed server-side**, against the same query the tab filters.
A tab that counts client-side counts only the page it can see, and then
disagrees with the list it is sitting on top of.

An active tab is **state, not an action**, so it does not count against the
"one `btn-primary` per view" rule in §6 — a screen may carry a filled tab and
a Save button at once.

Use tabs over a select inside the filter panel when the question is the one
the screen is opened with ("which of these are unpaid"). A filter whose
current value is hidden behind a modal answers that badly. Everything else
stays in the filter panel — and a value must not be in both, or the two can
disagree.

**One deliberate exception: the PIC Sponsor's three lists** (My
Participants, Buy Additional Program, Assign Hotel). At the organiser's
request their status tabs stay as shortcuts *and* the Filter menu also offers
Payment and Approval. The two combine with **AND**, and the tab counts are
taken by the server with the menu's filters applied (returned with every
table response), so a tab never shows a number the list cannot. The rules
live once, in `App\Services\Purchase\SponsorOrderListing`; the UI in
`Components/Sponsor/SponsorStatusTabs.vue` and `SponsorListFilter.vue`. Do
not copy this to other screens.

---

## 5. Form fields

### 5.1 The canonical field

Label, control, error — in that order, in a `flex flex-col space-y-2` wrapper.

```vue
<div class="flex flex-col space-y-2">
  <span class="font-medium text-ink">Name <span class="text-red-400">*</span></span>
  <input
    type="text"
    :class="{
      'rounded-xl border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink disabled:cursor-not-allowed disabled:bg-canvas transition-shadow': true,
      'border-red-400': form.errors.name,
    }"
    v-model="form.name"
    :disabled="form.processing"
  />
  <span v-if="form.errors.name" class="text-red-500 text-sm">{{ form.errors.name }}</span>
</div>
```

Fixed points:

- The required marker is `<span class="text-red-400">*</span>`, on required
  fields only.
- The control class is applied through the object syntax so the error class can
  be toggled beside it.
- Every control gets `:disabled="form.processing"`.
- The error line is `text-red-500 text-sm`, rendered only when the error
  exists. A hint line instead of an error is `text-xs italic text-ink-faint`
  (see the password field's "Leave blank to keep the current password").
- Padding and sizing come from `@tailwindcss/forms`, which is why the utility
  string carries no explicit `px`/`py`.

When a form has more than a handful of fields, lift the string to a constant
rather than repeating it, as `User/Form.vue` does:

```js
const inputClass =
  "rounded-xl border-hairline focus:ring-2 focus:ring-primary/20 focus:border-primary placeholder-ink-faint text-ink disabled:cursor-not-allowed disabled:bg-canvas transition-shadow";
```

```vue
:class="{ [inputClass]: true, 'border-red-400': form.errors.username }"
```

A `<textarea>` uses the same string prefixed with `w-full` and a `rows`
attribute (3 is the norm).

### 5.2 `.admin-input` and friends

`app.css` also defines `.admin-input`, `.admin-label` and `.form-error`. They
are the newer, shorter form and are used by `Auth/Login.vue`,
`Profile/Show.vue`, `Profile/Password.vue`, `PaymentGateway/Form.vue`,
`ProgramBook/Form.vue` and `TermService/Form.vue`. The utility-string pattern
above is used by the fourteen DataMaster forms.

Rule: **match the file you are editing.** Do not convert a form from one to
the other as a side effect of another change, and never mix both patterns in
one form. For a brand-new module, follow the utility-string pattern so it
matches its DataMaster neighbours.

### 5.3 Input components

Reach for these before writing an input by hand. Each accepts the class
binding above, so the field wrapper stays identical.

| Need | Component |
| --- | --- |
| Password with reveal | `Components/Input/Password.vue` |
| Single image, with existing preview | `Components/Input/ImageUpload.vue` |
| Multiple images | `Components/Input/ImageUploadMultiple.vue` |
| Any file | `Components/Input/FileUpload.vue` |
| Rupiah amount | `Components/Input/Money.vue` |
| Phone number | `Components/Input/PhoneNumber.vue` |
| Date / range / month-year | `Date.vue`, `RangeDate.vue`, `MonthYear.vue` (flatpickr) |
| Time (`HH:MM`; type it, pick hour/minute, or ↑/↓ by `minute-step`) | `Components/Input/Time.vue` — never `<input type="time">` |
| Boolean | `Components/Input/SwitchRadio.vue` |
| Colour | `Components/Input/ColorPicker.vue` |
| Rich text | `Components/Input/TextEditor.vue` (Tiptap v3) |
| Searchable / multi select | `Components/Select/SelectSearch.vue` (vue-multiselect) |
| Access rights (one role type's catalogue tree) | `Components/Permission/PermissionPicker.vue` — search, Selected/Unmapped filters, foldable sections, tri-state module ticks. Used by Role and Feature |

`ImageUpload`'s `v-model` holds a `File` only; the already-saved image is
passed separately through `:existing-src` and must be left out of the
`onMounted` hydration. It also takes `:has-error` rather than a class, and
`preview-class` for size.

`SwitchRadio` sits in a `flex items-center gap-3 h-10` row beside a
`text-sm text-ink-muted` label so it lines up with the inputs next to it.

vue-multiselect is restyled in `app.css` to match the tokens — wine highlight,
`primary-tint` tags, `hairline` border, `radius-control`. Do not add local
overrides.

---

## 6. Buttons

| Class | Use |
| --- | --- |
| `btn-primary` | The one committing action on a screen: Save, Add, Filter |
| `btn-accent` | Positive confirmation where teal carries meaning |
| `btn-indigo` | Secondary action that must not read as the brand action |
| `btn-outline` | Pill-shaped brand-outlined alternative action |
| `btn-secondary` | Quiet action on a surface: reload, Reset |
| `btn-danger` | Destructive confirmation, inside a modal |
| `btn-icon` | Bare 2rem square for table row actions |
| `btn-pill` | Combine with a variant to round it fully |

One `btn-primary` per view. A cancel/back control is the grey utility string
from the form footer, not a variant — it is deliberately not a `.btn-*` so it
never competes.

`btn-danger` is a tinted button, not a solid red one: destructive actions are
confirmed in a modal, so the button itself does not need to shout.

Every button carries `:disabled="form.processing"` when it submits. Focus rings
are already in the classes; do not add `focus:ring-*` at the call site.

### 6.1 The overflow menu

`Components/Menu/ActionMenu.vue` with `ActionMenuItem.vue` inside it. A
three-dot `btn-icon` trigger and a labelled panel.

Reach for it only when a row or header has **more than about four actions**.
Below that the flat icon strip in §4.2 is still right — a menu hides what a
row could simply show. `Sponsor/Participant` is the case it was built for: six
actions, of which up to two are only sometimes available.

The shape is **one named action beside the trigger, the rest inside**. The
visible one is whatever the record is actually waiting on, spelled out in
words; it is a `btn-primary` only when the screen is asking for it and a
`btn-secondary` when it is merely permitted. That keeps the one-`btn-primary`
rule above intact on a page that also has a menu.

Two things the component handles that a hand-rolled panel gets wrong:

- **It teleports to `<body>` and positions itself `fixed`** from the trigger's
  bounding box, flipping above when there is no room below. A datatable sits
  inside `admin-card overflow-hidden` *and* `Datatables.vue`'s own
  `overflow-x-auto`, so an absolutely-positioned panel is clipped twice and
  the menu on the last visible row never appears.
- **A disabled item stays rendered and says why**, through `reason`. Hiding an
  action answers "can I do this?" with silence, which reads as the feature not
  existing.

Both action slots still need it — `#table.cell.content.action` *and*
`#grid.content.body.action`, per §11.

---

## 7. Status vocabulary

Four families, and they are not interchangeable.

| Family | Shape | Meaning |
| --- | --- | --- |
| `status-pill` | pill with leading dot | Live system state next to a page title |
| `badge-{primary,success,warning,danger,neutral,indigo}` | pill | Classification of a row or record |
| `state-{paid,pending,unpaid}` | outlined pill | Payment status specifically |
| `tag` / `chip` | squared / small capsule | Category or package inside a cell; capsule beside a title |

Colour follows the palette roles from §2: teal for paid and success, amber for
pending, red for unpaid and destructive, wine for brand classification,
indigo for secondary classification. Never a green "unpaid" or a red "paid".

Stat cards (`stat-card`, `stat-card__head`, `__label`, `__icon`, `__value`,
`__meta`, plus `stat-bar` and the `tint-*` / `stat-card--*` variants) are for
dashboard-style summaries. `stat-card__value` already sets Geist with tabular
numerals.

`notice` is the amber attention banner with an icon, title, body and a
trailing action; it collapses the action to full width below `40rem`. Use it
for a standing condition on a page, not for the result of a request — a
request result is the layout's flash alert.

---

## 8. Modals

`Components/Modal/DialogModal.vue` is the only dialog. Two established uses.

### 8.1 Delete confirmation

Every Index page with a delete uses the same modal: centred column, amber
warning triangle at `w-20 h-20 text-yellow-500`, a sentence naming the thing
and saying the data cannot be restored, then Cancel (grey utility string) and
`btn-danger` Delete side by side.

```vue
<DialogModal :show="showModal" @close="showModal = false">
  <div class="flex flex-col space-y-4 p-10 items-center">
    <svg class="w-20 h-20 fill-current text-yellow-500" viewBox="0 0 128 128">…</svg>
    <p class="text-center md:text-lg">
      Are you sure you want to delete this Abstract Category? Deleted
      Abstract Category data cannot be restored.
    </p>
    …Cancel / Delete…
  </div>
</DialogModal>
```

Delete goes through `form.delete(route(…), { onSuccess })`, and `onSuccess`
resets the form, closes the modal and calls `datatables.value.getData()`.

### 8.2 Filter panel

Modules with filters put `FilterButton` in `#after.reload-button`, before the
Add button, and open a second `DialogModal`. That modal has a real header row
(`px-6 py-4 border-b border-hairline`, `text-base font-semibold text-ink-strong`
title, an ink-faint close ✕) and a `px-6 py-5 space-y-4` body of canonical
fields, closed by a `border-t border-hairline` divider and three buttons:
Cancel (grey utility string), `btn-secondary` Reset, `btn-primary` Filter.

`FilterButton` turns solid wine and shows a white count badge when
`filterCount > 0`; compute that count from the filter form's non-empty values
so the operator can see a filter is active without opening the panel.

---

## 9. Permissions in the UI

```vue
v-if="hasAccess('module.data-master.abstract-category.create', $page.props.currentUser.role.permissions)"
```

- `hasAccess` is a global mixin (`resources/js/mixins.js`); no import needed.
- Permission strings follow `module.{module}.{action}` and must exist in
  `config/user-access.php`.
- `$page.props.currentUser.role` is the **resolved active role** shared by
  `HandleInertiaRequests`, never a raw `last_active_role_id` lookup, and it is
  never null — a user with nothing usable gets a null-object role with empty
  permissions, so `role.permissions` is always safe to dereference.
- Gate the control, not just the route: a visible button that 403s is a bug.
- `prepare_main_menu()` does no filtering; the sidebar's own `hasAccess` calls
  do it, which is why the menu reshapes for free when a user switches role.

---

## 10. Responsive rules

`md` (768px) is the only breakpoint that matters — it switches the whole
chrome between the mobile shell and the sidebar shell.

- Forms: one column below `md`, two from `md`.
- Tables: `grid="responsive"` gives cards below `md`, table above. Both action
  slots must be filled.
- Button labels collapse on mobile: `hidden md:inline-flex ml-2` on the text,
  icon always visible, and the icon shrinks (`w-4 h-4 md:w-3 md:h-3`).
- Wide content scrolls inside its own container; the page body never scrolls
  horizontally.
- Never remove the layout's `pt-18 pb-24` mobile padding — it clears the fixed
  header and bottom nav.
- Long text next to a flexible sibling needs `min-w-0` and `truncate`.

---

## 11. Anti-patterns

Each of these has actually appeared in this codebase or its parent boilerplate.

- A hex literal or `slate-*`/`gray-*` utility in a component.
- A new component class written outside `@layer components`.
- A page drawing its own header bar, sidebar or flash banner.
- A second `admin-card` nested inside an `admin-card` — use the bordered
  `<section>` instead.
- Editing `Datatables.vue`'s prop defaults instead of passing the house-style
  overrides at the call site.
- Filling `#table.cell.content.action` and forgetting
  `#grid.content.body.action`, so mobile loses its row actions.
- Two `btn-primary` buttons competing on one screen. An active tab does not
  count — see §4.6.
- A tab row with its own padding, radius or colours instead of
  `btn-primary btn-pill` / `btn-secondary btn-pill` (§4.6).
- A tab count computed in the page: it counts the loaded page only, and then
  contradicts the list under it.
- The same filter offered both as a tab and as a field in the filter panel.
- A form control without `:disabled="form.processing"`.
- Mixing `.admin-input` and the utility-string pattern in one form.
- Hydrating an `ImageUpload` `v-model` with an existing URL instead of passing
  `:existing-src`.
- A component reference stored in a `ref` without `markRaw`.
- Adding a font weight without updating the `<link>` in `app.blade.php`.
- A new top-level menu entry without a `MenuIcon` branch and a matching slot
  in `MainMenuContainer.vue` — it renders as a question mark.
- Nesting a two-item dropdown in the sidebar when a section heading already
  groups those items.
- Reintroducing Indonesian column or prop names — the schema is English now
  (`name`, `permissions`, `phone_number`, `date_of_birth`, `address`).

---

## 12. Checklist for a new admin screen

1. Pick the nearest existing module and copy its `Index.vue`, `Create.vue`,
   `Edit.vue` and `Form.vue`.
2. Page header: `Master {Thing}` / `Create {Thing}` / `Edit {Thing}`, one-line
   subtitle repeated across all three, `status-pill` on the Index only.
3. Breadcrumbs supplied by the controller and passed to `<Breadcrumb />`.
4. Datatable: the house-style prop overrides, the seven standard slots, both action
   slots identical, `#` first and `action` last in `columns`.
5. Add / Edit / Delete each wrapped in `hasAccess` with a permission that
   exists in `config/user-access.php`.
6. Tabs, if the screen has them: `btn-primary btn-pill` /
   `btn-secondary btn-pill`, an "All" first, counts from the server (§4.6).
7. Form: one/two column grid, canonical field blocks, sections past ~8 fields,
   Back + Save footer with `mt-10`.
8. Delete confirmation uses the standard modal and reloads via
   `datatables.value.getData()`.
9. Every colour a token, every reusable input an existing component.
10. Check it at 375px wide: header, bottom nav, card rows, row actions, and the
    collapsed button labels.
11. Register the menu entry in `config/main-menu.php` under the right section
    (see §3.1), give a new top-level entry its `MenuIcon` branch and
    `MainMenuContainer.vue` slot, and run `php artisan ziggy:generate`.
