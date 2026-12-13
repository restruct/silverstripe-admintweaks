# Changelog

## 3.32.1 (2026-12-13)

### Fixed

- **PHP 8.5: no more `setAccessible()` deprecation from `dev/tasks/QueuedJobProfileTask`** (#166).
  `ReflectionProperty::setAccessible()` has had no effect since PHP 8.1 and is deprecated in PHP
  8.5; the call is commented out (this line requires PHP ^8.1). The same was done for one such
  call and one `imagedestroy()` in the tests.

## 3.32.0 (2026-12-08)

### Added

- **The first database connect is retried while the server restarts** (#160). When MySQL/MariaDB
  restarts (for example needrestart after an OS library update), a process that opened its first
  connection in that gap died with `mysqli_sql_exception (2002)` and sent an error mail and a
  Sentry issue. `RetryingMySQLiConnector` now replaces the framework's `MySQLiConnector` service and
  retries `connect()` only, on codes 2002, 2003 and 1053 only, for at most 30 s in CLI and 3 s in a
  web request. When the budget is used up the original exception is rethrown unchanged; a recovered
  connect logs one `notice` line. Failed queries are never retried. Configurable and switchable
  off: see [Database connect retry](README.md#database-connect-retry).

## 3.31.1 (2026-11-19)

### Fixed

- **Editable GridFields: a click inside a field that renders its own `<table>` no longer opens the
  row.** The row-click rule looked up the clicked cell with `closest('td')`, which stopped at the
  inner table's cell; that cell holds no editable field, so the click was taken for row space and
  opened the record. The rule now matches against the row's own cells only. Same fix as upstream
  silverstripe/silverstripe-gridfieldextensions#477.

## 3.31.0 (2026-11-19)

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

- composer.json now requires PHP `^8.1`: the code already needs PHP 8, so a PHP 7.4 install resolved
  and then failed at runtime.
- PHP 8.4 deprecation "Implicitly marking parameter as nullable" on
  `GeneralHelpers::import_file_asset()` (`$assetPath`) and
  `GridFieldSiteTreeAddNewButton::getAllowedChildren()` (`$parent`): both now declared nullable.

## 3.30.0 (2026-11-18)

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

- **Silverstripe 4: the module no longer takes the application down on a config build** (#143).
  `DedupSymfonyMailerHandler` extends Monolog 3's `SymfonyMailerHandler` and
  `CliSafeMailerSubscriber` extends framework 5's `MailerSubscriber`; SS4 has neither. Because
  silverstripe/config's `PrivateStaticTransformer` calls `class_exists()` on every manifest class,
  both files were loaded on every config build and threw "Class not found", whatever the YAML or
  the `APP_LOG_MAIL_*` variables said. Both now return early when their parent is missing, and the
  error-mail YAML fragment also requires those classes, so it stays off on SS4 (it needs SS5).
- **A failing upstream is no longer re-requested on every call; outbound HTTP requests are
  bounded** (#140, backport of #55 from 4.x). `CacheHelpers::cached_http_request()` only cached a
  200, and `perform_http_request()` throws on a connection failure, so a dead upstream was
  contacted again on every call. Failures and non-200 responses are now cached for
  `CacheHelpers.failure_cache_duration` (60s); a repeat call in that window fails (or returns the
  same response) without a request. Guzzle has no default timeouts (0 = unlimited), so a vanished
  upstream could hold a PHP worker indefinitely: `perform_http_request()` now defaults to 5s
  connect / 10s total (`GeneralHelpers.http_connect_timeout` / `http_timeout`), and a caller's own
  `$options` still win.
- **An invalid JSON or JSON-LD response no longer stays cached for the full TTL** (#138).
  `CacheHelpers::cached_json_request()` and `cached_jsonLD_request()` deleted `md5($reqUrl)`, but
  the response is cached under `md5("cachedResponse_{$reqUrl}")`, so the bad body was kept and
  every call in the window threw again without retrying. They now delete the right key, also on the
  "no JSON-LD at all" exit, which did not invalidate anything.
- **Silverstripe 4: `getLocalPath()` finds files again** (#141). It only built a path when the
  asset adapter was `SilverStripe\Assets\Flysystem\LocalFilesystemAdapter`, which silverstripe/assets
  1.x (SS4) does not have, so it returned `null` for every file there (and
  `GeneralHelpers::getFileAssetsPath()` with it). On SS4 it now uses Flysystem 1's
  `Local::applyPathPrefix()`.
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

## 3.29.0 (2026-11-18)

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

## 3.28.1 (2026-11-18)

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
- `docs/form-fields.md`: the MultivalueSortField section had swallowed the heading of the
  `minimal` editor section, so the README's link to it led nowhere; both sections restored.

## 3.28.0 (2026-11-18)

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

## 3.27.0 (2026-11-18)

### Added

- **Opt-in toggle switch for checkboxes**, CSS only: `CheckboxField::create('Active')->setToggleSwitch()`
  or `->addExtraClass('toggle-switch')`. The native checkbox itself is drawn as a switch
  (`appearance: none`, the knob is a pseudo-element) that looks like the admin's Bootstrap 4 `.custom-switch`, so there
  is no JavaScript and no extra markup: clicks, the keyboard, screen readers, the editable-GridField
  row click and the unchecked-checkbox `0` value all keep working as for a plain checkbox. Works for
  every option of a CheckboxSetField (the class lands on their wrapper) and in
  `GridFieldEditableColumns` columns (build the field in the column's `callback`). Disabled switches
  are faded and cannot be toggled; sizes and colours are CSS custom properties. New
  `ToggleSwitchExtension` on CheckboxField and CheckboxSetField for `setToggleSwitch()` /
  `isToggleSwitch()`. See [Form fields](docs/form-fields.md#toggle-switch).
- New unit test `ToggleSwitchExtensionTest` and browser spec `toggle-switch.spec.ts` (Silverstripe 5):
  drawn as a switch with a knob that moves, a click and the space key toggle it, a visible focus
  ring, a click in an editable GridField does not open the row, disabled cannot be toggled, the value
  is saved on and off. The editable-GridField fixture has a "toggle" tab and the record's edit form
  shows toggle switches.

## 3.26.2 (2026-11-17)

### Fixed

- **Editable GridFields: a click on a widget that replaces a field no longer opens the row** (#114
  follow-up). A toggle switch, select2/chosen, or a date or colour picker hides the field and draws
  its own markup next to it in the cell, so the click landed on that markup and opened the detail
  form as well. A click on markup inside a cell that holds an editable field now belongs to the
  field; a click on the cell itself (its empty space) and in cells without a field still opens the row.

## 3.26.1 (2026-11-17)

### Fixed

- **A long GridField with plain icon actions no longer gives the page a second scrollbar** (#124).
  The screen-reader label inside each icon action (e.g. the edit pencil when the grid has no action
  menu) is absolutely positioned, and nothing between it and the CMS content area was positioned,
  so the labels escaped the scrolling panel and stretched the page. `.grid-field__icon-action` is
  now `position: relative`, as core's action-menu toggle already is.
- **Editable GridFields** (`GridFieldEditableColumns`, #114): the compact-row fix now covers every
  editable field, not only text inputs, so selects, checkboxes and checkbox sets no longer make rows
  tall; cells align on their first line; checkboxes stay inside their cell. A click on a row outside
  its fields opens the detail form again, as in any other GridField; Cmd/Ctrl/Shift-click opens it
  in a new tab, as core does.
- New browser spec `editable-gridfield.spec.ts` (#114): compact rows, first lines aligned, a click on
  a field keeps its behaviour, a click on row space opens the detail form, a row without an edit link
  does nothing, a Cmd/Ctrl-click opens a new tab, a non-editable GridField is unchanged. The SS5 browser host now also installs
  `symbiote/silverstripe-gridfieldextensions` (`SS5_EXTRA_REQUIRE` in `tests/browser/targets.sh`).

## 3.26.0 (2026-11-17)

### Added

- **A `minimal` HTML editor config** (#116) for short rich-text fields: one toolbar line with
  bold, italic, bullet and numbered lists, the link menu and "clear formatting".
  `HTMLEditorField::create('Answer')->setEditorConfig(MinimalEditorConfig::get())`. The getter
  makes a copy of the `cms` config on its first call, so it keeps the link plugins and dialogs
  that admin, cms and asset-admin add to `cms` in their `_config.php`, whatever order those run
  in. Use the getter: up to Silverstripe 5 `HTMLEditorConfig::get()` has no hook for a named
  config, so the name `minimal` only works once the getter has run. Toolbar and options are
  configurable in YAML (`MinimalEditorConfig.minimal_buttons` / `minimal_options`). See
  [Form fields](docs/form-fields.md#the-minimal-html-editor-config).
- New `MinimalEditorConfigTest` and browser spec `minimal-editor.spec.ts` (one toolbar line; the
  link menu opens and its external-link dialog inserts a link).

## 3.25.0 (2026-11-12)

### Added

- **Breached passwords are refused** (on live). `BreachedPasswordValidatorExtension` hooks core's
  `updateValidatePassword` on `PasswordValidator` and fails a password that occurs in the Have I
  Been Pwned data. The lookup uses the range API with padding, so only the first 5 characters of
  the SHA-1 hash leave the server; it times out after 4 seconds and fails open with a logged
  warning. Uses the Guzzle client the module already requires, so no new dependency. Switched off
  outside live, next to the permissive dev password policy.
- **Opt-in: expire a breached password at login** (`BreachedPasswords.expire_on_login: true`).
  Catches passwords set before the check existed: after a successful form login the password is
  looked up, and when breached it is expired, so core's login handler (and MFA's, which defers to
  it) sends the member to the change-password form. Logged as a notice with the member ID.
- New `BreachedPasswordsTest` (HTTP stubbed with a Guzzle MockHandler, no request leaves the run).

## 3.24.0 (2026-11-12)

### Added

- **A page type can pick its own site-tree icon from Bootstrap Icons** (#108):
  `icon_class: 'bi-briefcase'`. The glyph shows in the site tree and in the "Add page" type
  picker, sized and coloured like the SVG page icons, and takes precedence over the class-name
  icons (no default page SVG behind it). Before, admintweaks' `:before { content: none }` removed
  the glyph and the page type showed no icon. See
  [Icons](docs/icons.md#choosing-an-icon-per-page-type).
- **`include_bootstrap_icons` now has three states.** Left unset (the new default, `null`), the
  Bootstrap Icons stylesheet loads by itself as soon as a page type uses a `bi-*` icon class;
  `true` always loads it and `false` never does. The module's own YAML no longer sets it to
  `false`, which would have decided it for every project.
- **`page_icons: false` opts out of admintweaks' page icons** (`SilverStripe\Admin\LeftAndMain`,
  default `true`, so nothing changes unless a project sets it). The SVG icon per page type and the
  default page icon now sit in a stylesheet of their own, `admintweaks-page-icons.css`, which
  `LeftAndMainExtension` only loads while the setting is on; switched off, core's page icons show
  as core renders them. A page type's own `bi-*` icon class still shows its glyph either way. New
  `PageIconsLoadingTest` and browser spec `page-icons-off.spec.ts`. See
  [Icons](docs/icons.md#switching-the-page-icons-off).

### Fixed

- **Every page type gets an icon.** The default page icon was only drawn for class names containing
  "Page" or "SiteTree", so a type such as `FooHolder` rendered blank. It is now the fallback for
  every page type.
- New browser spec `page-icons.spec.ts` with a fixture page type using `icon_class:
  'bi-briefcase'`, and unit tests for when the stylesheet loads (`BootstrapIconsLoadingTest`).

## 3.23.2 (2026-11-02)

### Fixed

- **`SelectiveLumberjack` children no longer show in the site tree once a page is open in the
  editor** (#105). The edit screen loads the tree again from `admin/pages/edit/treeview` and
  `getsubtree`, served by `CMSPageEditController`, and `shouldFilter()` matched only
  `CMSPagesController`, so that tree was not filtered. Core's own `hide_from_cms_tree` handling
  still hid the children listed there, but a child hidden only by Lumberjack's
  `show_in_sitetree: false` showed up. The filter now applies to any `CMSMain` for the tree
  actions only; the edit form and the listview stay unfiltered.
- New browser spec `site-tree.spec.ts` with a SelectiveLumberjack holder fixture opens the holder
  from the Pages screen and from its own edit URL; the SS5 browser host now installs lumberjack.

### Changed

- Added the MIT `LICENSE` file `composer.json` already declared. The README's licence line said
  BSD-3-Clause, which `composer.json` never did; it now says MIT and points at the file.

## 3.23.1 (2026-11-02)

### Fixed

- **Empty GridField title row no longer leaves a blank band** (#96). admintweaks removes core's
  `GridFieldPageCount` from every GridFieldConfig, and that count was the only content of
  `GridFieldToolbarHeader`'s title row in ModelAdmin and in relation grids without a title. The
  row kept rendering as an empty `th` with its padding: a ~24px gap between the "Add new" button
  row and the column headers. `admintweaks.css` now hides that row only while it is empty (both
  fragment divs present and empty, no title or other element in the `th`), so a title or any
  component output keeps it. New browser spec `gridfield-title-row.spec.ts` covers both cases.

### Changed

- Neutral wording in an older CHANGELOG entry and in test data (an `example.com` hostname in a
  dedup test message, #98); the stale `client/dist/js/admintweaks.js.map` regenerated from the current
  source.

## 3.23.0 (2026-10-22)

### Security

- Build toolchain (dev dependencies only): the 3.x lockfile catches up with the bumps `main` already
  had (Dependabot only scans the default branch): follow-redirects 1.16.1, lodash 4.18.1, node-forge
  1.4.0, picomatch 2.3.2, svgo 2.8.4, immutable 5.1.9, and webpack pinned to `~5.104.1` as on `main`
  (newer webpack breaks laravel-mix 6, #64). `client/dist`: CSS byte-identical; the JS differs only
  in webpack's module wrapper syntax (`228(){` instead of `228:()=>{`), same as `main`.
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
  instead of PNG compression and umlaut replacements; SMTP: `APP_SMTP_*` marked Silverstripe 4
  only (use `MAILER_DSN` on 5);
  `EnforceCMSPermission` documented as checking `CMS_ACCESS_CMSMain` for the current user, ignoring
  `$member`.

### Fixed

- `_editorconfig-sample.php`: TinyMCE 6 button names (`blocks` / `styles` instead of `formatselect` /
  `styleselect`) and current doc links (#40). The sample is not loaded by the module.
- **WebP fragment never activated for the suggested package** (#90). `_config/assets.yml` gated on
  `moduleexists: webmen/silverstripe-webp-images`, the abandoned old name of the suggested
  `wedevelopnl/silverstripe-webp-images`, and configured the v0.x class only. It now gates on
  `classexists` per generator class: `TheWebmen\WebpImages\Assets\WebpGenerator` (v0.x, SS4) and
  `WeDevelop\WebpImages\WebpGenerator` (1.0 and 2.x, SS5) in a new `admintweaks-assets-webp-wedevelop`
  fragment, whichever package name installed it.
- **SystemSwitcher: the environment badge lost its left padding in the expanded menu** (#82). The
  reset of core's `.cms-menu__header span { padding-left: 26px }` also matched the badge and, being
  more specific, overrode its own padding. The reset now excludes `.at-system-switcher__env`; a
  browser test asserts the badge padding is symmetric and the name keeps none on the left.

### Removed

- `_config/email.yml`: the `SilverStripe\Control\Email\Mailer.default_message_encoding` key is
  commented out (#90). It was an SS3 `Mailer` config; SS4's `Mailer` is an interface without it and
  SS5/SS6 have no such class, so it never had an effect here.

## 3.22.1 (2026-10-22)

### Security

- Build toolchain (dev dependencies only, nothing shipped changes): lockfile refreshed to
  launch-editor 2.14.2 (from 2.11.1; GHSA-587h-7wmj-h5pm, GHSA-r825-w8mm-5pxw, GHSA-698v-4r3x-3vcv) and shell-quote 1.12.0 (its new minimum is ^1.10.0).
  `client/dist` rebuilt: the JS and CSS are byte-identical.

## 3.22.0 (2026-10-21)

### Deprecated

- **`QueuedJobContextExtension` and `QueuedJobProfileTask` moved to
  restruct/silverstripe-queuedjobs-enhancements 1.7.0** (`Restruct\QueuedJobsEnhancements\Extensions\
  QueuedJobContextExtension`, `Restruct\QueuedJobsEnhancements\Tasks\QueuedJobProfileTask`). When
  those classes exist, this module no longer registers its extension on `QueuedJobDescriptor`
  (`Except: classexists` in `_config/queuedjobs.yml`) and its task disables itself (`isEnabled()`),
  so the job context is recorded once and `dev/tasks/qjob-profile` resolves to the queuedjobs-enhancements
  task. Without queuedjobs-enhancements, or with one older than 1.7.0, both keep working as before.
  `EnhancedErrorFormatter` is unchanged: both extensions set the same `QUEUED_JOB` /
  `QUEUED_JOB_MEMORY` keys in the same format. The copies here will be removed in a future major.

## 3.21.1 (2026-10-14)

### Fixed

- **System switcher: the environment suffix is no longer cut off** (admintweaks#79). With a long
  system name, core's single-line ellipsis on the menu header hid exactly the ` (TEST)` part. The
  suffix is now its own badge after the name (`TEST`: the configured suffix without its spaces and
  one enclosing pair of brackets), which never shrinks; only the name truncates, after wrapping to
  two lines. The collapsed menu shows the badge under the initials. No badge on live (no suffix).
  The admin `<title>`/X-Title, the button's tooltip and its accessible name keep the full label.

### Security

- Build toolchain (dev dependencies only, nothing shipped changes): lockfile refreshed to
  source-map-js 1.2.2 and postcss-selector-parser 7.1.6. The last one has no patched 6.x release, so
  a `resolutions` entry lifts cssnano's `^6` users to 7.1.6. `client/dist` rebuilt: byte-identical.

## 3.21.0 (2026-10-14)

### Added

- **CMS system switcher** (admintweaks#71). For organisations running several CMSes side by side:
  configure `Restruct\Silverstripe\AdminTweaks\SystemSwitcher.systems` (key => `display`, `url`)
  and `current`, and the admin menu header names the CMS you are in, with an environment suffix
  (` (TEST)` / ` (DEV)`, configurable, nothing on live), and opens a dropdown with links to the
  other CMSes. Per-environment URLs go in an `Only: environment:` fragment that overrides only
  `url`. The same label becomes the admin `<title>` (`Example SITE (TEST) - Pages`). Keyboard
  accessible, collapsed menu shows initials, configured strings escaped, non-http(s) URLs left
  out. See the README.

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

## 3.20.8

### Fixed

- **`orm-query`: two `filter[...]` arguments now both apply** (admintweaks#60). Passing two filters
  silently applied only the last one, while the output still reported itself as filtered - so a
  narrower-than-intended result read as a reassuring small number. This is the task people reach
  for to check data before a migration or a destructive task.

  The loss was upstream, not in this task: `CLIRequestBuilder::cleanEnvironment()` parses each CLI
  argument in isolation and then `array_merge()`s the results into `$_GET`
  (framework 5.4.26 `CLIRequestBuilder.php:50-57`), and `array_merge()` overwrites string keys, so
  the second `filter[...]` argument replaced the whole array from the first. The task now re-parses
  `argv` itself and merges the inner arrays, falling back to the request for non-CLI invocations
  where PHP's own query-string parsing already handles repeated bracket keys correctly.

  Verified end-to-end on Silverstripe 5.4 before and after: with `ClassName=Page` alone returning 3
  and `ShowInMenus=0` alone returning 2, the two together returned **2 or 3 depending on argument
  order** before the fix, and **0 either way** after it.

### Changed

- **`orm-query` now names the conditions it actually applied**, on both the listing and the bare
  `count=1` output, instead of only saying `(filtered)`. A result that is narrower than intended
  should not be able to look like a correct answer.

## 3.20.7

### Fixed

- **Two classes extending optional dependencies could fatal the entire application.**
  `MultivalueSortField` (`symbiote/silverstripe-multivaluefield`) and
  `GridFieldConfig_VersionedOrderable` (`symbiote/silverstripe-gridfieldextensions`) now guard on
  their parent class existing, as `SelectiveLumberjack` and `GridFieldSiteTreeAddNewButton`
  already did.

  This was not a dormant error. `silverstripe/config`'s `PrivateStaticTransformer` calls
  `class_exists()` on every class in the manifest during bootstrap
  (`PrivateStaticTransformer.php:43`) to read its config statics, and `class_exists()` autoloads -
  so merely having the file on disk was enough. On any install without those optional modules the
  result was a bootstrap fatal taking down CMS, front end and CLI alike, reported as
  `Class "Symbiote\...\X" not found` from a file nothing had knowingly used.

  Backported from the 4.x line, where it was found while porting to Silverstripe 6.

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
