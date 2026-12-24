---
name: roles-and-users
description: Use when touching sign-in, roles, permissions or the user management screens of the Suite Manager (Laratrust 9).
---

# Roles and users

- Roles (seeded, not editable in the UI at first): `administrator`, `salesperson`,
  `consultant`, `support`. Permissions per capability (`demos.view-own`,
  `demos.view-all`, `demos.create`, `demos.delete`, `servers.manage`, `users.manage`…),
  assigned to roles in a seeder: the code checks permissions, never role names.
- The rights of each role are written out in full in `RoleName::permissions()` (table:
  `docs/utilisateurs.md`, « Les droits »). A new permission goes to the administrators only until its
  roles are chosen. `tests/Feature/Access` checks every role, every address and the data sent:
  a new route needs its line in `RouteAccessTest`.
- `demos.view-own` limits someone to their own demos; `demos.view-all` opens all of them.
- No public sign-up: an administrator creates the account (name, e-mail, role) and the
  person sets their password from an e-mail link. Accounts are deactivated, not deleted,
  so the history of who created what stays.
- User management screen: list (name, e-mail, role, active, last sign-in), create, change
  role, deactivate or reactivate. An administrator cannot deactivate themselves.
- Sign-in with a GitHub account is planned for chantier 9: keep authentication behind
  Laravel's guards so it can be added without rewriting.
