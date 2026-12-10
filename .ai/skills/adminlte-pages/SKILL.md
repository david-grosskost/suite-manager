---
name: adminlte-pages
description: Use when creating or changing an Inertia page or a shared Vue component of the suite-manager with AdminLTE 4 for Vue (@adminlte/vue, Bootstrap 5.3).
---

# AdminLTE pages

- One persistent layout `resources/js/Layouts/AppLayout.vue`: AdminLTE app shell, dark
  sidebar on the left (always), top bar with breadcrumb and the signed-in user, content
  area. Sidebar items depend on the user's role (props shared by
  `HandleInertiaRequests`): Démos, Créer une démo; Administration (Serveurs,
  Utilisateurs) for administrators only.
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
  sets the Bootstrap 5 styling and the French texts (`lang/fr/common.php`). The
  controller sends the whole list (resource collection); sorting, search and pages run in
  the browser. Cells with typed-in text use `DataTablesCore.render.text()` (DataTables
  writes HTML); badges and buttons are Vue slots wired by `render: { display: '#slot' }`,
  so sorting and search still use the plain value. Dates get a numeric sort key from the
  resource. Server-side processing only if a list grows to thousands of rows.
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
