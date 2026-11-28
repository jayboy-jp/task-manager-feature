# UX specification: TaskFlow

The build contract for the React SPA: what the user sees and how it behaves. [frontend/README.md](../frontend/README.md) says how it is built, [openapi.yaml](openapi.yaml) is the API it talks to. Tokens, sizes and copy are exact so several people can build in parallel and ship one product. The product name lives in one constant (`APP_NAME` in `src/lib/brand.ts`).

**Direction.** Calm, content-first and high contrast: precise, warm and spacious. One accent (bright blue) for primary actions, selection and focus, on a navy-and-lavender frame (3.0). Every other colour means something (status, priority, urgency, error). Hairlines instead of heavy fills; motion only to explain a change.

## 1. Principles

1. **Four states everywhere.** Loading (a skeleton shaped like the final layout, never a lone spinner), empty (says why, offers the next action), error (what happened, Retry, request id), success (quiet confirmation).
2. **The server is the authority.** The UI hides what a role cannot do, but every 401, 403 and 409 is still handled. Hiding is UX, not security.
3. **State lives in the URL.** Tab, filters, sort, page, view and the open task are shareable, reload-safe and back-button friendly.
4. **Honest feedback.** Optimistic updates roll back visibly. AI output is a suggestion the user confirms, always labelled with its source.
5. **Keyboard first, never keyboard only.** Shortcuts accelerate, everything is reachable with Tab, drag has a non-drag path.
6. **No layout shift.** Skeletons match the final layout, and previous data stays on screen (dimmed) while a refetch runs.

## 2. Information architecture

| Path | Screen | Anonymous | User | Admin | Sidebar |
|---|---|---|---|---|---|
| `/login` `/register` `/forgot-password` `/reset-password?token=` | Auth screens | yes | redirect to app | redirect to app | none |
| `/dashboard` | Dashboard | to login | own stats | own stats, scope toggle "Everyone" | Workspace > Dashboard |
| `/tasks` `/tasks/new` `/tasks/:id` | My tasks and task drawer | to login | own tasks | own tasks | Workspace > Tasks |
| `/admin/tasks` (+ `/new`, `/:id`) | All tasks | to login | 403 page | everyone's tasks, owner column | Admin > All tasks |
| `/admin/users` | Users | to login | 403 page | yes | Admin > Users |
| `/admin/audit-log` | Audit log | to login | 403 page | yes | Admin > Audit log |
| `/profile` | Profile and settings | to login | yes | yes | user menu |
| `*` | 404 (inside the shell when signed in) | 404 | 404 | 404 | none |

`/` redirects to `/dashboard`, `/admin` to `/admin/users`. Sign-in returns to the `next` path (same-origin paths only). Admin-only UI is **hidden** for users (nav group, owner column, "Assign to", role and active controls, scope toggle); typing an admin URL renders the 403 page in place. The API answers `403` for another user's task, so `/tasks/:id` of someone else's task shows an in-drawer 403.

**Navigation.** Sidebar groups: *Workspace* (Dashboard, Tasks) and *Admin* (All tasks, Users, Audit log; admins only, shield icon). The "Hello, name" menu in the header opens: Profile, Keyboard shortcuts, Sign out. Fixed gradient header (65 px) on every signed-in page: wordmark left; page search, **Smart add** (Sparkles), **New task**, theme toggle and the account menu right.

## 3. Visual system

### 3.0 Visual identity

A premium navy-and-lavender dashboard look: a cool lavender-grey canvas, deep-navy chrome and white cards, with a single bright blue accent. It is original work (wordmark, icon, hero art and copy are TaskFlow's own); only the layout, palette, shapes and type scale of the owner's reference direction are followed.

- **Canvas and ink.** Canvas `#E9EBF4`, cards white, strong text and active states navy `#1C1A40`, secondary text `#5A5D7A`, section labels on the canvas `#767896` (large text only). Accent `#1963FD` (links and focus `#1D53C9`), danger `#D63B3B`, success `#1E9E57`, warning `#F5A623`. Pale blue tints `#DFE8F6`, `#DAE7F9`, `#A9C0E5`, `#F4F7FE` for info cards and borders.
- **Header.** Fixed 65 px, vertical gradient `#1A3691` to `#050A24`, always dark in both themes. Wordmark left (original check-in-a-square mark plus "TaskFlow"), then the page search (tasks), **Smart add** (glass pill), **New task** (blue pill), the theme toggle and "Hello, Jane" with a chevron (Profile, Keyboard shortcuts, Sign out). On phones the header keeps the logo mark, search, Smart add, New task and an avatar menu.
- **Sidebar.** 225 px, vertical gradient from `#050A24` through `#0F2273` and `#2F56BD` to a pale fade into the canvas. White 16 px labels with 24 px outline icons, hover = white 10 % overlay. The active item ends in a canvas-coloured **notch** (a 14 px tab with inverse-rounded corners on the sidebar's right edge) so it merges with the page. Icon rail (72 px) from 768 to 1279 px or when collapsed (the Collapse button sits at the foot); a left drawer in the same gradient below 768 px. The Admin group is for admins only.
- **Cards.** White, radius 15 (hero cards 20), padding 20, shadow `0 4px 10px rgba(136,136,136,.2)`, hover lift `0 8px 20px rgba(20,41,73,.10)`, title 20/500. KPI and info cards use the highlight gradient (`#F8FAFF` to `#DAE7F9`) with a 1 px `#A9C0E5` border; the helper banner is a white card with a 4 px amber left border.
- **Pills and buttons.** Top-level toggles and status filters are white pills (radius 14 to full) with navy text; the active one is a navy fill with white text, hover shows a blue border. Small tabs inside cards use the `--pill` grey with a navy active state. Primary button is a full pill with the blue gradient (`#2C6AF4` to `#1D53C9`, darkened from the reference's `#4F83FF` start so white text keeps 4.5:1) and a 1 px `#4F83FF` border; outline buttons are a 1 px `#1D53C9` border with blue text.
- **Tables and tags.** White card, light-grey rounded header row, 1 px dividers, no zebra. Status, priority and category badges are small bold uppercase tag pills (casing is CSS only).
- **KPIs.** 40/600 numbers, a muted caption under them; progress is a green fill on a grey track.
- **Sign-in screens.** Full-screen gradient `#050A24` to `#1A3691` to `#6B82D1` with a soft radial glow at the top; a glass card (white 16 %, blur, 1 px white 25 % border, radius 24) holds the form with labels floated inside translucent inputs. The left half is an original hero drawn in SVG and CSS (a stack of task cards and a completion ring); it is hidden below 1024 px.
- **Dark theme (the default).** A deeper navy family: canvas `#070B1E`, cards `#0D1331` one step lighter and separated by 1 px hairlines (white at 7 %) instead of shadows, raised surfaces (menus, dialogs, drawer) `#121A40`, accent `#4F83FF`. The header gradient deepens to `#0F1F66` to `#070B1E`; the sidebar gradient fades back into the canvas. Primary buttons gain a soft blue glow on hover in place of a drop shadow, skeletons sweep a faint white highlight, and native scrollbars and form controls follow `color-scheme: dark`.

- **Theme model.** Two states only: **dark** (default) and **light**. There is no "system" option: dark is the house look, not a mirror of the OS. The choice is stored under `tf-theme`; any stored value other than an explicit `light` (a leftover `system`, garbage, blocked storage) resolves to dark. An inline script in `index.html` applies the `dark` class, `color-scheme` and the `<meta name="theme-color">` before first paint, so there is no flash.
- **Theme toggle and the curtain wipe.** `ThemeToggle` is one icon button (moon while dark, sun while light) with a screen-reader-only `aria-label` (no visible text, tooltip or `title`). It sits in the header and on the auth screens and is the only theme control: the account menu and Profile carry no theme item. Changing theme runs inside the browser View Transitions API (`document.startViewTransition`): the old picture stays still and the new theme is revealed top to bottom like a curtain (`clip-path: inset(0 0 100% 0)` to `inset(0)`, 700 ms ease-in-out, `theme-wipe-down` in `globals.css`). While it runs `html.theme-switching` disables every CSS transition so half-faded colours never leak into the snapshots. Without the API, or with `prefers-reduced-motion: reduce`, the theme applies instantly (the class is removed two animation frames later).
- **Custom cursor.** `CustomCursor` (mounted once in `RootLayout`) adds a decorative 36 px ring that trails the real pointer, which is never hidden. It runs only where `(min-width: 769px) and (hover: hover) and (pointer: fine)` holds, follows without easing under `prefers-reduced-motion`, hides when the pointer leaves the window or rests on a focused text field, and stays visible during the theme wipe. It is `aria-hidden` and never receives events.


Contrast (computed, WCAG 2.2 AA): text `#1C1A40` on the canvas 13.9:1 and on white 16.5:1; `#5A5D7A` on white 6.4:1 and on the canvas 5.4:1; links `#1D53C9` on white 6.7:1; white on the button gradient 4.6:1 at its lightest point; white on danger 4.6:1; control borders (`--input`) 3.1:1 on white; section labels 3.6:1 (large text). Dark: text 16.0:1, secondary 8.5:1, links 8.5:1 on cards; white on danger 4.9:1; danger as a chart fill 3.8:1 on cards.

### 3.1 Colour tokens (light and dark)

Defined once as CSS variables (`:root` and `.dark`) in `src/styles/globals.css` and mapped to Tailwind utilities (`bg-surface`, `text-muted-foreground`, `border-border`). Components use these tokens, never palette classes. Gradients are utilities too (`bg-header`, `bg-sidebar`, `bg-button`, `bg-highlight`, `bg-auth`, `bg-glass`) so the dark theme can swap them.

| Token | Light | Dark | Used for |
|---|---|---|---|
| `--background` | `#E9EBF4` | `#070B1E` | canvas behind everything |
| `--surface` / `--surface-raised` | `#FFFFFF` | `#0D1331` / `#121A40` | cards, table, inputs / menus, dialogs, drawer |
| `--surface-muted` | `#F4F5FA` | `#161E49` | table header, row hover, neutral chips |
| `--foreground` | `#1C1A40` | `#EEF0FB` | primary text, headings |
| `--muted-foreground` / `--subtle-foreground` | `#5A5D7A` / `#666985` | `#AAB0D3` / `#979DC4` | secondary text, icons / placeholders (still AA) |
| `--label` | `#767896` | `#8C92BD` | section labels on the canvas (large text) |
| `--border` / `--border-strong` | `#E4E6EF` / `#CDD1E3` | white 7 % / 16 % | hairlines and dividers / hover borders |
| `--input` | `#8F92AB` | `#6B72A6` | control boundaries (3:1), neutral fills (todo, low) |
| `--primary` / `--primary-hover` | `#1963FD` / `#1D53C9` | `#4F83FF` / `#6E9BFF` | accent, in-progress fill, chart bars |
| `--primary-soft` / `--primary-text` | `#DFE8F6` / `#1D53C9` | `#15225F` / `#8FB0FF` | selected chips, links |
| `--navy` / `--navy-foreground` | `#1C1A40` / `#FFFFFF` | `#EEF0FB` / `#070B1E` | active pills and tabs |
| `--pill` | `#DCDDE8` | `#1A2356` | inactive small tabs, progress tracks |
| `--success`, `-soft`, `-text` | `#1E9E57`, `#E0F5E8`, `#137A41` | `#34C26F`, `#0F3330`, `#7FE0A6` | done, positive deltas |
| `--warning`, `-soft`, `-text` | `#F5A623`, `#FFF2D6`, `#8A5700` | `#F5B546`, `#392D12`, `#F7CB78` | high priority, due today, helper banner |
| `--danger`, `-soft`, `-text` | `#D63B3B`, `#FDEAEA`, `#B42323` | `#D0393C`, `#401827`, `#FF9A9C` | destructive, urgent, overdue |
| `--info`, `-soft` | `#1D53C9`, `#E4EDFB` | `#7FA6FF`, `#172565` | medium priority, info banners |
| `--overlay` | `#050A24` at 55 % | `#02040E` at 72 % | modal scrim |
| `--header-bg`, `--sidebar-bg`, `--button-bg`, `--highlight-bg`, `--auth-bg` | gradients as in 3.0 | header, sidebar and highlight adapt | chrome surfaces |

### 3.2 Meaning to colour, icon and label

Status and priority colours are aliases of the tokens above (no extra palette), so themes stay consistent. Colour is never the only signal: every state pairs an icon (or shape) with text.

| Concept | Value | Icon | Chip colours |
|---|---|---|---|
| Status | To do / In progress / Done | custom `StatusIcon`: empty ring / half-filled ring / filled circle with check | neutral / primary-soft + primary-text / success-soft + success-text; chart fill `--input` / `--primary` / `--success` |
| Priority | Low / Medium / High / Urgent | `ChevronDown` / `Equal` / `ChevronUp` / `ChevronsUp` | neutral / info-soft + info / warning-soft + warning-text / solid `--danger` + danger-foreground |
| Due (open tasks only; done tasks are neutral) | Overdue / Today / next 3 days / later / none | `CalendarX` / `CalendarClock` / `CalendarDays` / `Calendar` / none | danger-soft "Overdue - 3 d" / warning-soft "Today" / info-soft "Tomorrow", "Fri" / neutral "5 Dec" / plain muted "No due date" |
| Category | Work, Personal, Study, Health, Finance, Home, Other, None | none (a dot) | neutral chip, decorative dot `oklch(0.68 0.14 H)`, H = 255, 20, 215, 160, 90, 45; Other uses `--input` |
| Role | Admin / User | `ShieldCheck` / none | primary-soft + primary-text / neutral |
| AI source | Claude / Rule-based | `Sparkles` / `Regex` | primary-soft / neutral |

### 3.3 Type, space, shape, motion

| Topic | Spec |
|---|---|
| Typeface | Inter Variable, self-hosted. Fallback `ui-sans-serif, system-ui, "Segoe UI", Roboto, sans-serif`. Mono (ids, JSON diff) `ui-monospace, SFMono-Regular, Menlo, Consolas`. |
| Scale | Page title 28/36 semibold, tracking-tight. Section label 18 in `--label`. Card title 20/28 medium. KPI number 40/44 semibold. **Body 14/20** (`text-sm`, the app default). Meta 12/16 medium (chips, table headers, captions). Stat value 30/36 semibold. Inputs are 16 px below 768 px (stops iOS zoom). Weights 400, 500, 600 only. `tabular-nums` only where digits align vertically (tables, pagination, axes), never on stat values. |
| Space | 4 px grid, steps 1, 2, 3, 4, 6, 8, 12, 16. Page gutter 16 / 24 / 32 (phone / tablet / desktop), content max 1280. Section gap 24, card padding 20, field gap 16, inline gap 8. Sidebar 225 (rail 72), header 65, drawer 480, dialogs 400 / 520 / 720. |
| Radii | 6 chips and kbd, 10 inputs and menu items, 15 cards and menus, 20 dialogs, drawer and hero cards, full for buttons, pills, avatars and switches. |
| Elevation | `elevation-xs` small controls, `-sm` cards at rest, `-md` hovered cards, menus, popovers, toasts, `-lg` dialogs and drawer. Cards carry a soft shadow instead of a border. Dark mode adds a 1 px `--border` ring because shadows vanish on dark surfaces. |
| Motion | Tokens in `globals.css`: `--ease-out: cubic-bezier(0.22, 1, 0.36, 1)`, `--ease-in-out: cubic-bezier(0.65, 0, 0.35, 1)`, `--dur-fast` 150 ms, `--dur-base` 200 ms, `--dur-slow` 300 ms. Every interactive element defaults to a 200 ms ease-out fade of colour, border, shadow and opacity (never `transition: all`; only transform, opacity, colour and shadow animate). **Buttons:** colour, border, shadow, lift and press 200 ms; the primary gradient button rises 1 px with a glow and cross-fades to a deeper gradient (an overlay, because gradients cannot transition), presses to `scale(.98)`, its focus ring fades in, disabled fades, the loading spinner cross-fades with the label. **Rows, cards, sidebar items, tabs, pills, switches, checkboxes, radios, inputs:** hover fills fade in (150 ms on table rows), cards and tiles lift 2 px, sidebar icons nudge 2 px, the active nav notch slides in, switch thumbs glide, check marks and radio dots pop in, input borders and rings fade. **Overlays:** dialogs and alert dialogs fade, rise 8 px and scale from .96 (200 ms in, 150 ms out); menus, popovers, selects and tooltips grow from the trigger and rise from the side they open on; sheets slide from their edge in 250 ms (the mobile nav from the left); backdrops fade. **Pages:** content fades and rises 8 px (200 ms) when the page changes (keyed per page, so opening the task drawer does not replay it); a 3 px blue-gradient progress bar (`TopProgress`) runs above the header while a navigation, query or mutation lasts more than 200 ms; skeletons sweep a highlight; lists and board cards fade in; dashboard bars and columns grow from empty on mount; a dragged board card lifts (`scale(1.02)`, shadow) and settles in 250 ms on drop. **`prefers-reduced-motion: reduce`:** no animations, no transforms (hover lifts and presses are switched off), the view-transition wipe is skipped, and only 100 ms colour fades remain. |
| Icons | `lucide-react` only: 16 px in chips, tables and inputs, 20 px in buttons and nav, stroke 1.75. Decorative icons `aria-hidden`; icon-only buttons get `aria-label` and a Tooltip. Custom SVG only for logo, `StatusIcon`, illustrations. No brand icons. |
| Density | Comfortable (default): control 36, row 52, card padding 20. Compact (Profile > Preferences, `html[data-density=compact]`): control 32, row 40, padding 16. Coarse pointers: controls at least 44 px. |
| Focus | `:focus-visible` outline 2 px `--ring`, offset 2 px (an outline, not a box-shadow, so forced-colors keeps it); text inputs also turn their border `--ring`. `scroll-padding-top: 80px` so sticky bars never hide a focused element. A skip link is the first tab stop. |

## 4. Component inventory

| Component | Variants and states |
|---|---|
| Button | primary, secondary, outline, ghost, destructive, link; sizes sm 28, md 36, lg 44, icon; hover, active, focus-visible, disabled (`aria-disabled` plus tooltip when the reason matters), loading (spinner, width kept, `aria-busy`) |
| Input, Textarea, PasswordInput | default, hover, focus, invalid (danger border, icon, message), disabled, read-only; adornments; character counter from 80 % of the limit; PasswordInput adds show/hide and a Caps Lock hint |
| FormField | always-visible label, hint, error linked by `aria-describedby`; optional fields say "Optional", required ones carry no asterisk |
| Select, MultiSelect, UserPicker | Radix Select; MultiSelect is a checkbox menu reading "Priority: High +1"; UserPicker lists `/admin/users/options` and says "Showing first 100 of N" when truncated |
| SegmentedControl, Tabs | single choice with arrow-key roving focus; Tabs carry count badges |
| Checkbox, Switch, RadioGroup | label right of the control, hit area at least 24 px |
| DateField | native `type=date` plus quick chips Today, Tomorrow, Next week, Clear (free accessibility, mobile pickers, testable) |
| Badge / Chip | tones neutral, primary, success, warning, danger, info; soft (default) or solid (urgent); wrappers StatusBadge, PriorityBadge, CategoryChip, DueChip, RoleBadge, SourceBadge |
| Avatar | initials on one of 6 deterministic tints; 20 / 24 / 32 px |
| Card | default (soft shadow), interactive (hover lift), highlight (pale blue gradient, for KPI and info cards) |
| Table | semantic `<table>`, sticky header, sortable headers (`aria-sort`), hover actions; becomes a card list below 768 px |
| Dialog, ConfirmDialog, Drawer | Dialog 400 / 520 / 720; ConfirmDialog is `alertdialog`, called as `confirm({title, body, confirmLabel, tone})`; Drawer slides from the right at 480 px, full-screen sheet below 768 |
| Menu, Popover, Tooltip | tooltips add information, never the only label; 400 ms delay, also on keyboard focus |
| Toast (sonner) | success, error, info, promise; optional action ("Undo", "View"); 5 s, errors 8 s; pause on hover and focus; bottom-right, bottom-centre on phones |
| Banner | info, success, warning, danger; `role=status` or `alert`; dismissible unless blocking |
| Skeleton, Spinner | skeletons mirror the final layout; spinners only inside buttons |
| EmptyState, ErrorState | inline-SVG illustration 160 x 120, title, one line of help, one action; ErrorState adds Retry and the request id |
| Pagination | range text "21-40 of 134", Prev/Next, page buttons with ellipsis, page size 10 / 20 / 50 / 100 |
| Kbd, PasswordStrengthMeter | key caps; four segments plus a word plus the rule checklist |
| StatTile, Meter, SegmentedBar, RankedBars | dashboard figures in plain HTML and CSS (no chart library); each has a "View as table" twin |

## 5. Screens

Every screen follows principle 1. Loading uses skeletons. A refetch with data on screen only dims it to 70 % and shows a 2 px progress line under the header.

### 5.1 App shell and global behaviour
- **Layout.** Banner, then the fixed gradient header across the full width; below it the gradient sidebar beside the main column (3.0).
- **Behaviour.** On every route change: scroll to top, focus the page `<h1>`, set `document.title` ("Tasks - TaskFlow"), announce the new page in a polite live region. Theme and density apply before first paint.
- **States.** Offline and server-down banners and the session-expired dialog are in 5.14.

### 5.2 Login `/login`
- **Layout.** Gradient screen with a glass card (about 440 px) beside the hero (3.0): logo top left, h1 "Sign in", email, password (show/hide, Caps Lock hint), primary **Sign in**, links "Forgot password?" and "Create account". With `VITE_DEMO_MODE=true` a "Demo accounts" strip under the card offers one-click Admin, User and Jane sign-in.
- **Behaviour.** Validates on blur and submit. Autofocus on email, Enter submits, `autocomplete` username and current-password, paste allowed. `?reason=session_expired` shows an info banner.
- **Success.** Goes to `next` or `/dashboard`.
- **Errors.** `401 invalid_credentials`: one danger banner "That email and password don't match." (never says which) and focus returns to email. `429`: "Too many attempts. Try again in {n} min." with a live countdown from `Retry-After`. `403 account_disabled`: "This account has been deactivated. Ask an administrator to reactivate it." Network or 5xx: banner with Retry.
- **Loading.** Button spinner; the fields stay readable.

### 5.3 Register `/register`
- **Layout.** Same card: Name, Email, Password with PasswordStrengthMeter, **Create account**, link to sign in.
- **Behaviour.** A live checklist of the three server rules (10-128 characters, a letter, a number) ticks as you type (`aria-live=polite`). The meter (Weak, Fair, Good, Strong) is advisory and library-free: points for length 12 and 16 and for three or more character classes, penalties for common passwords or text from the name or email. Submit is never disabled; errors show on blur and submit.
- **Success.** Signed in automatically, lands on `/tasks` with a welcome toast and the first-run empty state.
- **Errors.** `409 email_taken`: "An account with this email already exists." plus a "Sign in instead" link. `422` `fields` map onto inputs and focus the first. `429`: countdown as in login.

### 5.4 Forgot and reset password
- **Forgot** `/forgot-password`: one email field. Submitting always shows the same panel, so it never reveals whether an account exists: "If an account exists for {email}, a reset link is on its way. The link is valid for 60 minutes." plus "Back to sign in". With `VITE_DEV_MAIL_URL` set (the Docker demo uses the Mailpit inbox) the panel adds "Demo mode: open the test inbox". `429` shows the countdown.
- **Reset** `/reset-password?token=`: new password with the strength meter. A missing or too-short (under 16 characters) token shows the error state at once.
- **Success.** "Password updated" panel with a **Sign in** button (the API revoked every session and issues none).
- **Errors.** `400 invalid_reset_token`: "This reset link has expired or was already used." plus **Request a new link**.

### 5.5 Dashboard `/dashboard`
- **Layout.** h1 "Good morning, {first name}" with today's date. One filter row above all content: admins get a Mine / Everyone SegmentedControl (`scope=all`) that scopes every widget. Then four **stat tiles**: *Open* (to do plus in progress, sub "{n} in progress"), *Due today* (sub "{n} this week"), *Overdue* (danger tone above 0), *Completion* (`completion_rate` as a percentage with a thin meter, sub "{done} of {total} done"). Each tile links to its filtered list (`/tasks?status=todo,in-progress`, `?due=today`, `?due=overdue`, `?status=done`).
- **Grid** (12 columns). **Status**: a tall segmented bar of `by_status`, counts printed where they fit, legend. **Priority**: four rows Urgent to Low in natural order, each with icon, bar and count. **Completed per day**: 14 thin columns, one colour, hairline grid, tooltip with date and count. **Due soon**: the next 5 open tasks due within 7 days with DueChips and "View all".
- **Behaviour.** No donut charts: part-to-whole uses segmented and ranked bars, and only the daily chart needs a chart library. Every figure card has "View as table", the accessible twin. Tooltips enhance and never gate; keyboard focus shows the same detail.
- **Success.** Populated tiles and cards. **Loading.** Tile and card skeletons; a refetch keeps the previous render at 70 %.
- **Empty** (`total` 0). Tiles show 0 and the grid becomes "Nothing here yet" with **New task** and **Smart add**.
- **Error.** Each section has its own ErrorState with Retry, so one failure never blanks the page.

### 5.6 Tasks `/tasks` (list and board)
- **Header row.** h1 "Tasks" with a count, view SegmentedControl (List, Board; hidden below 768 px), **Smart add**, **New task**.
- **Sticky toolbar.** Search (`/`, debounced 300 ms, clear button, 100 characters). Status tabs **All, To do, In progress, Done** with counts from `meta.status_counts` (they honour every other filter). Filters: Priority and Category (MultiSelect; Category includes "None"), Due (Any, Overdue, Today, Next 7 days, No date), Sort (Newest, Recently updated, Due date, Priority, Title, Status, plus an asc/desc toggle). Active filters repeat as removable chips with "Clear all".
- **List (>= 768 px).** Columns: status (an icon that opens a menu To do / In progress / Done), Title (muted one-line description beneath), Priority, Due, Updated (>= 1280), actions. Hover or focus reveals Edit, Delete and a "More" menu; always visible on touch. The title links to `/tasks/:id` and keeps the query string. Done rows are muted and struck through, the due chip is neutral, the completion date is in a tooltip. Footer: range text, pagination, page size.
- **Board (>= 768 px).** Columns To do, In progress, Done; each header has the status icon, name, count and a "+" that opens the drawer with that status. Cards show title (2 lines), PriorityBadge, DueChip and category. Each column is its own paginated query (20 per page, "Show more"); tabs are hidden because the columns are the statuses. Dropping a card on a column sends `PATCH {status}` optimistically. There is no manual ordering (the API has no position field); order follows the toolbar sort. Keyboard: Space lifts, arrows move between columns, Space drops, Esc cancels, with spoken announcements. Every card also has a "Move to" menu, the non-drag path (WCAG 2.5.7).
- **Behaviour.** Any filter change returns to page 1. Status changes are optimistic with an "Undo" toast. Delete asks for confirmation. A multi-status deep link (`status=todo,in-progress`) selects no tab and shows a removable chip. A new or edited task flashes for 2 s.
- **Success.** Rows or cards; toasts confirm changes. **Loading.** 8 skeleton rows or three skeleton columns.
- **Empty.** No tasks and no filters: illustration, "No tasks yet", **New task**, **Smart add**. With filters: "No tasks match these filters." and **Clear filters**.
- **Error.** ErrorState with Retry. Admin scope adds the Owner column and filter and the notice in 5.10.

### 5.7 Task drawer `/tasks/new`, `/tasks/:id`
- **Layout.** Right drawer 480 px (full-screen sheet below 768); h2 "New task" or "Edit task". Fields: Title (autofocus, counter from 160 of 200), Description (4 rows growing to 10, counter from 4000 of 5000), Status (segmented), Priority (segmented with icons, default Medium), Category (Select: "None" or one of 7), Due date (DateField), **Assign to** (admins only, UserPicker, default me, deactivated users greyed out and not assignable). A **Suggest** button (Sparkles) sits on the Priority and Category row. Footer: Delete (edit mode, danger ghost, left), Cancel, **Save task**. Edit mode shows "Created 3 Dec by Jane - Updated 2 h ago - Completed 1 Dec".
- **Behaviour.** Validation on blur and submit mirrors the server (title 1-200, description at most 5000). `422` fields land on their inputs and focus the first. Create is `POST`; edit sends `PATCH` with only the changed fields. Cmd/Ctrl+Enter saves. Closing with unsaved changes (Esc, X, scrim, browser back) asks "Discard changes?".
- **Suggest.** Disabled below 3 title characters. Calls `/ai/suggest` and shows "Suggested: High priority, Work" with the one-line rationale and the SourceBadge, plus **Apply** and **Dismiss**. Nothing is applied automatically. `429` and `503` show "Suggestions are unavailable right now." inline and never block saving.
- **Success.** The drawer closes and a toast says "Task saved". **Saving.** Button spinner, fields read-only.
- **Loading** (edit). Form skeleton, seeded from the list cache when available.
- **Errors.** `404`: "This task doesn't exist or was deleted." `403`: "You don't have access to this task." Other failures: a banner at the top of the drawer with Retry; the form keeps its values.

### 5.8 Smart add (AI) dialog
- **Layout.** 520 px dialog opened by **Smart add** or `Q`. Step 1: textarea "Describe your task" (at most 2000 characters, placeholder "Call the dentist next Friday, high priority"), three example chips, **Create preview**. Step 2: a card "Here's what we understood" with editable Title, Description, Priority, Category and Due date, a SourceBadge (**Claude** or **Rule-based**), any `warnings`, then **Back**, **Open in editor**, **Create task**.
- **Behaviour.** Sends `text`, today's date and the IANA time zone so "next Friday" resolves correctly. **Nothing is saved until Create task.** The footer states privacy from `/ai/status`: Claude, "Your text is sent to Claude (Anthropic) to be parsed."; rule-based, "Parsed on this server. Your text is not sent anywhere." Rule-based output adds a note that Claude is not configured here. Esc cancels the request.
- **Loading.** Preview skeleton and "Reading your note..." in a polite live region.
- **Success.** The dialog closes, a toast says "Task created" with **View**, and the new row is highlighted.
- **Errors.** `422`: "We couldn't find a task in that text. Try saying what and when." `429`: "You've used your AI quota for now. Try again in {n} min, or add the task manually." `503 ai_unavailable` and network errors: inline ErrorState with Retry and **Add manually**. `enabled: false`: the button is disabled and says why.

### 5.9 Admin > Users `/admin/users`
- **Layout.** Toolbar: search (name or email), Role filter, Status filter (Active, Deactivated). Table: User (avatar, name, email), Role (badge, plus a Select on other people's rows), Active (Switch), Tasks (total with "{open} open, {done} done" from `task_counts`), Last active, Joined, "View tasks" (opens `/admin/tasks?owner_id=`). Sortable by name, email, role, last active and joined.
- **Behaviour.** Role change and deactivation open a ConfirmDialog: "Make Jane Doe an admin? Admins can see and manage every user's tasks and read the audit log." / "Remove admin access for Jane? She will only see her own tasks." / "Deactivate Jane? She is signed out everywhere and cannot sign in. Her tasks are kept." Reactivation needs no confirmation. Changes are not optimistic (rare and important): the control shows a spinner.
- **Protection.** Your own row is marked "You" and its role and active controls are disabled with the tooltip "You can't change your own role or status." The only active admin's controls are disabled with "At least one active admin is required." The server codes `cannot_modify_self` and `last_admin_protected` (409) use the same copy and revert the control.
- **Success.** A toast, for example "Jane is now an admin". **Loading.** Skeleton rows. **Empty search.** "No users match." **Error.** Retry. Non-admins get the 403 page.

### 5.10 Admin > All tasks `/admin/tasks`
- The Tasks screen (5.6) with `scope=all`: an Owner column (avatar and name; clicking filters to that owner), an Owner filter (UserPicker, "Anyone") and "Assign to" in the drawer.
- A banner says "You're viewing everyone's tasks. Changes to other people's tasks are recorded in the audit log." Reassigning shows "This moves the task to {name}'s list." No bulk actions.
- States are those of 5.6.

### 5.11 Admin > Audit log `/admin/audit-log`
- **Layout.** Filter row: Actor (UserPicker), Action (grouped Select: User, Task, Auth), Entity type, From and To (date inputs, labelled UTC), Clear. Table: When (relative, absolute in a tooltip), Actor (name and email, or "System"), Action (human label plus the code in mono, for example "Role changed" `user.role_changed`), Target ("User #12", "Task #340"), IP, expand chevron. Newest first, 20 per page.
- **Behaviour.** Expanding a row shows **Before** and **After** side by side for the keys that changed (`before` and `after` hold only changed fields, and a full snapshot for deletions). Added and removed values carry `+` and `-` markers, not only colour. Below: metadata (for a lockout: attempted email, window, attempts), user agent, and the request id with a Copy button.
- **Success.** Rows. **Loading.** Skeleton rows. **Empty.** "No activity matches these filters." or, unfiltered, "No admin activity yet." **Error.** Retry. Non-admins get the 403 page.

### 5.12 Profile `/profile`
- **Profile** card: name (editable); email and role read-only.
- **Password** card: current and new password with the meter. The API revokes other sessions and returns a fresh token, so the toast reads "Password changed. Other devices were signed out." A wrong current password is a field error.
- **Preferences** card: Density, "Keyboard shortcuts" Switch.
- **Sessions** card: **Sign out everywhere**, confirmed, then the login page with "You were signed out on all devices."
- **States.** Each card saves on its own: button spinner, toast on success, field errors inline.

### 5.13 Error pages
Illustrations are inline SVG in the tokens. **403** (lock): "You don't have access to this page", "This area is for admins.", **Go to dashboard**, **Go back**; rendered in place so the URL is kept. **404** (compass): "We can't find that page", same actions. **500** (unplugged cloud): "Something went wrong on our side", **Try again** and **Go to dashboard**, with a small mono "Reference: {request_id}" when known. Signed-out visitors see these without the sidebar.

### 5.14 Offline, server down and session expired
- **Banner** (top of the shell, `role=status`, never covers content). *Browser offline:* "You're offline. We'll reconnect automatically." *Server unreachable* (two consecutive network errors or timeouts): "Can't reach the server. Retrying..." with **Retry now**, polling `/api/health` with back-off (3 s up to 30 s). `503 service_unavailable`: "The service is temporarily unavailable." On recovery the banner turns green "Back online", fades after 3 s and active queries refetch.
- **Session expired.** A silent refresh hides an expired access token. When the refresh token is rejected, a non-dismissable alert dialog says "Your session has ended" / "For your security you've been signed out. Sign in again to pick up where you left off." with **Sign in**, which goes to `/login?reason=session_expired&next={current path}`. Signing out in one tab signs out the others at once.

## 6. Keyboard shortcuts

| Keys | Action | Where |
|---|---|---|
| `N` | New task | signed-in pages |
| `Q` | Smart add | signed-in pages |
| `/` | Focus search | task lists |
| `G` then `D` / `T` | Go to Dashboard / Tasks (sequence times out after 1 s) | signed-in pages |
| `G` then `U` / `L` | Go to Users / Audit log | admins |
| `V` | Toggle list and board | tasks |
| `?` | Shortcut help dialog (also in the user menu) | anywhere |
| `Esc` | Close the top-most dialog, drawer or menu; clear search; cancel a drag | anywhere |
| Cmd/Ctrl + `Enter` | Save the drawer, create the preview | forms |
| Board: Space, arrows, Space, Esc | Lift, move between columns, drop, cancel | board |

Shortcuts are ignored while typing in a field, while a dialog is open (except Esc and Cmd/Ctrl+Enter) and with Ctrl, Alt or Meta held, so browser shortcuts are never hijacked. Profile > Preferences has a Switch to turn single-key shortcuts off (WCAG 2.1.4). Keys show as `Kbd` hints in tooltips and menus.

## 7. Accessibility: WCAG 2.2 AA

- **Contrast.** Verified per 3.1: text 4.5:1, control boundaries and focus 3:1. Inline links are underlined. Colour never stands alone (3.2).
- **Structure.** Landmarks (`header`, `nav`, `main`), one `h1` per page, skip link, `lang="en"`, route-change focus and title (5.1).
- **Forms.** Visible labels (placeholders are hints only), `aria-invalid`, `aria-describedby` for hint and error, correct `autocomplete` tokens, paste allowed in password fields (3.3.8). On a failed submit an assertive live region says "3 fields need attention" and focus moves to the first invalid field. Nothing asks for the same data twice (3.3.7).
- **Announcements.** Toasts and banners use live regions; every error toast also exists inline, so nothing critical lives only in a toast.
- **Dialogs and drawers.** Radix focus trap, `aria-modal`, labelled and described, Esc closes, focus returns to the trigger.
- **Tables.** Real `<table>` with `scope` and `aria-sort`; action buttons name their row ("Delete task: Buy milk").
- **Drag and drop.** Pointer, touch and keyboard sensors with live-region announcements ("Picked up Buy milk. Over In progress."), plus the "Move to" menu (2.5.7).
- **Targets.** At least 24 px everywhere (2.5.8), 44 px on coarse pointers. Focus is never hidden by sticky bars (2.4.11).
- **Motion and zoom.** `prefers-reduced-motion` honoured; reflows to 320 px at 400 % zoom; no fixed heights that clip text spacing overrides; forced-colors keeps outlines and borders.
- **Charts.** Direct labels or legend plus a "View as table" twin; tooltips are never the only way to read a value.
- **Automated gates.** `eslint-plugin-jsx-a11y` in lint, axe-core in Playwright on login, task list, drawer and admin pages in both themes.

## 8. Responsive behaviour

| Area | >= 1280 | 768 - 1279 | < 768 |
|---|---|---|---|
| Shell | Sidebar 240 | Icon rail 64 with tooltips | Top bar (logo, Smart add, avatar menu) plus bottom nav: Dashboard, Tasks, Admin (opens a sheet with All tasks, Users, Audit log), Profile; floating **New task** button on Tasks; safe-area insets respected |
| Task table | All columns | Hides Updated and category | Card list: title, chips, due; hover actions always visible |
| Board | 3 columns | 3 narrower columns | Not offered; list (cards) with status tabs |
| Toolbar | Inline filters | Search plus a "Filters" popover with an active-count badge | Search plus "Filters" bottom sheet |
| Drawer, dialogs | 480 px drawer | 480 px drawer | Full-screen sheet; dialogs become bottom sheets |
| Admin tables | Full | Hides Joined | Card per row with the controls inside |
| Dashboard | 4 tiles, 12-column grid | 2 tiles per row, 2-column grid | Single column |

## 9. Microcopy

Plain, warm, specific. Sentence case. Say what happened and what to do next. Never blame the user, never use jargon or exclamation marks (one exception: "Welcome to TaskFlow"). Use "Sign in", "Sign out", "Deactivate", "task" (never "ticket"). Pluralise properly ("1 task", "3 tasks").

| Moment | Copy |
|---|---|
| Empty list | "No tasks yet. Add your first one, or describe it in a sentence with Smart add." |
| No results | "No tasks match these filters." |
| Generic error | "Something went wrong on our side. Try again." |
| Network | "Can't reach the server. Check your connection and try again." |
| Delete confirm | "Delete "Buy milk"? This can't be undone." |
| Status toast | "Moved to Done. Undo" |
| Rollback toast | "Couldn't save that change. We restored the previous version." |
| Validation | "Give your task a title" / "Keep the title to 200 characters or fewer" / "Pick a valid date" |
| 403 | "You don't have access to this page." |
| Rate limit | "Too many attempts. Try again in 4 min." |

## 10. Delight, kept realistic

1. Optimistic status changes and deletes with rollback toasts and Undo.
2. Skeletons that match the final layout; refetches keep the frame.
3. Row hover actions appear on hover and focus, never shift layout.
4. Due chips coloured by urgency with plain-language text ("Tomorrow", "Overdue - 3 d").
5. Completion micro-animation: the status ring fills and the check draws in 200 ms, the title fades to struck-through. No confetti.
6. Inline-SVG empty-state and error illustrations in the brand tokens.
7. Filters, sort, page, view and the open task live in the URL, so every state is a shareable link; dashboard tiles deep-link into filtered lists.
8. Search matches are highlighted in titles (`<mark>`); results update as you type after 300 ms.
9. Keyboard shortcuts with a `?` cheat sheet; board drag works by keyboard.
10. Smart add shows what it understood in an editable preview, with an honest source badge and privacy line.
11. Password checklist and strength meter with Caps Lock hint; show/hide password.
12. Relative times with absolute times on hover; sticky table header gains a shadow on scroll.
13. Theme (dark by default, light; two-state toggle with a curtain wipe) with no flash, density toggle, `color-scheme` so native controls match.
14. One-click demo sign-in for reviewers (`VITE_DEMO_MODE`), and sign-out syncs across tabs.
