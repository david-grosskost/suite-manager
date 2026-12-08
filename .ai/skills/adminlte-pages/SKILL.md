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
- Pages in `resources/js/Pages/<Domain>/<Name>.vue`, `<script setup lang="ts">`, props
  typed from the resources. Use AdminLTE components (cards, small boxes, badges, forms,
  tables) before writing markup; plain Bootstrap 5.3 classes otherwise. No Tailwind.
- Lists: AdminLTE/Bootstrap tables, server-side pagination and search through Inertia;
  no DataTables unless a screen really needs it.
- Forms: Inertia `useForm`, errors shown under each field, labels and help texts from
  `lang/fr`, real `<label for>` on every input, buttons at least 40 px high.
- Every visible string through `trans()`; dates and numbers formatted in French.
- The mockups (https://claude.ai/artifact/1qTiS6RUnN1yVqzAQRaHaC) are a starting point:
  same screens and content, AdminLTE's own look wins on details.
