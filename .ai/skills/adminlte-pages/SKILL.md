---
name: adminlte-pages
description: Use when creating or changing an Inertia page or a shared Vue component of the suite-manager with AdminLTE 4 for Vue (@adminlte/vue, Bootstrap 5.3).
---

# AdminLTE pages

- One persistent layout `resources/js/Layouts/AppLayout.vue`: AdminLTE app shell, dark
  sidebar on the left (always), top bar with breadcrumb and the signed-in user, content
  area. Sidebar items depend on the user's role (props shared by
  `HandleInertiaRequests`): Démos (its page has the "Créer une démo" button); Administration (Serveurs,
  Utilisateurs) for people with the matching permission only.
- Every page wraps its content in `resources/js/Components/PageContent.vue` (not
  `LteAppContent`): title, breadcrumb under it, page-wide buttons on the right at the
  title's level (`actions` slot). Lists too: their main button (e.g. Inviter un
  utilisateur) goes there; a list split by status (Actifs / Désactivés) shows it as `framed-tabs`
  with the count in each tab title, like the form tabs. Frames use
  `--app-frame-border` and `.framed-tabs` (AppLayout), never the theme outline.
- Pages in `resources/js/Pages/<Domain>/<Name>.vue`, `<script setup lang="ts">`, props
  typed from the resources. Use AdminLTE components (cards, small boxes, badges, forms,
  tables) before writing markup; plain Bootstrap 5.3 classes otherwise. No Tailwind.
- Lists: DataTables 3 (no jQuery) through `resources/js/Components/DataTable.vue`, which
  sets the Bootstrap 5 styling and the French texts (`lang/fr/common.php`). Every list is
  processed on the server, whatever its size: the page gets only its counts (tabs); the
  rows come from a `<domain>.data` route (GET) whose Form Request extends
  `App\Http\Requests\DataTableRequest` (pages of 100 rows at most, sortable columns
  whitelisted by public name, the list's filters in `filterRules()`), an action
  `List<Things>` that searches (every word), sorts and pages in the database, and
  `$request->respond()` with a resource collection. Columns sent for sorting carry a
  `name`; filters go in the `params` prop (the table reloads when they change); after an
  action on a row, call the table's `reload()`. Cells with typed-in text use
  `DataTablesCore.render.text()` (DataTables writes HTML); badges and buttons are Vue
  slots wired by `render: { display: '#slot' }`.
- Forms: Inertia `useForm`, errors shown under each field, labels and help texts from
  `lang/fr`, real `<label for>` on every input, buttons at least 40 px high. Layout:
  `resources/js/Components/FormLayout.vue` (it includes PageContent): the form-wide
  buttons (Annuler, then the main action) at the title's level; below, bordered tabs (`resources/js/Components/FormTab.vue`, AdminLTE's
  `LteTabs`), the first one "Informations générales" (`common.form.general_tab`, id
  `general`); each tab holds sub-cards (`LteCard` in `col-lg-6` or `col-12`) grouping
  the fields. An action that concerns one sub-card only goes in that card's header (tools
  slot), never at the bottom of the page.
- Every visible string through `trans()`; dates and numbers formatted in French.
- The mockups (https://claude.ai/artifact/1qTiS6RUnN1yVqzAQRaHaC) are a starting point:
  same screens and content, AdminLTE's own look wins on details.
