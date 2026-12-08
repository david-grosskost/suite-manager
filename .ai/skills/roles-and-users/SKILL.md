---
name: roles-and-users
description: Use when touching sign-in, roles, permissions or the user management screens of the suite-manager (Laratrust 9).
---

# Roles and users

- Roles (seeded, not editable in the UI at first): `administrator`, `developer`,
  `consultant`, `salesperson`. Permissions per capability (`demos.view-own`,
  `demos.view-all`, `demos.create`, `demos.delete`, `servers.manage`, `users.manage`…),
  assigned to roles in a seeder: the code checks permissions, never role names.
- A salesperson sees and acts on their own demos; administrators see all.
- No public sign-up: an administrator creates the account (name, e-mail, role) and the
  person sets their password from an e-mail link. Accounts are deactivated, not deleted,
  so the history of who created what stays.
- User management screen: list (name, e-mail, role, active, last sign-in), create, change
  role, deactivate or reactivate. An administrator cannot deactivate themselves.
- Sign-in with a GitHub account is planned for chantier 9: keep authentication behind
  Laravel's guards so it can be added without rewriting.
