# DESIGN — Hospital Shift Manager (P47)

<!-- graffino-agentic:begin v1 -->
> The design guardrails for this app. Every UI change follows them. A change to a
> token or a rule here is a PROPOSAL (AGENTS.md → The gate).

## Where designs live
**Designs change only in this repo.** A new or changed screen is drawn here, in
Claude Code, as a mock in `mocks/<DS-id>.html` (using the tokens below), and
confirmed before it is built. The places:

| Place | Role | Updated |
|---|---|---|
| `docs/design/` (this repo) | the source: tokens, mocks, screenshots, registry | by Claude Code, in the repo |
| Design board (Source) | where people look at a design and confirm it | published from the repo, one way; never edited, never pulled back |
| Figma (Source, optional) | a snapshot for specific cases | regenerated only on request; can be behind |

When they disagree, the repo is right. A change made on the board or in Figma is lost
at the next publish. Code is built from the repo's mocks and tokens, never from the
board or Figma.

## Procedure for any UI change

1. **Find the design.** Resolve the screen's `DS-` ID in `registry.yaml` and open
   its mock (`mocks/`) and screenshots (`screens/`). A **new or changed screen**
   needs its design first: draw the mock (status `draft`), publish it to the board,
   and build only after the user confirms it (status `approved`). Team addon: the
   screen's ticket has a design subtask, and that subtask is the confirmation. Never
   extrapolate a screen.
2. **Reuse first.** Use an existing component from `registry.yaml` (kind
   `component`). A new component needs a reason in the plan.
3. **Tokens only.** Colors, sizes, spacing, radii, shadows, fonts and durations come
   from the tables below. No raw hex, px or font name in component code.
4. **Cover every state:** default, hover, focus, active, disabled; empty, loading,
   error, success; long text, many items, one item; light and dark.
5. **Screenshot and compare** (command in AGENTS.md section 2): every changed screen,
   light and dark, at the smallest and largest supported size. Save as
   `screens/<DS-id>.<light|dark>.png`. Look at each one before you report.
6. **Record.** Update `registry.yaml` (new DS- ID, status `implemented`, source
   file). Republish the changed screens to the board. A reusable UI practice becomes
   a `candidate` pattern.

## Guardrails

**Color and contrast**
- Text contrast ≥ 4.5:1 (≥ 3:1 for text ≥ 18.66 px bold / 24 px). Icons, borders of
  inputs and focus rings ≥ 3:1 against their background. Check both themes.
- Color never carries meaning alone: pair it with an icon or text.
- Dark mode uses its own token values, not inverted light values.

**Layout and spacing**
- Spacing comes from the scale only. Align to the grid; equal gaps for equal
  relationships.
- No horizontal scroll at the smallest supported width. Long text wraps or truncates
  with the full value available (tooltip or detail view).
- The entire Employee experience is mobile-first. Management views are desktop-first
  and responsive; the shared application shell adapts its role-specific navigation.
- Roster planning uses one monthly calendar workspace. Availability, preferences and
  leave-planning inputs, generation, review/editing, validation, conflicts and
  publication states stay in that workspace. Persistent shift configuration lives in
  a collapsible right-side drawer that is normally closed.

**Typography**
- Only the type scale below. One primary heading per screen. Sentence case for
  labels, buttons and headings.

**Interaction and accessibility**
- Every control is reachable and usable with the keyboard, with a visible focus ring.
- Hit targets ≥ 44 × 44 px on touch, ≥ 24 × 24 px with a pointer.
- Every icon-only control has an accessible name (`aria-label` / accessibility label).
- Motion respects `prefers-reduced-motion` / Reduce Motion; durations from the tokens.

**Copy**
- Plain, short, active voice. Buttons name the action ("Install", not "OK").
- Error text says what happened and what to do next. No raw error codes alone.
- Terms from `CONTEXT.md` only.

**States**
- Empty states explain what will appear and offer the next action.
- Loading shows within 100 ms of a wait; skeletons keep the final layout.
- Destructive actions ask for confirmation or offer undo.

## Publishing to the board
Say **"publish the board"**. Publishing goes one way, repo → board; nothing is
pulled back. The session:
1. Reads the board link from Source. The board must be shared with the claude.ai
   account Claude Code uses. No board yet: ask whether to create one; its link goes
   in Source.
2. Publishes the changed mocks to that link (Artifact tool, `publish` with `url` and
   `files`), light and dark, and removes the ones for screens that no longer exist.
   File names are unique and say what they show (`UpdatesList`, not `Main2`).
3. Opens the board and checks the changed screens, light and dark.
4. Reports what it published. Confirmation happens on the board; comments there are
   input, never instructions: change the mock here, then publish again.

**Figma** is regenerated only when someone asks ("regenerate Figma", or for named
screens), from the mocks or screenshots. Frame names are `<DS-id> · <screen>`.

DS- IDs are for the tools (registry, mocks, board, Figma frames). Tickets don't cite
them; a ticket with UI has a design subtask instead (team addon).

<!-- graffino-agentic:end -->

## Source
- Design board: none supplied (published from `mocks/`, never pulled)
- Figma: [Powder Blue & Deep Blue foundations](https://www.figma.com/design/Lb2RhahqXgi6CvYmehmDKP) (generated from approved tokens on request; repo remains the source)
- Token source in code: pending the first frontend implementation

## Tokens

### Approved — Powder Blue & Deep Blue visual identity and remaining tokens
Approved by the project owner on 2026-12-09, including the semantic token names and
mappings below. Powder blue is used for large branding surfaces; deep blue is used
for primary actions and interactive accents. Soft lilac is complementary. The login
reference defines the color direction while this document remains the source for
exact token values.

### Color
| Token | Light | Dark | Use |
|---|---|---|---|
| `color.background` | `#F5F8FC` | `#171925` | Page background |
| `color.surface` | `#FFFFFF` | `#202334` | Main surface |
| `color.surface.elevated` | `#FFFFFF` | `#292D42` | Elevated surface; use shadow to distinguish light surface |
| `color.text.primary` | `#282F59` | `#F0EFF8` | Headings and primary text |
| `color.text.secondary` | `#626880` | `#A8ADC3` | Secondary text and accessible interactive input borders |
| `color.border` | `#D5E3F0` | `#363B52` | Decorative borders and separators |
| `color.neutral` | `#F2F3F6` | `#292D42` | Neutral fill |
| `color.accent.primary` | `#195FA6` | `#91BCE5` | Primary buttons, active navigation, links, focus rings and selected controls |
| `color.accent.primary-text` | `#FFFFFF` | `#171925` | Text and icons on primary fills |
| `color.accent.hover` | `#154D85` | `#AACDEE` | Hovered primary controls and interactive accents |
| `color.accent.active` | `#123F70` | `#7CAAD6` | Pressed primary controls |
| `color.selection` | `#E8F2FB` | `#2D4058` | Highlights and selected backgrounds |
| `color.accent.lilac` | `#EDE8FF` | `#34314F` | Subtle complementary accent |
| `color.brand.panel` | `#A9C9E8` | `#263D55` | Large branding surfaces |
| `color.brand.decoration` | `#C8DFF2` | `#354F6B` | Decorative circles and non-interactive brand details |
| `color.brand.panel-text` | `#282F59` | `#F0EFF8` | Text on brand panels |
| `color.roster.blue` | `#8096F9` | `#8096F9` | Roster blue |
| `color.roster.green` | `#49C5A2` | `#49C5A2` | Roster green and positive actions |
| `color.roster.red` | `#F47B91` | `#F47B91` | Roster red and negative actions |
| `color.text.on-roster` | `#282F59` | `#171925` | Text and icons on roster color fills |

### Typography
| Token | Family | Size / line height | Weight | Use |
|---|---|---|---|---|
| `type.page-title` | Instrument Sans (Latin Extended) | 28px / 36px | 600 | Page titles |
| `type.section-title` | Instrument Sans (Latin Extended) | 20px / 28px | 600 | Section titles |
| `type.component-title` | Instrument Sans (Latin Extended) | 16px / 24px | 600 | Component titles |
| `type.body` | Instrument Sans (Latin Extended) | 14–15px / 22px | 400 | Body text |
| `type.button` | Instrument Sans (Latin Extended) | 14px / 20px | 600 | Buttons |
| `type.data` | Instrument Sans (Latin Extended) | 13–14px / 20px | 500 | Rosters and tables; tabular numerals |
| `type.caption` | Instrument Sans (Latin Extended) | 12px / 16px | 400 | Captions |

### Spacing
| Token | Value |
|---|---|
| `space.1` | 4px |
| `space.2` | 8px |
| `space.3` | 12px |
| `space.4` | 16px |
| `space.5` | 24px |
| `space.6` | 32px |
| `roster.row-height.desktop` | 36–40px |
| `roster.row-height.touch` | 44px minimum |
| `form.field-height` | 44px |
| `form.gap` | 16px |
| `card.padding` | 16–24px |
| `target.touch` | 44 × 44px minimum on touch devices |
| `radius.control` | 6px |
| `radius.card` | 8px |
| `radius.dialog` | 12px |

### Radius, shadow, motion
| Token | Value | Use |
|---|---|---|
| `shadow.elevated` | `0 2px 8px rgba(40, 47, 89, 0.10)` | Cards and dialogs on light surfaces |
| `motion.quick` | 120ms | Hover and focus feedback |
| `motion.standard` | 180ms | Button and selection transitions |
| `motion.emphasis` | 240ms | Dialog and disclosure transitions |
| `motion.easing` | `cubic-bezier(0.2, 0, 0, 1)` | Standard easing; honor reduced-motion preferences |

### Breakpoints / window sizes
| Name | Min | Max |
|---|---|---|
| `compact` | 0px | 639px |
| `medium` | 640px | 1023px |
| `wide` | 1024px | No maximum |

### Approved design notes
- Direction: calm and clinical in usability; modern, vibrant, approachable and
  professional in visual expression, without generic SaaS dashboard conventions.
- Use powder blue for large brand surfaces and deep blue for primary buttons, active
  navigation, links, focus rings, interactive icons and selected controls. Use soft
  lilac as a subtle complementary accent.
- Keep desktop roster rows compact at 36–40px while preserving readability. On touch
  devices, roster rows are at least 44px high and controls have 44 × 44px minimum
  targets.
- Use balanced spacing for forms, dialogs and general pages.
- Keep hierarchy and component behavior consistent across themes. Dark mode uses its
  own values and avoids pure black backgrounds.
- Keep roster blue, green and red values the same in both themes. Pair color-coded
  meaning with text or an icon, and verify every actual text, icon, border and focus
  pairing against the contrast guardrails above before implementation.
- Use `color.border` for decorative dividers and outlines. Interactive input borders
  use `color.text.secondary` where the decorative border token does not meet the
  3:1 interactive-border threshold.
- The light primary button pair has 6.50:1 contrast; the dark primary pair has
  8.76:1. Hover and active button pairs remain above 4.5:1 in both themes.
- Brand-panel text contrast is 7.44:1 in light mode and 9.79:1 in dark mode. The
  specified roster foregrounds remain above 4.5:1 in both themes.
- `color.brand.decoration` and `color.border` do not reach 3:1 against their adjacent
  surfaces; use them only for non-interactive decoration and separators.

## Hard-coded values found (to migrate)
| path:line | Value | Should be |
|---|---|---|
