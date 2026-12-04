# Design

`[ChromeSettings] Chrome` chooses the frame of the views:

- `katalyst`: the Katalyst customer console (its rail, top bar and command palette, `design:katalyst/parts/chrome_open.tpl`),
  for a user linked to a Katalyst customer. The views then use only the console's components (`ktl-*` of
  katalyst.css): page head, cards, tabs, table, pills, facts, form fields, buttons.
- `standard`: the extension's own frame, `design/standard/stylesheets/ticketsystem.css` (`ts-*`), loaded through
  `[StylesheetSettings] FrontendCSSFileList` and `BackendCSSFileList`.
- `auto` (default): katalyst when possible, else standard.

Every element carries both class sets; each stylesheet styles only its own frame (`.ts-app ...` and the few
`.ktl-app .ts-*` rules for a post's head and body).

Rules kept everywhere:

- No `<style>` and no `style=""` in a template. Colours, radii, spaces and sizes are tokens (`--ts-*`), each colour
  with its dark value (`prefers-color-scheme`).
- Mobile first: 16 px text, 44 px controls, the list is a stack of blocks on phones and a table from 720 px, the
  ticket's details move beside the conversation from 960 px. No sideways scroll.
- Plain words, American English, i18n context `extension/ticketsystem`.

Icons:

- Administration (admin4, admin4l): `<span class="a4-icon a4-bi-<name>" aria-hidden="true"></span>` at the start of a
  button or link, from the icons admin4 defines (`components.css`); see [views.md](views.md).
- Standard and Katalyst frames: `<span class="ts-icon ts-bi-<name>" aria-hidden="true"></span>`. The glyphs are
  copies of Bootstrap Icons 1.13.2 (MIT, licence file next to them) in `design/standard/images/bootstrap-icons/`,
  drawn as CSS masks by `ticketsystem.css`, so they take the text colour, follow dark mode and forced colours, and need
  no font. Katalyst's own `ktl-icon` elements stay. A new icon adds its SVG copy and its `.ts-bi-<name>` rule.

The original templates of ticketsystem 1.x (the ticket's full view and edit forms in the administration) are kept in
`design/standard/override/templates`.
