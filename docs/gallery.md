# Gallery

Every image and video here was captured from the running Docker stack (`docker compose up --build`) with the seeded
demo data. Nothing is mocked and nothing is retouched. The app is dark by default; the light theme is one click on the
top-bar toggle.

## Videos (MP4, GitHub plays them in the file view)

1. [The app](media/demo.mp4), 1:43: sign in, search and filters, validation, Smart add, the board, the theme wipe, a
   refused admin page.
2. [The admin console](media/demo-admin.mp4), 1:18: everyone's dashboard, all tasks by owner, roles, the audit log,
   profile and preferences.
3. [Accounts, e-mail, API and database](media/demo-accounts-and-tools.mp4), 1:25: register, reset by e-mail through
   Mailpit, the 404 page, Swagger UI, phpMyAdmin, the Node and PostgreSQL variant.

## Sign in

| Dark (default) | Light |
|---|---|
| ![Sign in, dark](screenshots/login-dark.png) | ![Sign in, light](screenshots/login-light.png) |

The demo accounts have one-click buttons under the form.

## Dashboard

| Dark | Light |
|---|---|
| ![Dashboard, dark](screenshots/dashboard-dark.png) | ![Dashboard, light](screenshots/dashboard-light.png) |

Stat tiles that link to filtered lists, status and priority breakdowns, a 14-day completion chart, due-next and
recently-updated lists. Every chart also has a "View as table" for screen readers.

## Tasks

| List, dark | List, light |
|---|---|
| ![Task list, dark](screenshots/tasks-list-dark.png) | ![Task list, light](screenshots/tasks-list-light.png) |

| Board, dark | Board, light |
|---|---|
| ![Kanban board, dark](screenshots/tasks-board-dark.png) | ![Kanban board, light](screenshots/tasks-board-light.png) |

| A status filter applied | Edit drawer |
|---|---|
| ![Tasks filtered by status](screenshots/tasks-filtered-dark.png) | ![Edit task drawer](screenshots/task-drawer-dark.png) |

| Validation (client side, mirrored by the API) |
|---|
| ![Empty title rejected](screenshots/task-validation-dark.png) |

## Smart add

| Describe the task in a sentence | Review the parsed preview, then create |
|---|---|
| ![Smart add input](screenshots/smart-add-input-dark.png) | ![Smart add preview](screenshots/smart-add-dark.png) |

"next Friday" became a real due date and "high priority" became the priority. Claude does the parsing when
`ANTHROPIC_API_KEY` is set; an offline rule-based parser otherwise. See [ai-feature.md](ai-feature.md).

## Account

| Register | Register, validation shown |
|---|---|
| ![Register](screenshots/register-dark.png) | ![Register with validation errors](screenshots/register-validation-dark.png) |

| Forgot password | Choose a new password (the single-use link from the e-mail) |
|---|---|
| ![Forgot password](screenshots/forgot-password-dark.png) | ![Reset password](screenshots/reset-password-dark.png) |

| Profile and password |
|---|
| ![Profile](screenshots/profile-dark.png) |

## Roles and the admin console

| A regular user opening an admin URL | Users |
|---|---|
| ![403 page](screenshots/forbidden-dark.png) | ![Users](screenshots/admin-users-dark.png) |

| All tasks (with the owner column) | Audit log |
|---|---|
| ![All tasks](screenshots/admin-tasks-dark.png) | ![Audit log](screenshots/admin-audit-log-dark.png) |

| The admin dashboard, switched to "Everyone" | An unknown URL |
|---|---|
| ![Admin dashboard, everyone](screenshots/admin-dashboard-everyone-dark.png) | ![404 page](screenshots/not-found-dark.png) |

The 403 page is the UI half; the API refuses the same request on its own (see [architecture.md](architecture.md)).

## Phone

| Dashboard | Tasks | Navigation |
|---|---|---|
| ![Phone dashboard](screenshots/mobile-dashboard-dark.png) | ![Phone tasks](screenshots/tasks-mobile.png) | ![Phone navigation](screenshots/mobile-nav-dark.png) |

## The rest of the stack

| Swagger UI: the OpenAPI 3.1 contract (`GET /tasks` expanded) |
|---|
| ![Swagger UI](screenshots/swagger-ui-light.png) |

| phpMyAdmin: the schema (8 tables) | Mailpit: the password-reset e-mail |
|---|---|
| ![phpMyAdmin](screenshots/phpmyadmin-schema-light.png) | ![Mailpit](screenshots/mailpit-reset-email-light.png) |

Swagger UI is on http://localhost:8082 (`docker compose --profile tools up`), phpMyAdmin on http://localhost:8081 and
Mailpit on http://localhost:8025. The Node and PostgreSQL variant (`--profile node`, http://localhost:3001) is shown in
the [third video](media/demo-accounts-and-tools.mp4): it serves its own PostgreSQL data and accepts a token issued by the PHP API.
