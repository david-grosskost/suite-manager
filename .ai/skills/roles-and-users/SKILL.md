---
name: roles-and-users
description: Use when touching sign-in, roles, permissions or the user management screens of the suite-manager (Laratrust 9).
---

# Roles and users

- Roles (seeded, not editable in the UI at first): `administrator`, `salesperson`,
  `consultant`, `support`. Permissions per capability (`demos.view-own`,
  `demos.view-all`, `demos.create`, `demos.delete`, `servers.manage`, `users.manage`…),
  assigned to roles in a seeder: the code checks permissions, never role names.
- For now every role has every permission (decided on 2026-12-14); the rights of each one
  will be narrowed later in `RoleName::permissions()`.
- `demos.view-own` limits someone to their own demos; `demos.view-all` opens all of them.
- No public sign-up: an administrator creates the account (name, e-mail, role) and the
  person sets their password from an e-mail link. Accounts are deactivated, not deleted,
  so the history of who created what stays.
- User management screen: list (name, e-mail, role, active, last sign-in), create, change
  role, deactivate or reactivate. An administrator cannot deactivate themselves.
- Sign-in with a GitHub account is planned for chantier 9: keep authentication behind
  Laravel's guards so it can be added without rewriting.
