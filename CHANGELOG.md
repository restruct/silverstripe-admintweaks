# Changelog

## 4.16.2 (2026-12-16)

### Changed

- With `symbiote/silverstripe-grouped-cms-menu`, the items of an open group are a shade darker than
  the menu (`#dde7ed` on `#e9f0f4`; hover/current `#cfdde6`), so the nesting shows without extra
  indent costing menu width.

## 4.16.1 (2026-12-15)

### Changed

- `composer.json` now suggests `symbiote/silverstripe-grouped-cms-menu` (recommended) next to
  `xddesigners/silverstripe-grouped-cms-menu` (alternative); before, only the latter was suggested.

## 4.16.0 (2026-12-15)

### Added

- **First-class support for `symbiote/silverstripe-grouped-cms-menu` 5 (Silverstripe 6), now the
  recommended menu grouping module.** With it installed:
  - the "Advanced Config" group is configured in that module's shape (fragment
    `admintweaks-menugroups-symbiote`: `children`, `icon: 'font-icon-cog'`, `priority: -10`), with
    `menu_priority` on its sections for their order inside the group (the module orders by
    `menu_priority`, not by YAML order). Before, admintweaks configured the group only for the xd
    module, so with symbiote's it did not appear;
  - a stylesheet of its own (`client/dist/css/admintweaks-grouped-cms-menu-symbiote.css`, after the
    module's) undoes the module's look: the menu is the admin's 180px again instead of a forced
    220px, a phone gets the admin's `calc(100% - 59px)` again (the module's `!important` width beat
    it), no separator lines between the rows, a group's items on the admin's menu background, and
    the collapsed sidebar no longer draws the current group inline, squashed in the 60px column.

  Migrating a site from `xddesigners/silverstripe-grouped-cms-menu`: see
  [Menu grouping](README.md#migrating-from-xddesignerssilverstripe-grouped-cms-menu) in the README.
  A group left in the xd shape (`items` without `children`) makes the whole CMS fail with a 500
  under symbiote's module.

### Fixed

- **Group titles of symbiote's grouped menu were truncated** (e.g. "Development" at the 180px menu
  width). The old "Fixes for grouped CMS menu" block in `admintweaks.scss` reserved 34px on every
  group title for a toggle; it now does so only where a toggle is rendered (the SS4/5 admin's
  `.toggle-children` and the xd module's `.cms-menu__group-toggle`).

### Changed

- `xddesigners/silverstripe-grouped-cms-menu` stays supported (its group fragment and CSS fixes are
  unchanged). Its browser tests now run on a separate SS6 host, and also accept the toggle markup of
  that module's pending fix (a `font-icon-down-open` span instead of the Font Awesome `<i>`).

## 4.15.0 (2026-12-15)

### Added

- **CSS fixes for the `xddesigners/silverstripe-grouped-cms-menu` menu** (#167). With that module
  installed (1.0.0), admintweaks now loads `client/dist/css/admintweaks-grouped-cms-menu.css` in
  the CMS (a config fragment with `Only: moduleexists`, so a site without the module loads nothing
  extra):
  - the group toggle chevron is drawn from admintweaks' bundled Font Awesome 7 Free (solid), so it
    shows when the module's `fontawesome_css` is `null`: a closed group had no arrow (an invisible
    click target) and an open one an empty box;
  - the toggle is 52px tall, as a menu row, instead of 44px, so the chevron lines up with the title;
  - in the expanded sidebar a group's items indent their icon by 24px along with their text (the
    module indented only the text); the collapsed sidebar keeps the admin's column;
  - in the collapsed sidebar the toggle is hidden: with a visible chevron it covered the group's
    icon there, and the items open on hover.

  Sites that carry their own copies of these rules (a project `cms.css` or similar, Font Awesome or
  Bootstrap Icons chevrons for `.cms-menu__group-toggle`, the 52px toggle height, the group item
  indent) can drop them after updating. Keeping the module's Font Awesome CDN stylesheet off
  (`fontawesome_css: null`) is now safe for the group toggle.

## 4.14.1 (2026-12-13)

### Fixed

- **PHP 8.5: no more `setAccessible()` deprecation from `dev/tasks/QueuedJobProfileTask`** (#165).
  `ReflectionProperty::setAccessible()` has had no effect since PHP 8.1 and is deprecated in PHP
  8.5; the call is commented out (this line requires PHP ^8.3). The same was done for eight such
  calls and one `imagedestroy()` in the tests, and CI now fails on any PHP deprecation.

## 4.14.0 (2026-12-13)

### Fixed

- **SS6: a malformed session cookie made every page an HTTP 500** (#162). Since framework 6.1 the
  session save handlers throw `Invalid session ID` from `read()` for a cookie such as `PHPSESSID=abc`,
  `..%2F` or `../../etc/passwd`, which bots and scanners send; each such request was a 500 and an error
  mail. The framework's `FileSessionHandler`, `CacheSessionHandler` and `DatabaseSessionHandler`
  services now resolve to `Guarded*SessionHandler` subclasses whose `validateId()` refuses a malformed
  id (by the framework's own `checkSessionID()` rule) before the parent touches it, and which turn on
  `session.use_strict_mode` so PHP asks and issues a fresh id. Real sessions keep their id; an unknown
  well-formed id is replaced instead of adopted (strict mode's session fixation defence). On by
  default, switchable off: see [Malformed session cookies](README.md#malformed-session-cookies).
  Silverstripe 5 (the v3 line) uses PHP's own handler and is not affected.

## 4.13.0 (2026-12-08)

### Added

- **The first database connect is retried while the server restarts** (#160). When MySQL/MariaDB
  restarts (for example needrestart after an OS library update), a process that opened its first
  connection in that gap died with `mysqli_sql_exception (2002)` and sent an error mail and a
  Sentry issue. `RetryingMySQLiConnector` now replaces the framework's `MySQLiConnector` service and
  retries `connect()` only, on codes 2002, 2003 and 1053 only, for at most 30 s in CLI and 3 s in a
  web request. When the budget is used up the original exception is rethrown unchanged; a recovered
  connect logs one `notice` line. Failed queries are never retried. Configurable and switchable
  off: see [Database connect retry](README.md#database-connect-retry).

## 4.12.3 (2026-11-23)

### Fixed

- **SS6: the "Advanced Config" menu group never applied** (#157). It is configured only for
  `symbiote/silverstripe-grouped-cms-menu`, which has no Silverstripe 6 release. A second config
  fragment now sets the same group for `xddesigners/silverstripe-grouped-cms-menu`, the Silverstripe 6
  module, in its `items` / `icon_class` shape.

### Changed

- **The symbiote grouped-menu fragment is commented out on this branch, and `composer.json` now
  suggests `xddesigners/silverstripe-grouped-cms-menu` instead of the symbiote module.** This branch
  is Silverstripe 6 only, and the symbiote module has no Silverstripe 6 release. The v3 branch keeps it.

## 4.12.2 (2026-11-20)

### Fixed

- **SS6: a page with the `[featuredimage]` shortcode answered HTTP 500** (#150). Silverstripe 6 removed
  `SSViewer::fromString()`, which the shortcode and `PageHelpersExtension::RequireCustomTemplatedCSS()` /
  `RequireCustomTemplatedJS()` used to render inline template strings. They now render through the
  injected `TemplateEngine` with the model wrapped in `ViewLayerData`, as `SSViewer` does itself.

## 4.12.1 (2026-11-19)

### Fixed

- **Editable GridFields: a click inside a field that renders its own `<table>` no longer opens the
  row.** The row-click rule looked up the clicked cell with `closest('td')`, which stopped at the
  inner table's cell; that cell holds no editable field, so the click was taken for row space and
  opened the record. The rule now matches against the row's own cells only. Same fix as upstream
  silverstripe/silverstripe-gridfieldextensions#477.

## 4.12.0 (2026-11-19)

### Security

- **`import_file_asset()` reads local files only when the caller opts in** (#151).
  `GeneralHelpers::import_file_asset()` read any local path or `file:` URL it was given, so a
  caller passing user input could copy any file the PHP process can read (`.env`, `/etc/passwd`)
  into the asset store, published by default. Local sources are now refused with a
  `LocalImportRefusedException` unless the new fifth argument, `$localBaseDir`, names the
  directory the file must be in; the path is resolved with `realpath()` first, so `..` and
  symlinks cannot lead outside it. URLs are unchanged and keep going through `OutboundUrlGuard`.
  Whether the source is local is now decided from the string instead of with `is_file()`, which
  also stops `is_file()` opening stream wrappers such as `ftp://` before the guard saw the URL.
  See `docs/caching.md`. **Breaking for callers that import local files:** they throw until they
  pass `$localBaseDir`.

### Fixed

- PHP 8.4 deprecation "Implicitly marking parameter as nullable" on
  `GeneralHelpers::import_file_asset()`: `$assetPath` is now declared `?string`.

## 4.11.0 (2026-11-18)

### Security

- **Outbound fetches check their destination** (#139). `GeneralHelpers::perform_http_request()`,
  the `CacheHelpers::cached_*_request()` methods on top of it, and the URL download in
  `GeneralHelpers::import_file_asset()` now go through the new `OutboundUrlGuard`: http and https
  only; `localhost` and hosts resolving to loopback, private, link-local, reserved and similar
  addresses are refused with an `OutboundUrlRejectedException`; the connection is pinned to the
  checked address; redirects are followed hop by hop (at most `max_redirects`, default 5) and each
  hop is checked. A project that fetches from an internal host lists it in
  `OutboundUrlGuard.allowed_hosts` (names, addresses or CIDR ranges; empty by default). See
  `docs/caching.md`. **Behaviour change:** requests to such hosts that used to work now throw
  until the host is allowed, and Guzzle's own `allow_redirects` option is ignored.
- `import_file_asset()`'s URL download has the connect and total timeouts of
  `perform_http_request()` (`GeneralHelpers.http_connect_timeout` / `http_timeout`, 5s / 10s); it
  had none.

### Fixed

- **An invalid JSON or JSON-LD response no longer stays cached for the full TTL** (#138).
  `CacheHelpers::cached_json_request()` and `cached_jsonLD_request()` deleted `md5($reqUrl)`, but
  the response is cached under `md5("cachedResponse_{$reqUrl}")`, so the bad body was kept and
  every call in the window threw again without retrying. They now delete the right key, also on the
  "no JSON-LD at all" exit, which did not invalidate anything.
- **`FocusFill` has a fallback when FocusPoint is not installed** (#142). The FocusPoint fallback
  extension named its `Fill` mapping `FocusFillFallback`, a method FocusPoint does not have, so
  `$Image.FocusFill(...)` rendered nothing without FocusPoint (and threw in PHP). `FocusFill()` now
  maps to core `Fill()`; `FocusFillFallback()` stays as a deprecated alias.
- composer.json `suggest` lists `symbiote/silverstripe-multivaluefield`,
  `symbiote/silverstripe-gridfieldextensions` and `silverstripe/lumberjack`, which the features
  built on them need (#144).
- `GeneralHelpers::add_tab_if_not_exists()` honours `$insertAfter` (#145): the tab goes after the
  named sibling, or at the end when there is none. It used to land after `Main` whatever was
  passed, and was named after the full path (`Root.Extra`) instead of `Extra`.
- `IpAddressField`'s validation message is translatable, with an English default ("Not a valid IP
  address"); it was hard-coded Dutch (#145).
- **`[currentyear]` returns the bare year** (#145) instead of `<div class="me">2026</div>`, which
  broke the line it sits in. Nothing in this module styled `.me`; a theme that did needs its own
  wrapper now.
- The `[currentyear]` and `[featuredimage]` shortcode labels use module-namespaced keys
  (`<class>.SINGULARNAME`) with English defaults; they used a project-specific key with Dutch
  defaults. Dutch is in `lang/nl_NL.yml` (#145).

### Changed

- Code comments, docblocks and `OrmQueryTask`'s usage examples no longer name project classes or
  namespaces: they use core classes (`SiteTree`) or `App\...` placeholders.

### Removed

- `SiteConfigExtension.enable_subnav_activation_field`: declared and documented, but never read
  (#145). `theme_subnav_slots` covers choosing a sub menu slot, or none.
- `docs/fix-getlocalpath-plan.md`, an internal plan for the `getLocalPath()` rewrite that is in
  the code; its one open point is fixed in signed-asset-urls. `docs/asset-path-resolution.md`
  describes the current behaviour.

## 4.10.0 (2026-11-18)

### Added

- **Inverted toggle switch**, ON while the box is unchecked, for a checkbox that stores a negative
  flag ("Hidden", "Exclude from ...") but should read positively:
  `CheckboxField::create('Hidden')->setToggleSwitchInverted()`, or the classes
  `toggle-switch toggle-switch--inverted` by hand, on the input or on a container (a
  CheckboxSetField, a CompositeField). Display only: the checked state, value and submission are
  unchanged, so the editable-GridField row click and unchecked-checkbox value keep working, and
  screen readers announce the real state (see [Form fields](docs/form-fields.md#inverted-on-while-unchecked)
  for the label). Same custom properties, disabled and focus look as the plain switch.
  `setToggleSwitch()` keeps its signature; `setToggleSwitch(false)` now also removes the modifier.
  New `isToggleSwitchInverted()`.
- Tests: `ToggleSwitchExtensionTest` covers the new methods; `toggle-switch.spec.ts` checks the
  inverted knob position and colours unchecked and checked, click and space, disabled, the
  checkbox-set options, a container with the classes by hand, saving, and in an editable GridField
  row the click that does not open the row and the zero input on uncheck.

### Fixed

- A CheckboxField inside a container that carries the `toggle-switch` class (e.g. a CompositeField)
  is hung in the holder's gutter like a CheckboxField with the class itself, instead of sitting a
  gutter to the right of the other checkboxes and switches.

## 4.9.1 (2026-11-18)

### Removed

- `client/src/scss/_legacy_ss3-tweaks.scss` (SS3-era styles, never compiled) and the unused
  `client/imgs/transparent_bg.svg`. `client/imgs` is no longer in composer.json `expose`, so
  `vendor-expose` stops publishing it.

### Documentation

- README and `docs/` rewritten around a feature overview: each feature gets a short section with
  how to switch it on and one snippet, larger features link to their own page. New pages:
  `docs/security.md` (password policy, breached passwords), `docs/system-switcher.md`,
  `docs/tasks.md`; `docs/gridfield.md` gains an editable GridField section. Option names, defaults
  and method names checked against the code, and wrong or invented ones in `docs/caching.md`,
  `docs/template-helpers.md`, `docs/siteconfig.md`, `docs/form-fields.md` and `docs/gridfield.md`
  corrected.
- Two new screenshots, `docs/images/toggle-switch.png` and `docs/images/editable-gridfield.png`,
  generated by `tests/browser/screenshots/readme.shot.ts` like the others.

## 4.9.0 (2026-11-18)

### Changed

- **The admin CSS and JS are built with Vite 8 instead of laravel-mix 6** (`build-assets.mjs`,
  `yarn build`; see README "Building the front-end assets"). Build tooling only: the output keeps
  its names and paths (`client/dist/css/admintweaks.css`, `admintweaks-page-icons.css`,
  `multivaluesortfield.css`, `client/dist/js/admintweaks.js`, the FontAwesome webfonts in
  `client/dist/fonts/`), and its rules and script logic are the same. What differs in the built
  files: the minifier writes some values differently (colours as hex, `flex:none`, `inset`
  spelled out as `top/right/bottom/left`); the SVG page icons keep their `viewBox` (mix's CSS
  minifier stripped it); `admintweaks.js` is a plain IIFE without the webpack runtime; the webfont
  URLs lose their `?hash` query. Leaving mix drops most build-time advisories (`yarn audit`: 15
  before, 2 after; the 2 left are picomatch GHSA-fc5q-39xc-vjpf through Vite and Sass, which has
  no fixed release and was already among the 15).
- Removed with mix: `webpack.mix.js`, `.babelrc`, `client/dist/mix-manifest.json` (nothing reads
  it), and the committed `admintweaks.css.map` / `admintweaks.js.map` (no built file pointed at
  them, `*.map` is gitignored, and they described the webpack output). Unused devDependencies
  `bootstrap` and `bootstrap-sass` are gone; `bootstrap-icons` stays as the source of the SVG page
  icons (`_page-icons-svg.scss`).

### Removed

- Asset files nothing uses any more (about 43 MB): the full FontAwesome 7.1 web kit under
  `client/fonts/` except the two webfonts the stylesheet bundles and its licence, the eot, svg, ttf
  and woff copies of those fonts and the Bootstrap Icons webfonts in `client/dist/fonts/` (the admin
  loads Bootstrap Icons from the CDN, see `bootstrap_icons_cdn_url`), and the SS3-era images in
  `client/_legacy_icons/` and `client/_legacy_img/`. `client/src/scss/_legacy_ss3-tweaks.scss` stays as the
  record of what was ported; it is not compiled.

### Tests

- New browser spec `editable-gridfield-save.spec.ts`: an editable GridField in a record's edit form
  (a has_many GridField with `GridFieldEditableColumns`), as in real use. A plain checkbox and a
  toggle switch are unticked, the parent is saved and reloaded, and both stay unticked: the
  unchecked-checkbox zero input in `admintweaks.js`. Fails when that entwine rule is disabled.

## 4.8.0 (2026-11-18)

### Added

- **Opt-in toggle switch for checkboxes**, CSS only: `CheckboxField::create('Active')->setToggleSwitch()`
  or `->addExtraClass('toggle-switch')`. The native checkbox itself is drawn as a switch
  (`appearance: none`, the knob is a pseudo-element) that looks like the admin's Bootstrap 5 `.form-switch`, so there
  is no JavaScript and no extra markup: clicks, the keyboard, screen readers, the editable-GridField
  row click and the unchecked-checkbox `0` value all keep working as for a plain checkbox. Works for
  every option of a CheckboxSetField (the class lands on their wrapper) and in
  `GridFieldEditableColumns` columns (build the field in the column's `callback`). Disabled switches
  are faded and cannot be toggled; sizes and colours are CSS custom properties. New
  `ToggleSwitchExtension` on CheckboxField and CheckboxSetField for `setToggleSwitch()` /
  `isToggleSwitch()`. See [Form fields](docs/form-fields.md#toggle-switch).
- New unit test `ToggleSwitchExtensionTest` and browser spec `toggle-switch.spec.ts` (Silverstripe 6):
  drawn as a switch with a knob that moves, a click and the space key toggle it, a visible focus
  ring, a click in an editable GridField does not open the row, disabled cannot be toggled, the value
  is saved on and off. The editable-GridField fixture has a "toggle" tab and the record's edit form
  shows toggle switches.

## 4.7.2 (2026-11-17)

### Fixed

- **Editable GridFields** (`GridFieldEditableColumns`, #114), ported from 3.26.1 and 3.26.2: the
  compact-row fix now covers every editable field, not only text inputs, so selects, checkboxes and
  checkbox sets no longer make rows tall; cells align on their first line; checkboxes stay inside
  their cell. On Silverstripe 6 this also undoes Bootstrap 5's float and label margin on checkbox-set
  items and the extra top margin gridfieldextensions 5 puts on a single checkbox. A click on a row
  outside its fields opens the detail form again, as in any other GridField; Cmd/Ctrl/Shift-click
  opens it in a new tab, as core does. A click on a widget that replaces a field (a toggle switch,
  select2/chosen, a date or colour picker) belongs to the field and does not open the row; a click on
  the cell itself and in cells without a field still does.
- New browser spec `editable-gridfield.spec.ts` (#114): compact rows, first lines aligned, a click on
  a field or a widget keeps its behaviour, a click on row space or empty cell space opens the detail
  form, a row without an edit link does nothing, a Cmd/Ctrl-click opens a new tab, a non-editable
  GridField is unchanged. The SS6 browser host now also installs
  `symbiote/silverstripe-gridfieldextensions` (`SS6_EXTRA_REQUIRE` in `tests/browser/targets.sh`).

## 4.7.1 (2026-11-17)

### Fixed

- **A long GridField with plain icon actions no longer gives the page a second scrollbar** (#124).
  The screen-reader label inside each icon action (e.g. the edit pencil when the grid has no action
  menu) is absolutely positioned, and nothing between it and the CMS content area was positioned,
  so the labels escaped the scrolling panel and stretched the page. `.grid-field__icon-action` is
  now `position: relative`, as core's action-menu toggle already is.

## 4.7.0 (2026-11-17)

### Added

- **A `minimal` HTML editor config** (#116) for short rich-text fields: one toolbar line with
  bold, italic, bullet and numbered lists, the link menu and "clear formatting".
  `HTMLEditorField::create('Answer')->setEditorConfig(MinimalEditorConfig::get())`; on this line
  the name `minimal` works as well. It is a copy
  of the `cms` config made the first time `minimal` is requested (through
  `HTMLEditorConfig.default_config_definitions` and an Injector factory), so it keeps the link
  plugins and dialogs that a `_config.php` adds to `cms` even when that runs after this module's.
  Toolbar and options are configurable in YAML (`MinimalEditorConfig.minimal_buttons` /
  `minimal_options`). Registered only when `silverstripe/htmleditor-tinymce` is installed (now in
  `suggest`). See [Form fields](docs/form-fields.md#the-minimal-html-editor-config).
- New `MinimalEditorConfigTest` and browser spec `minimal-editor.spec.ts` (one toolbar line; the
  link menu opens and its external-link dialog inserts a link). CI and the SS6 browser host now
  install `silverstripe/htmleditor-tinymce`, which recipe-cms 6 does not include.

## 4.6.0 (2026-11-12)

### Added

- **Breached passwords are refused** (on live). `BreachedPasswordValidatorExtension` hooks core's
  `updateValidatePassword` on every password validator (Rules or Entropy) and fails a password that
  occurs in the Have I Been Pwned data. The lookup uses the range API with padding, so only the
  first 5 characters of the SHA-1 hash leave the server; it times out after 4 seconds and fails
  open with a logged warning. Uses the Guzzle client the module already requires, so no new
  dependency. Switched off outside live, next to the permissive dev password policy.
- **Opt-in: expire a breached password at login** (`BreachedPasswords.expire_on_login: true`).
  Catches passwords set before the check existed: after a successful form login the password is
  looked up, and when breached it is expired, so core's login handler (and MFA's, which defers to
  it) sends the member to the change-password form. Logged as a notice with the member ID.
- New `BreachedPasswordsTest` (HTTP stubbed with a Guzzle MockHandler, no request leaves the run).

## 4.5.0 (2026-11-12)

### Added

- **A page type can pick its own site-tree icon from Bootstrap Icons** (#108):
  `cms_icon_class: 'bi-briefcase'`. The glyph shows in the site tree and in the "Add page" type
  picker, sized and coloured like the SVG page icons, and takes precedence over the class-name
  icons (no default page SVG behind it). See [Icons](docs/icons.md#choosing-an-icon-per-page-type).
- **`include_bootstrap_icons` now has three states.** Left unset (the new default, `null`), the
  Bootstrap Icons stylesheet loads by itself as soon as a page type uses a `bi-*` icon class;
  `true` always loads it and `false` never does. The module's own YAML no longer sets it to
  `false`, which would have decided it for every project.
- **`page_icons: false` opts out of admintweaks' page icons** (`SilverStripe\Admin\LeftAndMain`,
  default `true`). The SVG icon per page type and the default page icon now sit in a stylesheet of
  their own, `admintweaks-page-icons.css`, which `LeftAndMainExtension` only loads while the setting
  is on; switched off, core's page icons show as core renders them. A page type's own `bi-*` icon
  class still shows its glyph either way. Mostly for Silverstripe 6 sites, which see admintweaks'
  icons for the first time with this release (see Fixed). New `PageIconsLoadingTest` and browser
  spec `page-icons-off.spec.ts`. See [Icons](docs/icons.md#switching-the-page-icons-off).

### Fixed

- **Page icons did not show on Silverstripe 6 at all.** Core renamed the icon markup to
  `.record-icon` / `.jstree-recordicon`, and `admintweaks.css` only targeted the SS4/5
  `.page-icon` / `.jstree-pageicon`, so the site tree and the "Add page" picker showed core's own
  font icons. The rules now cover both names. A project with its own SCSS for custom page icons
  should add `.record-icon` to its selectors ([Icons](docs/icons.md#adding-custom-page-icons)).
  To keep core's icons instead, set `page_icons: false` (see Added).
- **Every page type gets an icon.** The default page icon was only drawn for class names containing
  "Page" or "SiteTree", so a type such as `FooHolder` rendered blank. It is now the fallback for
  every page type.
- **`include_bootstrap_icons: true` loaded nothing on Silverstripe 6.** `LeftAndMainExtension`
  listened on the SS4/5 hook `init`; LeftAndMain on 6 fires `onInit`.
- New browser spec `page-icons.spec.ts` with a fixture page type using `cms_icon_class:
  'bi-briefcase'`, and unit tests for when the stylesheet loads (`BootstrapIconsLoadingTest`).

## 4.4.2 (2026-11-02)

### Fixed

- **`SelectiveLumberjack` children no longer show in the site tree once a page is open in the
  editor** (#105). The edit screen loads the tree again from `admin/pages/edit/treeview` and
  `getsubtree`, served by `CMSPageEditController`, and `shouldFilter()` matched only the exact
  Pages controller class, so on Silverstripe 6 that tree listed every hidden child. Core does not
  cover for it there: `Hierarchy::getChildrenForTree()` reads `hide_from_cms_tree` off the node the
  tree starts from, not off each holder. The filter now applies to any `CMSMain` for the tree
  actions only; the edit form and the listview stay unfiltered.
- **`SelectiveLumberjack` no longer throws without a current controller.** On Silverstripe 6 CLI
  (`sake db:build`, tasks, queued jobs) `shouldFilter()` called `get_class(null)`, a TypeError, as
  soon as a holder's children were read (for example when unpublishing or deleting a holder).
- New browser spec `site-tree.spec.ts` with a SelectiveLumberjack holder fixture opens the holder
  from the Pages screen and from its own edit URL; the SS6 browser host now installs lumberjack.

### Changed

- Added the MIT `LICENSE` file `composer.json` already declared; the README's licence line points
  at it.

## 4.4.1 (2026-11-02)

### Fixed

- **Empty GridField title row no longer leaves a blank band** (#93). admintweaks removes core's
  `GridFieldPageCount` from every GridFieldConfig, and that count was the only content of
  `GridFieldToolbarHeader`'s title row in ModelAdmin and in relation grids without a title. The
  row kept rendering as an empty `th` with its padding: a ~24px gap between the "Add new" button
  row and the column headers. `admintweaks.css` now hides that row only while it is empty (both
  fragment divs present and empty, no title or other element in the `th`), so a title or any
  component output keeps it. New browser spec `gridfield-title-row.spec.ts` covers both cases.

### Changed

- README restructured (#92, docs only): tagline and screenshots first, defaults and opt-in features
  grouped by area, and corrected against the code (grouped-cms-menu group name, asset build
  script, MIT licence, SS6 `sake` syntax). Newly documented: `include_bootstrap_icons` /
  `bootstrap_icons_cdn_url`, the `orm-query`, `qjob-profile` and `focuspoint-invert-yaxis` tasks,
  and a branch / version / Silverstripe / PHP table. `composer.json`: `description` and
  `keywords` only.
- Neutral wording in an older CHANGELOG entry and in test data (an `example.com` hostname in a
  dedup test message, #97); the stale `client/dist/js/admintweaks.js.map` regenerated from the current
  source.

## 4.4.0 (2026-10-22)

### Security

- **`hide_scaffolded_csv_buttons` now switches the CSV import off, not only its button.** ModelAdmin
  keeps its `ImportForm` / `import` actions routable and only checks the public `$showImportForm`
  property; with `model_importers` unset core registers a generic `CsvBulkLoader` per model. So
  with the setting on, a hand-built POST to `<admin>/<Model>/ImportForm` still imported (the
  bulk loader does check per-record permissions). The extension now also sets
  `$showImportForm = false` before any action runs.

### Changed

- With the setting on project-wide (YAML on `SilverStripe\Admin\ModelAdmin`), SecurityAdmin, which
  is a ModelAdmin too, loses its member/group CSV import as well. Keep it with
  `hide_scaffolded_csv_buttons: false` on `SilverStripe\Admin\SecurityAdmin` (README).
- README and docs corrected against the code (#90): `ScheduledMethodCall` and the
  cleanup-broken-jobs task now point to restruct/silverstripe-queuedjobs-enhancements (they left
  this module); "throttled broken job notifications" replaced by the `queued_job_admin_email` env
  fill that actually exists; "Default Behaviors" lists the real defaults (image quality 90, `&` to
  `-et-`, password policy, cache lifetimes, GoogleSitemap, `GridFieldPageCount` removal, env fills)
  instead of PNG compression and umlaut replacements; SMTP: `APP_SMTP_*` replaced by `MAILER_DSN`
  (the SwiftMailer fragment is off on this line);
  `EnforceCMSPermission` documented as checking `CMS_ACCESS_CMSMain` for the current user, ignoring
  `$member`.

### Fixed

- `_editorconfig-sample.php`: TinyMCE 6 button names (`blocks` / `styles` instead of `formatselect` /
  `styleselect`) and current doc links (#40). The sample is not loaded by the module.
- **`FormFieldTweaksExtension` fataled on Silverstripe 6** for any field carrying a message: it
  imported `SilverStripe\ORM\ValidationResult`, which SS6 moved to
  `SilverStripe\Core\Validation\ValidationResult` (#90). New `FormFieldTweaksExtensionTest` covers
  the is-valid / is-invalid class. The docblock-only `SS_List` import in
  `GridFieldConfig_VersionedOrderable` also points at its SS6 path (`SilverStripe\Model\List`) now.
- **WebP fragment never activated for the suggested package** (#90). `_config/assets.yml` gated on
  `moduleexists: webmen/silverstripe-webp-images`, the abandoned old name of the suggested
  `wedevelopnl/silverstripe-webp-images`, and configured the SS4-only v0.x class. It now gates on
  `classexists: WeDevelop\WebpImages\WebpGenerator`, the class of the current releases. No release
  installs on Silverstripe 6 yet (2.0.1 requires `silverstripe/cms ^5`); the fragment activates once
  one does, and the composer suggest says so.
- **SystemSwitcher: the environment badge lost its left padding in the expanded menu** (#82). The
  reset of core's `.cms-menu__header span { padding-left: 26px }` also matched the badge and, being
  more specific, overrode its own padding. The reset now excludes `.at-system-switcher__env`; a
  browser test asserts the badge padding is symmetric and the name keeps none on the left.

### Removed

- `_config/email.yml`: the `SilverStripe\Control\Email\Mailer.default_message_encoding` key is
  commented out (#90). It was an SS3 `Mailer` config; SS4's `Mailer` is an interface without it and
  SS5/SS6 have no such class, so it never had an effect here.

## 4.3.2 (2026-10-22)

### Security

- Build toolchain (dev dependencies only, nothing shipped changes): lockfile refreshed to
  launch-editor 2.14.2 (from 2.14.1; GHSA-587h-7wmj-h5pm, GHSA-r825-w8mm-5pxw, GHSA-698v-4r3x-3vcv), which pulls shell-quote ^1.10.0 (already 1.12.0).
  `client/dist` rebuilt: the JS and CSS are byte-identical.

## 4.3.1 (2026-10-22)

### Security

- Build toolchain (dev dependencies only, nothing shipped changes): lockfile refreshed to
  follow-redirects 1.16.1 (GHSA-q3jh-wrc6-jgq8, GHSA-8r9p-f939-6h3c). `client/dist` rebuilt: the
  JS and CSS are byte-identical. The 3.x line locks 1.15.11, outside the affected range, and needs
  no release.

## 4.3.0 (2026-10-21)

### Deprecated

- **`QueuedJobContextExtension` and `QueuedJobProfileTask` moved to
  restruct/silverstripe-queuedjobs-enhancements 1.7.0** (`Restruct\QueuedJobsEnhancements\Extensions\
  QueuedJobContextExtension`, `Restruct\QueuedJobsEnhancements\Tasks\QueuedJobProfileTask`). When
  those classes exist, this module no longer registers its extension on `QueuedJobDescriptor`
  (`Except: classexists` in `_config/queuedjobs.yml`) and its task disables itself (`isEnabled()`),
  so the job context is recorded once and `sake tasks:qjob-profile` resolves to the queuedjobs-enhancements
  task. Without queuedjobs-enhancements, or with one older than 1.7.0, both keep working as before.
  `EnhancedErrorFormatter` is unchanged: both extensions set the same `QUEUED_JOB` /
  `QUEUED_JOB_MEMORY` keys in the same format. The copies here will be removed in a future major.

## 4.2.1 (2026-10-14)

### Fixed

- **System switcher: the environment suffix is no longer cut off** (admintweaks#79). With a long
  system name, core's single-line ellipsis on the menu header hid exactly the ` (TEST)` part. The
  suffix is now its own badge after the name (`TEST`: the configured suffix without its spaces and
  one enclosing pair of brackets), which never shrinks; only the name truncates, after wrapping to
  two lines. The collapsed menu shows the badge under the initials. No badge on live (no suffix).
  The admin `<title>`/X-Title, the button's tooltip and its accessible name keep the full label.

### Security

- Build toolchain (dev dependencies only, nothing shipped changes): lockfile refreshed to
  shell-quote 1.12.0, source-map-js 1.2.2 and postcss-selector-parser 7.1.6. The last one has no
  patched 6.x release, so a `resolutions` entry lifts cssnano's `^6` users to 7.1.6. `client/dist`
  rebuilt: byte-identical.

## 4.2.0 (2026-10-14)

### Added

- **CMS system switcher** (admintweaks#71). For organisations running several CMSes side by side:
  configure `Restruct\Silverstripe\AdminTweaks\SystemSwitcher.systems` (key => `display`, `url`)
  and `current`, and the admin menu header names the CMS you are in, with an environment suffix
  (` (TEST)` / ` (DEV)`, configurable, nothing on live), and opens a dropdown with links to the
  other CMSes. Per-environment URLs go in an `Only: environment:` fragment that overrides only
  `url`. The same label becomes the admin `<title>` (`Example SITE (TEST) - Pages`). Keyboard
  accessible, collapsed menu shows initials, configured strings escaped, non-http(s) URLs left
  out. See the README. Same feature as 3.21.0 on the 3.x line.

  Nothing changes until `systems` is configured: the module now overrides core's
  `LeftAndMain_MenuLogo.ss` include, but with the switcher off it renders core's own template
  file, so the header stays exactly what the installed admin ships (covered by a unit test that
  compares the two, and a browser spec).

  The title: core `LeftAndMain::getApplicationName()` has no extension hook, so
  `SystemSwitcherExtension::onBeforeInit()` sets `application_name` for the handling
  controller's class for that request. That reaches the `<title>`, the `X-Title` header the CMS
  retitles the tab from after pjax navigation, and `$ApplicationName` in the menu, without a
  LeftAndMain subclass or a copy of `LeftAndMain.ss`. It is computed from the configured name
  each time, so the suffix is never doubled. `LeftAndMain`'s own config is left alone.

### Changed

- `client/dist` rebuilt with the current lockfile's toolchain: besides the switcher, the minified
  JS differs only in minifier output (eg method shorthand), no behaviour change.

## 4.1.3 (2026-10-12)

- Added `restruct/silverstripe-favicons` to `suggest`: it generates the favicon, touch icons and web
  manifest from one PNG and adds the tags to the login pages, the CMS and the site.

## 4.1.2 (2026-10-08)

### Fixed

- **`GridFieldSiteTreeAddNewButton` fatalled on Silverstripe 6** (admintweaks#61). It called
  `SiteTree::page_type_classes()`, which cms 6 removed, so any Lumberjack GridField using the button
  (including the one `SelectiveLumberjack` builds) errored as soon as a parent could add children.
  It now uses `ClassInfo::getValidSubClasses()` plus the `updateAllowedSubClasses()` hook, invoked
  with extensions as `CMSMain` does, so `hide_pagetypes` and project extensions that drop page types
  both apply. A parent without
  `hide_from_cms_tree` no longer raises a `foreach()` warning, and the method signature now declares
  `?SiteTree` explicitly (PHP 8.4 deprecation).
- **`SelectiveLumberjack` never filtered the site tree on Silverstripe 6** (admintweaks#62). It only
  filtered on `CMSPagesController`, which cms 6 removed; `CMSMain` serves `admin/pages` there. The
  filter now matches whichever of the two serves the Pages section, still for `treeview` and
  `getsubtree` only. **Visible on upgrade:** Lumberjack children hidden from the Pages section's
  tree on 3.x are now hidden there on 4.x too. The tree beside a page being edited
  (`admin/pages/edit`, `CMSPageEditController`) stays unfiltered, as it was on 3.x.

### Tests

- Regression test pinning the queued-job report recipient to `APP_LOG_MAIL_RECIPIENT`
  (admintweaks#57; the fix itself shipped in 3.20.4 and has been on this line since 4.1.0).
- `GridFieldSiteTreeAddNewButton` tests cover the `canCreate()` guard and extension-dropped page
  types, through a test-only SiteTree extension (no test DataObjects).
- The Lumberjack tests skip when `silverstripe/lumberjack` is not installed.

## 4.1.1 - 2026-10-02

### Fixed

- **`auto_expand_gridfield_search` did nothing on Silverstripe 6** (admintweaks#65). The GridField
  got its `at-auto-expand-search` marker class, but the search bar stayed closed: the script waited
  for the `grid-field__filter-open` toggle, and framework 6 renders that toggle as a plain
  `button[name=showFilter]` without the class. The script now matches both markups. The browser
  spec for this opt-in, previously marked fixme on SS6, now runs and passes there. The 3.x line
  (Silverstripe 5) was not affected.

## 4.1.0

**The Silverstripe 6 line, rebuilt.** Silverstripe 4 and 5 continue on the 3.x line (branch `v3`)
until Silverstripe 5 reaches end of life in April 2027. Nothing here is backported; 3.x cannot be
installed on Silverstripe 6. Upgrade guide: [UPGRADING.md](UPGRADING.md).

`4.0.0`-`4.0.2` were tagged from an earlier Silverstripe 6 attempt that shipped without tests, with
one of the six tasks, and with `symbiote/silverstripe-gridfieldextensions` as a hard requirement.
This release restores the full module on top of the maintained line.

**One thing to check if you are on `4.0.x`:** `symbiote/silverstripe-gridfieldextensions` is optional
again. If your project used it only because admintweaks pulled it in, require it explicitly -
`composer require symbiote/silverstripe-gridfieldextensions` - before upgrading.

Requires PHP `^8.3` and `silverstripe/framework ^6`.

### Changed

- **Hiding the Reports and Campaigns CMS sections is now OPT-IN** (admintweaks#54). Up to 3.x the
  module shipped `ignore_menuitem: true` for both controllers. Two problems, both silent: a QoL
  module removing whole core CMS sections is surprising (the section still answers at its URL, so
  a project adding its own `Report` subclass reads it as "the report did not register"); and the
  documented override did not work as documented, because same-key scalar config is decided by
  config *fragment order*, not project-beats-vendor, so `ignore_menuitem: false` silently lost
  unless the project fragment also carried `After: '#admintweaks-leftandmain'`.

  Set it once, no `After:` needed:

  ```yaml
  SilverStripe\Admin\LeftAndMain:
    hide_rarely_used_menu_sections: true
  ```

  The setting is deliberately nullable. `null` (not decided) shows the sections and logs a one-off
  **dev-only** notice, since that is exactly the population that may have relied on the 3.x
  default; setting it to either `true` or `false` acknowledges the change and silences it.
  Applied at runtime, so a project setting `ignore_menuitem` itself always wins.

- **Tasks are `symfony/console` commands.** Silverstripe 6 rebuilt `BuildTask` on `PolyCommand`,
  so all six tasks take declared options rather than request variables: `--apply` instead of
  `apply=1`, `--filter='Field:Op=Value'` instead of `filter[Field:Op]=Value`, `--group-by`
  instead of `groupBy`. `FocusPointInvertYaxisTask` is reachable as `tasks:focuspoint-invert-yaxis`
  rather than by class name. Full table in UPGRADING.md - **check your crons**.

- Password policy config follows the framework into `SilverStripe\Security\Validation`. The
  service is pointed at `RulesPasswordValidator`, because Silverstripe 6 defaults to
  `EntropyPasswordValidator`, which has no `MinLength`/`HistoricCount`/`MinTestScore` - leaving
  the old key in place would have dropped this module's password policy with no error.

### Fixed

- **`FocusPointInvertYaxisTask` zeroed every focus point instead of inverting it.** The update ran
  `assignSQL('FocusPointY', "'FocusPointY' * -1")`. The framework connects with `sql_mode=ANSI`
  (`MySQLDatabase::$sql_mode`), under which `"FocusPointY"` is an identifier - but `'FocusPointY'`
  is a string literal in *every* MySQL mode, and `'FocusPointY' * -1` evaluates to `0`. Verified
  directly against MySQL with a control. Now double-quoted.
- **`FocusPointInvertYaxisTask` died with a `DatabaseException` when FocusPoint was not installed**,
  instead of its intended no-op: it called `DB::field_list()` on the `Image` table without checking
  the table exists. `Image` carries no fields of its own, so there is no such table unless
  something (normally FocusPoint itself) added one.
- **A failing upstream is no longer re-requested on every call** (admintweaks#55).
  `CacheHelpers::cached_http_request()` only ever wrote to cache on a 200, and the underlying
  `GeneralHelpers::perform_http_request()` *throws* on a connection failure - so the common
  real-world failure never even reached the cache write, and a dead upstream was contacted again
  on every single call. The cache stopped working exactly when it was needed most. Failures are
  now cached on their own short TTL (`CacheHelpers.failure_cache_duration`, default 60s), and a
  repeat call inside that window fails immediately without touching the network. The
  caller-visible contract is unchanged: failures still throw, non-200s are still returned.
- **Outbound HTTP requests are bounded** (admintweaks#55). Guzzle ships no default `timeout` or
  `connect_timeout` (`configureDefaults()` sets neither, so both are 0 = unlimited), so an
  outbound call on a render path against a vanished upstream blocked indefinitely and pinned a
  PHP-FPM worker - one crawler burst on such a page then saturates the pool and 504s the whole
  site, which is what took a production site down on 2026-08-17. Defaults are now 5s connect /
  10s total, configurable via `GeneralHelpers.http_connect_timeout` and
  `GeneralHelpers.http_timeout`, and a caller passing its own `$options` still wins.
- **Two classes extending optional dependencies could fatal the entire application.**
  `MultivalueSortField` (`symbiote/silverstripe-multivaluefield`) and
  `GridFieldConfig_VersionedOrderable` (`symbiote/silverstripe-gridfieldextensions`) now guard on
  the parent existing, as `SelectiveLumberjack` and `GridFieldSiteTreeAddNewButton` already did.
  This was not dormant: `silverstripe/config`'s `PrivateStaticTransformer` calls `class_exists()`
  on every manifest class during bootstrap, which autoloads the file and fatals CMS, front end and
  CLI alike on any install without those optional modules. **Affects the 3.x line identically.**

### Removed

- `Email\CliSafeMailerSubscriber` and `_config/mailer.yml`. They backported the Silverstripe 6 fix
  for emails fataling with no current controller (3.20.6, below). The `$CurrentPageURL` rewrite
  that caused it does not exist anywhere in Silverstripe 6 (0 occurrences, against 1 for
  `urlRewriter` and 3 for `absoluteURLs` as controls), so there is nothing left to patch.
- The SwiftMailer SMTP config fragment. It could not activate from Silverstripe 5 onwards; use
  `MAILER_DSN`.

- **Two `--filter` arguments now both apply** (admintweaks#60). On the 3.x line two
  `filter[...]` CLI arguments silently collapsed to the last one: framework's
  `CLIRequestBuilder` parses each argument in isolation and `array_merge()`s the results, which
  overwrites string keys. The query still reported itself as filtered, so a
  narrower-than-intended result read as a reassuring small number.

  This line cannot reproduce it - tasks are symfony/console commands and `--filter` is declared
  `VALUE_IS_ARRAY`, so repeats collect rather than overwrite. Verified against a real dataset:
  two filters AND correctly and give the same answer in either order, where "last filter wins"
  would have returned a different count per order. Pinned by tests so the option declaration
  cannot quietly regress.

### Added

- **Continuous integration** (`.github/workflows/ci.yml`): the suite on Silverstripe 6 against PHP
  8.3 and 8.4 with MariaDB, plus a real `db:build` and `sake config:audit` on a booted host app -
  the previous Silverstripe 6 attempt failed on a bootstrap fatal, which no unit test catches.
- Tests for the opt-in menu behaviour, including an end-to-end check that drives the real CMS
  controller and reads the rendered menu (51 tests total, up from 46).
- Rendering tests for `CopyTextField`. The suite asserted `getTemplates()` contained the template
  path but never rendered it, so a removed template accessor would have passed unnoticed.

## 3.20.6

### Fixed

- **Emails now send when no controller is current** (admintweaks#59). This is a backport of the SS6
  framework fix: [silverstripe/framework#11678](https://github.com/silverstripe/silverstripe-framework/issues/11678),
  fixed by [PR #11690](https://github.com/silverstripe/silverstripe-framework/pull/11690), merged 2025-04-14 into 6.0 only.
  - In SS5, `MailerSubscriber::updateUrls()` runs `HTTP::absoluteURLs()` on every email body, and
    that method first does `str_replace('$CurrentPageURL', Controller::curr()->getRequest()->getURL(), ...)`
    (framework 5.4.26 `HTTP.php:68`). With no controller on the stack (bare CLI scripts, shutdown
    functions, buffered log flushes, anything after `popCurrent()`) every email fataled with
    `Call to a member function getRequest() on null`.
  - That covered admintweaks' error-log mails AND plain `Email::send()`, including
    `symbiote/silverstripe-queuedjobs` `QueuedJobService::checkJobHealth()`'s broken/stalled-job report.
  - For log mails, Monolog rethrew the error at the `$logger->error()` call site: a queued job that
    merely logged an error was marked Broken, and handlers below the mail handler never received the record.
  - New `Email\CliSafeMailerSubscriber` (wired in `_config/mailer.yml` by Injector-replacing
    `SilverStripe\Control\Email\MailerSubscriber`) uses the SS6 `absoluteURLs()`: the same URL rewriting
    minus the unused `$CurrentPageURL` step. Relative URLs are still made absolute.
  - Behaviour change: a literal `$CurrentPageURL` placeholder in an email body is no longer
    substituted, same as SS6. Nothing in framework/CMS used it.
  - **Maintenance cost:** the framework's `onMessage()` helpers are private, so `applyConfig()`,
    `setTo()`, `setFrom()` and `updateUrls()` are verbatim copies from framework 5.4.26 (~60 lines).
    Re-diff them against `vendor/silverstripe/framework/src/Control/Email/MailerSubscriber.php` on
    framework minor bumps. `updateOnMessage` extensions keep working.
  - **Drift guard:**
    - Framework `MailerSubscriber.php` is byte-identical in every stable 5.x tag (5.0.0-5.4.30,
      verified 2026-09-14), so the copies are exact for the whole `^5` range this line allows.
    - A test pins a hash of each copied parent method and fails if a framework release changes one.
    - The override is `Only: classexists`, so it stays inert on SS4 (which has no `MailerSubscriber`).
    - SS6 cannot install this line.
  - **SS6 removal note:** drop `src/Email/CliSafeMailerSubscriber.php` and `_config/mailer.yml` on the
    SS6 line (main / 4.x); the framework already contains the fix there.
- **A failing error-email send no longer throws into the code that logged** (secondary safety net).
  - `DedupSymfonyMailerHandler::send()` now wraps `parent::send()`. On any remaining send failure
    (transport down, rejected credentials, invalid address) the reason plus the original record go
    to PHP's `error_log()`, not the logger, which would recurse.
  - The log call no longer throws, and handlers below the mail handler still receive the record.

## 3.20.5

### Fixed

- **Env-based email config no longer clobbers an explicitly-set project value** (admintweaks#58).
  `_config.php` set `admin_email` (from `APP_SYSTEM_EMAIL_ADDRESS`/`_SENDER`) and
  `queued_job_admin_email` (from `APP_LOG_MAIL_RECIPIENT`) **unconditionally**, overwriting any value
  the project had explicitly assigned in YAML — the opposite of the intended "sane default, explicit
  wins" behaviour (e.g. a project's `queued_job_admin_email: admin@example.com` was silently replaced
  by the env value). Both are now **fallback-only**: env fills them only when the project hasn't set
  them. An explicit value always wins; `false` remains the opt-out for `queued_job_admin_email`.

## 3.20.3

Error-mail handler: fix a fatal on malformed request hosts, and cap the flood risk.

### Fixed

- **Error-notification email no longer fatals when the request Host is malformed.**
  `ErrorNotificationEmail` set its `from` via `calls: setFrom`, but `Email::__construct()`
  resolves `setFrom($from ?: getDefaultFrom())` itself — so the `calls` override arrived
  too late and `getDefaultFrom()` had already run. `getDefaultFrom()` falls back to
  `no-reply@<Director::host()>`; on a request with a trailing-dot FQDN Host (scanner
  traffic, e.g. `www.example.com.`) while `admin_email` is momentarily empty (it can be,
  during early-bootstrap error logging) that yields an RFC-2822-invalid address and a
  **fatal** — turning any logged error into an HTTP 500. `from` is now passed as the
  first **constructor** argument, so `getDefaultFrom()` is never reached. (admintweaks#56)

### Added

- **Global rate cap on error emails** (`DedupSymfonyMailerHandler`), on top of the
  existing same-content deduplication. `max_emails_per_window` (default 20) bounds the
  total error emails sent in any `rate_window` (default 3600s) **regardless of message
  content** — closing the flood vector where an attacker triggers errors whose message
  varies per request (embedding the URL/host, or walking many paths), defeating the
  content dedup and sending one email per request. At the cap, one "further errors
  suppressed" notice is sent, then the rest are silent for the window; all errors are
  still written to the log / Sentry. Set `max_emails_per_window: 0` to disable the cap
  (content dedup still applies).
