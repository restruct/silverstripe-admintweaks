# Admin tweaks for Silverstripe

The small CMS and developer improvements most Silverstripe projects end up writing for themselves,
in one module: a switcher that names the CMS and environment you are in and links to your other
CMSes, page-type icons in the site tree, permission codes next to every permission checkbox,
compact editable GridFields, a toggle switch for checkboxes, a breached-password check, opt-in
ModelAdmin and form-field tweaks, template helpers, deduplicated error mails, and repair tasks for
a migrated asset store. A few sensible defaults apply on install; everything else is switched on
per project. For Silverstripe 6 (the 3.x line covers Silverstripe 4 and 5).

![The Silverstripe CMS Pages section: the menu header reads "Example SITE" with a DEV badge, and its dropdown is open with links to "Example DOCS" and "Example LMS"; the site tree shows page-type icons next to each page](docs/images/system-switcher.png)

*Maintained by [Restruct](https://github.com/restruct). If this module saves you time, you can
[support ongoing maintenance](https://github.com/sponsors/restruct).*

**Namespace:** `Restruct\Silverstripe\AdminTweaks`

## Contents

- [Requirements and versions](#requirements-and-versions)
- [Installation](#installation)
- [Features at a glance](#features-at-a-glance)
- [CMS interface](#cms-interface)
- [GridField](#gridfield)
- [Form fields](#form-fields)
- [Security](#security)
- [Email and error mails](#email-and-error-mails)
- [Templates, SiteConfig and helpers](#templates-siteconfig-and-helpers)
- [Assets and images](#assets-and-images)
- [Tasks](#tasks)
- [QueuedJobs](#queuedjobs)
- [Database connect retry](#database-connect-retry)
- [Malformed session cookies](#malformed-session-cookies)
- [Configuration reference](#configuration-reference)
- [Building the front-end assets](#building-the-front-end-assets)
- [Tests](#tests)

## Requirements and versions

| Branch | Module version | Silverstripe | PHP | Status |
|--------|----------------|--------------|-----|--------|
| `main` | `4.x` | 6 | 8.3+ | active development |
| `v3` | `3.x` | 4, 5 | as Silverstripe requires | security and bug fixes until Silverstripe 5 EOL (April 2027) |
| `3.0` | `3.0` to `3.11.1` | 4, 5 | as Silverstripe requires | legacy, unmaintained: superseded by `v3` from 3.12.0 |
| `v2` | `2.x` | 4 | as Silverstripe requires | legacy, unmaintained: last release 2.4.0 |

`composer.json` on each branch is the source of truth for exact constraints. Upgrading from 3.x?
See [UPGRADING.md](UPGRADING.md): the CMS menu behaviour and the task invocations both changed.
Release history: [CHANGELOG.md](CHANGELOG.md).

Some features build on other modules, which this module does not require. Install the ones you use:

| Module | Needed for |
|--------|------------|
| `symbiote/silverstripe-gridfieldextensions` | `GridFieldConfigs`, versioned ordering, the editable GridField fixes |
| `silverstripe/lumberjack` | `SelectiveLumberjack`, `GridFieldSiteTreeAddNewButton` |
| `silverstripe/htmleditor-tinymce` | the `minimal` HTML editor config |
| `symbiote/silverstripe-multivaluefield` | `MultivalueSortField` |
| `symbiote/silverstripe-queuedjobs` | the queued-job report recipient and job context in error mails |

## Installation

```bash
composer require restruct/silverstripe-admintweaks:^4   # Silverstripe 6
composer require restruct/silverstripe-admintweaks:^3   # Silverstripe 4 / 5
```

Then flush and build the database (`sake db:build --flush`). The [defaults](#applied-on-install)
apply from then on; the rest is switched on in your project's config.

## Features at a glance

| Area | Feature | On by default? | Details |
|------|---------|----------------|---------|
| CMS interface | [System switcher](#system-switcher) between your CMSes, with an environment badge | no, configure | [System switcher](docs/system-switcher.md) |
| | [Page-type icons](#page-icons) in the site tree | yes | [Icons](docs/icons.md) |
| | [Permission codes](#permission-badges) in the Security admin | yes | |
| | [ModelAdmin](#modeladmin-search-open-csv-buttons-off): search open on load, CSV buttons and import off | no | |
| | [Hide Reports and Campaigns](#hide-the-reports-and-campaigns-sections) | no | |
| | [Bootstrap Icon classes](#bootstrap-icon-classes) for buttons | when a page type uses one | [Icons](docs/icons.md#bootstrap-icon-classes) |
| | [Menu grouping](#menu-grouping) under "Advanced Config" | with grouped-cms-menu | |
| GridField | [One record count, no empty title row](#in-every-gridfield) | yes | [GridField](docs/gridfield.md#in-every-gridfield) |
| | [Editable GridFields](#editable-gridfields): compact rows, row click, unchecked boxes saved | yes | [GridField](docs/gridfield.md#editable-gridfields) |
| | [Ready-made configs and components](#gridfield-configs-and-components) | no | [GridField](docs/gridfield.md) |
| Form fields | [Toggle switch](#toggle-switch) for checkboxes | no | [Form fields](docs/form-fields.md#toggle-switch) |
| | [CopyTextField](#copytextfield) with a copy button | no | [Form fields](docs/form-fields.md#copytextfield) |
| | [`minimal` HTML editor config](#minimal-html-editor-config) | no | [Form fields](docs/form-fields.md#the-minimal-html-editor-config) |
| | [More fields and extensions](#more-form-fields) | no | [Form fields](docs/form-fields.md) |
| Security | [Password policy](#password-policy) | yes | [Security](docs/security.md#password-policy) |
| | [Breached passwords refused](#breached-passwords) (Have I Been Pwned) | on live | [Security](docs/security.md#breached-passwords-have-i-been-pwned) |
| | [`EnforceCMSPermission`](#enforcecmspermission) trait | no | [Security](docs/security.md#enforcecmspermission) |
| Email | [Error mails](#email-and-error-mails) with request details and deduplication | when env vars are set | [Email and error mails](docs/email-logging.md) |
| Database | [Connect retry](#database-connect-retry) while the database server restarts | yes, with MySQL/MariaDB | |
| Sessions | [Malformed session cookie](#malformed-session-cookies) gets a new session, not an HTTP 500 | yes | |
| Templates | [Template helpers](#template-helpers), iterators, image placeholders | yes | [Template helpers](docs/template-helpers.md) |
| | [SiteConfig fields](#siteconfig-fields) | no | [SiteConfig](docs/siteconfig.md) |
| | [Cached HTTP requests](#cached-http-requests) | no | [Caching and helpers](docs/caching.md) |
| Assets | [`File::getLocalPath()`](#assets-and-images), image method fallbacks | yes | [Asset path resolution](docs/asset-path-resolution.md) |
| Tasks | [Repair a migrated asset store](#tasks), query the ORM | run by hand | [Tasks](docs/tasks.md) |

## CMS interface

### System switcher

For organisations running several Silverstripe CMSes side by side: the admin menu header names the
CMS you are in, with a badge for the environment, and opens a dropdown with links to the other
CMSes (screenshot at the top). Off until `systems` is configured:

```yaml
Restruct\Silverstripe\AdminTweaks\SystemSwitcher:
  current: site
  systems:
    site: { display: 'Example SITE', url: 'https://www.example.org/admin' }
    docs: { display: 'Example DOCS', url: 'https://docs.example.org/admin' }
```

Per-environment URLs, the badge, initials in the collapsed menu and the browser tab title:
[System switcher](docs/system-switcher.md).

### Page icons

Every page type gets an icon in the site tree and the "Add page" picker: icons for common page
types (Bootstrap Icons as inline SVG, no font files), and a default page icon for every other type.
A page type can pick any Bootstrap Icon itself:

```yaml
App\Pages\FooPortal:
  cms_icon_class: 'bi-briefcase'
```

On by default; `SilverStripe\Admin\LeftAndMain.page_icons: false` keeps core's page icons. The list
of page types, custom SVG icons and the Silverstripe 5 to 6 rename of `icon_class`:
[Icons](docs/icons.md).

### Permission badges

In the Security admin, every permission checkbox on a group shows its permission code, so
similarly named permissions can be told apart. Always on.

![A group's Permissions tab in the Security admin: each permission checkbox, such as "Access to 'Pages' section", is followed by a small badge with its code, such as CMS_ACCESS_CMSMAIN](docs/images/permission-badges.png)

### ModelAdmin: search open, CSV buttons off

Two opt-in settings on any `ModelAdmin` subclass:

```php
class ProductAdmin extends ModelAdmin
{
    // Open the GridField search bar on load instead of hiding it behind the magnifier icon
    private static bool $auto_expand_gridfield_search = true;

    // Hide the scaffolded Export to CSV, Print and Import CSV buttons, and switch the import off
    private static bool $hide_scaffolded_csv_buttons = true;
}
```

![A ModelAdmin with both settings on: the search bar is open above the list, and only the "Add new" button is shown, without Export to CSV, Print or Import CSV](docs/images/modeladmin-tweaks.png)

The scaffolded export just dumps the summary fields, and the default `CsvBulkLoader` import is a
data-integrity risk on synced or managed models. `hide_scaffolded_csv_buttons` also switches the
CSV import itself off (`$showImportForm = false`), not only its button: without that, ModelAdmin
keeps accepting a hand-built import POST. To apply it to every ModelAdmin:

```yaml
SilverStripe\Admin\ModelAdmin:
  hide_scaffolded_csv_buttons: true

# SecurityAdmin is a ModelAdmin too; keep its member/group CSV import if you use it
SilverStripe\Admin\SecurityAdmin:
  hide_scaffolded_csv_buttons: false
```

### Hide the Reports and Campaigns sections

Opt-in since 4.1 ([#54](https://github.com/restruct/silverstripe-admintweaks/issues/54)), and
applied at runtime, so no `After:` ordering is needed to override it:

```yaml
SilverStripe\Admin\LeftAndMain:
  hide_rarely_used_menu_sections: true
```

The sections keep working at their URLs; only the menu items go. While the setting is unset, dev
environments log a one-off notice about the change from 3.x; set it to `false` to keep the sections
and silence the notice. See [UPGRADING.md](UPGRADING.md).

### Bootstrap Icon classes

Standard `bi bi-*` classes for buttons and other admin UI, mirroring core's `.font-icon-*`
pattern. The Bootstrap Icons stylesheet loads from a CDN by itself once a page type uses a `bi-*`
icon class; `include_bootstrap_icons: true` always loads it, `false` never does:

```yaml
SilverStripe\Admin\LeftAndMain:
  include_bootstrap_icons: true
```

```php
FormAction::create('add', 'Add Item')->addExtraClass('bi bi-plus-circle');
```

The CDN URL and icon-only buttons: [Icons](docs/icons.md#bootstrap-icon-classes).

### Menu grouping

With a grouped-menu module installed, the configuration sections (Settings, Archive, Redirects,
Subsites, Queued Jobs and restruct/silverstripe-blockbase's blocks admin, those that are installed)
are grouped under "Advanced Config" in the menu (label "Advanced", translated through
`GroupedCmsMenuLabel.Advanced_Config`), at the bottom of the menu. Nothing to configure.

The recommended module is `symbiote/silverstripe-grouped-cms-menu` (5.x for Silverstripe 6, since
admintweaks 4.16). `xddesigners/silverstripe-grouped-cms-menu` keeps working (see below), but new
sites use symbiote's. Install one of them, never both: both replace the CMS menu template.

The group needs two or more of those sections installed to show as a group.

#### symbiote/silverstripe-grouped-cms-menu

admintweaks configures the group in that module's shape (`children`, `icon`, `priority`) and gives
its sections a `menu_priority` (Settings, blocks, Archive, Redirects, Subsites, Queued Jobs), because
the module orders a group's items by `menu_priority`, not by their order in the YAML.

It also loads a stylesheet that undoes the module's own look, so the menu stays the admin's
(`client/dist/css/admintweaks-grouped-cms-menu-symbiote.css`, only with the module installed):

- the admin's menu width: 180px on desktop and `calc(100% - 59px)` on a phone (the module forces
  220px with `!important` everywhere, also on a phone);
- no separator lines between the menu rows, and a group's items on the admin's menu background;
- in the collapsed sidebar the current group's items are not drawn squashed in the 60px column;
  a click on a group opens the module's flyout, which stays opaque.

The module's accordion, flyout and keyboard handling (Enter and Space toggle a group,
`aria-expanded`) are left as they are.

Your own groups use the same shape:

```yaml
SilverStripe\Admin\LeftAndMain:
  menu_groups:
    Content:
      icon: 'font-icon-p-articles'   # a CSS class, used as-is
      priority: 5                     # the group's place in the menu, higher first
      children:
        - My-App-Admin-NewsAdmin      # menu codes: the class with \ replaced by -
        - My-App-Admin-EventsAdmin
# The order inside a group is the sections' own menu_priority (higher first):
My\App\Admin\NewsAdmin:
  menu_priority: 2
My\App\Admin\EventsAdmin:
  menu_priority: 1
```

Group labels translate through `GroupedCmsMenuLabel.<Code>`, the code being the group name with
spaces as underscores (`GroupedCmsMenuLabel.Advanced_Config`). The module also has
`menu_groups_alphabetical_sorting: true` (on `LeftAndMain`) to sort every group's items by title.

#### Migrating from xddesigners/silverstripe-grouped-cms-menu

1. `composer remove xddesigners/silverstripe-grouped-cms-menu` and
   `composer require symbiote/silverstripe-grouped-cms-menu:^5`.
2. In your own `menu_groups` config, rename each group's `items:` to `children:` and `icon_class:`
   to `icon:`. Then search for leftovers in every config file that sets `menu_groups` (the
   project and any module of your own):
   `grep -rl menu_groups app/_config/ | xargs grep -n 'items:\|icon_class:'` must print nothing.
   **A group left in the xd shape (`items` without `children`) makes every CMS page fail with a
   500** (`Undefined array key "children"`), so do not skip this step.
3. Order: symbiote ignores the order of `children` in the YAML. Give each grouped section a
   `menu_priority` (higher first) where the order matters; a group's own place stays `priority`.
4. Labels: move translations from `XD\GroupedCmsMenu\Group.<Code>` to `GroupedCmsMenuLabel.<Code>`
   in your `lang/*.yml`.
5. Drop all `XD\GroupedCmsMenu\...` config, such as `fontawesome_css: null` and any project CSS
   for `.cms-menu__group-toggle` (that markup is gone).
6. `?flush=1` (or `sake db:build --flush`) and open the CMS: the groups are there, the menu is
   180px wide.

Projects that used `After: '#admintweaks-menugroups-xd'` to override admintweaks' group point that
at `'#admintweaks-menugroups-symbiote'` now. (On the v3 branch, Silverstripe 4/5, the symbiote
fragment is called `admintweaks-menugroups`.)

#### xddesigners/silverstripe-grouped-cms-menu

Still supported: admintweaks configures the same group in that module's shape (`items`,
`icon_class`) and loads its own fixes for that module's menu
(`client/dist/css/admintweaks-grouped-cms-menu.css`; without the module it is not loaded):

- the group toggle chevron is drawn from admintweaks' bundled Font Awesome 7 Free, so it shows
  even with the module's `fontawesome_css: null` (without it a closed group had no arrow and an
  open one an empty box);
- the toggle is as tall as a menu row (52px), so the chevron lines up with the group title;
- in the expanded sidebar a group's items indent their icon along with their text (24px);
- in the collapsed sidebar the toggle is hidden: it would cover the group's icon there, and the
  items open on hover.

That module also removes the Help menu item and loads Font Awesome from a CDN by default; both are
its own settings, see its README. Keeping that CDN stylesheet off is safe for the group toggle:

```yaml
XD\GroupedCmsMenu\Extensions\GroupedCmsMenuExtension:
  fontawesome_css: null
```

(Unless a menu item of yours uses a Font Awesome icon class of its own.)

On Silverstripe 4/5 (the v3 branch) the same group works with `symbiote/silverstripe-grouped-cms-menu` 4.x.

### Smaller fixes

Always on, CSS only unless noted:

- Uploaded images with transparency show on a light checkerboard in upload fields.
- Form inputs use near-black text instead of the admin's grey.
- Elemental blocks lose the faux "stacked" layout, and Elemental's popover is wide enough.
- A JavaScript workaround stops the admin's entwine layer from aborting on HTML comments in
  pjax-loaded forms, which could leave some fields (HTML editors, for example) uninitialised.

## GridField

### In every GridField

`GridFieldPageCount` is removed from the GridField configs, so "View 1-3 of 3" shows once, in the
footer, and the title row that held it is hidden while it is empty. Checkbox sets in the "Search
options" popover no longer overlap, and long option lists scroll. Details:
[GridField](docs/gridfield.md#in-every-gridfield).

### Editable GridFields

For GridFields with gridfieldextensions' `GridFieldEditableColumns`, on install:

![An editable GridField: rows with a text input, a dropdown, a checkbox, a set of three checkboxes, a two-line read-only summary, a toggle switch (on in the first row, off in the second) and an inverted one (on while unchecked, off in the second row where it is ticked), all on one compact line per row; the third row is locked and shows its values as text](docs/images/editable-gridfield.png)

- **Compact rows**: fields no longer bring Bootstrap's form spacing into the row, and cells line
  up on their first line.
- **A click on the row opens the record**, as in any other GridField; a click inside a field's cell
  stays with the field.
- **Unticking a checkbox is saved**: an unticked box posts an empty value instead of nothing.

How each works, and a toggle switch in a column: [GridField](docs/gridfield.md#editable-gridfields).

### GridField configs and components

```php
use Restruct\Silverstripe\AdminTweaks\Forms\GridFieldConfigs;

// Inline editing with drag-and-drop ordering
$config = GridFieldConfigs::editable_orderable();

// Sorting, filtering and ordering, with the usual detail form
$config = GridFieldConfigs::filterable_orderable_recordeditor();
```

Also: `GridFieldConfig_VersionedOrderable` (ordering of versioned records written to live at
once), `SelectiveLumberjack` (hide only the child page types you list from the site tree),
`GridFieldSiteTreeAddNewButton` and `SortableExtension`. All in [GridField](docs/gridfield.md).

## Form fields

### Toggle switch

Draws a checkbox as a switch like the admin's own. CSS only: the checkbox stays a checkbox for the
keyboard, screen readers and the form value.

```php
CheckboxField::create('Active')->setToggleSwitch();
CheckboxSetField::create('Channels', 'Channels', $options)->setToggleSwitch();
```

![Toggle switches in a CMS edit form: a "Tags" checkbox set whose three options are switches, "Red" on and "Green" and "Blue" off; a plain "Locked" checkbox for comparison; a "Featured" switch that is off; and a faded, disabled "Archived" switch; below them inverted switches, ON while unchecked: "Hidden" on, a "Hidden tags" set with "Red" off and "Green" and "Blue" on, a faded disabled "Retired" that is on, and "Excluded" on](docs/images/toggle-switch.png)

`setToggleSwitch()` is a shorthand for `addExtraClass('toggle-switch')`. Disabled switches are
faded. `setToggleSwitchInverted()` shows the switch ON while the box is unchecked, for a stored
negative flag ("Hidden"); display only, so screen readers still announce the real state. In an editable GridField column, read-only behaviour and the CSS custom properties for size
and colour: [Form fields](docs/form-fields.md#toggle-switch).

### CopyTextField

A read-only field with a copy-to-clipboard button, which turns green with a check for two seconds
after copying.

```php
use Restruct\Silverstripe\AdminTweaks\FormFields\CopyTextField;

CopyTextField::create('ApiKey', 'API Key', $apiKey)->setButtonLabel('Copy');
```

![A CMS edit form with a "Copy me" CopyTextField: the value in a read-only input, and next to it the Copy button just after a click, outlined green with a check mark](docs/images/copytextfield.png)

All options: [Form fields](docs/form-fields.md#copytextfield).

### Minimal HTML editor config

An HTML editor config named `minimal` for short rich-text fields: one toolbar line with bold,
italic, bullet and numbered lists, links and "clear formatting". It is a copy of the `cms` config,
so the link dialogs work. Needs `silverstripe/htmleditor-tinymce`.

```php
use Restruct\Silverstripe\AdminTweaks\Forms\MinimalEditorConfig;

HTMLEditorField::create('Answer')->setEditorConfig(MinimalEditorConfig::get());
```

Changing the toolbar and allowing more HTML:
[Form fields](docs/form-fields.md#the-minimal-html-editor-config).

### More form fields

- **MultivalueSortField**: drag-and-drop sorting of a fixed set of options (needs
  `symbiote/silverstripe-multivaluefield`).
- **IpAddressField**: a text field that only accepts an IPv4 or IPv6 address.
- **FormFieldBootstrapExtension** (opt-in): Bootstrap's `form-control`, `form-select` and
  `form-check` classes on front-end form fields.
- **FormFieldTweaksExtension** (opt-in): attributes on a field's holder, Bootstrap validation
  classes, and a floating-label holder template.

All in [Form fields](docs/form-fields.md).

## Security

### Password policy

Core's `RulesPasswordValidator` with minimum length 12, a history of 6 and a minimum test score of
3 on live; minimum length 5 and no history check on dev and test, so a local `admin:admin` works.
How to change it: [Security](docs/security.md#password-policy).

### Breached passwords

On live, a new password that occurs in the [Have I Been Pwned](https://haveibeenpwned.com/Passwords)
breach data is refused. Only the first 5 characters of the password's SHA-1 hash are sent
(k-anonymity), and when the lookup fails the password is accepted and a warning logged. Off on dev
and test. Opt in to also expire a breached password a member logs in with, so they must choose a
new one:

```yaml
Restruct\Silverstripe\AdminTweaks\Security\BreachedPasswords:
  expire_on_login: true
```

All settings: [Security](docs/security.md#breached-passwords-have-i-been-pwned).

### EnforceCMSPermission

A trait that ties a DataObject's `canView`, `canEdit`, `canDelete` and `canCreate` to Pages
section access (`CMS_ACCESS_CMSMain`) of the current user:

```php
class MyDataObject extends DataObject
{
    use \Restruct\Silverstripe\AdminTweaks\Traits\EnforceCMSPermission;
}
```

Note that it ignores the `$member` argument: [Security](docs/security.md#enforcecmspermission).

## Email and error mails

Set in `.env`; each part switches on only when its variables are set.

```ini
# Default sender (Email.admin_email), when the project has not set one
APP_SYSTEM_EMAIL_SENDER="My App"
APP_SYSTEM_EMAIL_ADDRESS="noreply@example.com"

# Error mails, only when all four are set: leave them out on dev and test
APP_LOG_MAIL_RECIPIENT="admin@example.com"
APP_LOG_MAIL_SUBJECT="Error on MyApp"
APP_LOG_MAIL_SENDER="noreply@example.com"
APP_LOG_MAIL_LEVEL="error"
```

Error mails carry the request and server details. The same error is mailed once per 5 minutes and
at most 20 error mails go out per hour, so an outage does not flood the inbox. SMTP is configured
with Symfony Mailer's `MAILER_DSN`; the `APP_SMTP_*` variables of the 3.x line do nothing here.
Formatter, limits and troubleshooting: [Email and error mails](docs/email-logging.md).

## Templates, SiteConfig and helpers

### Template helpers

Available in every template, on install:

```html
<% if $IsDev %>Debug mode<% end_if %>

<% include ImagePlaceholder W=180, H=50, Label='logo' %>

<video src="{$themeDirResourceURL('my-theme')}/video.mp4"></video>

<% loop $Items %>
  <div class="col-{$GroupSize}-of-4">$Title</div>
<% end_loop %>
```

Page helpers, iterators, date and time formatting, shortcodes: [Template helpers](docs/template-helpers.md).

### SiteConfig fields

Opt-in fields for contact details, social media, a browser theme colour, raw HTML in head and body,
logos and theme settings:

```yaml
SilverStripe\SiteConfig\SiteConfig:
  extensions:
    - Restruct\Silverstripe\AdminTweaks\Extensions\SiteConfigExtension
  enable_contact_social_media_fields: true
  enable_raw_head_body_fields: true
```

Every option: [SiteConfig](docs/siteconfig.md).

### Cached HTTP requests

```php
use Restruct\Silverstripe\AdminTweaks\Helpers\CacheHelpers;

$data = CacheHelpers::cached_json_request('https://api.example.com/data', 'GET', [], 3600);
$jsonLdBlocks = CacheHelpers::cached_jsonLD_request('https://example.com/product');
```

More, including `GeneralHelpers`: [Caching and helpers](docs/caching.md).

## Assets and images

- **`$file->getLocalPath()`**: the absolute path of a file on a local disk (for command-line tools
  such as `pdftotext`), found the way the framework itself finds the file, protected store first.
  Returns `null` for a file that is not on a local disk. [Asset path resolution](docs/asset-path-resolution.md).
- **Image method fallbacks**: while the FocusPoint module or Restruct's image cropper is not
  installed, their template methods (`FocusFillMax`, `CroppedFocusedImage` and others) fall back
  to core manipulations, and some Silverstripe 3 names (`SetWidth`, `PaddedImage`) still work.
  [Caching and helpers](docs/caching.md#image-method-fallbacks).
- Image quality 90; WEBP output and MIME upload validation switch on with their modules (see
  [Applied on install](#applied-on-install)).
- **`GeneralHelpers::import_file_asset()`**: stores a downloaded URL or a local file as a File or
  Image. URLs go through the outbound URL checks; a local path or `file:` URL is read only when
  the caller names the directory it must be in. [Caching and helpers](docs/caching.md#import_file_asset).

## Tasks

Three dry-run-by-default tasks that repair asset artifacts left behind by a migration from
Silverstripe 3 or 4 (folders that break the Files section, images stored as plain files, missing
CMS thumbnails), and two developer tools:

```bash
sake tasks:fix-folder-filefilename --apply
sake tasks:fix-misclassified-images --apply
sake tasks:generate-cms-thumbnails --apply
sake tasks:orm-query --class=Member --limit=5
sake tasks:focuspoint-invert-yaxis
```

What each fixes, the order to run them in, and the options: [Tasks](docs/tasks.md).

## QueuedJobs

`ScheduledMethodCall`, the cleanup-broken-jobs task and the `qjob-profile` task moved to
[restruct/silverstripe-queuedjobs-enhancements](https://github.com/restruct/silverstripe-queuedjobs-enhancements).
What this module still does for `symbiote/silverstripe-queuedjobs`: fill
`Email.queued_job_admin_email` from `APP_LOG_MAIL_RECIPIENT` when the project has not set it, and
name the running job in error mails from the queue runner
([Email and error mails](docs/email-logging.md#queued-job-reports)).

## Database connect retry

When the database server restarts (an OS library update, a MariaDB upgrade), it is gone for a few
seconds. A cron run, `sake` command or web request that opens its first connection in that gap
fails with `mysqli_sql_exception (2002)`, and on a live site that means an error mail and a Sentry
issue for every site on the server.

On install, the class behind the framework's `MySQLiConnector` service becomes
`Restruct\Silverstripe\AdminTweaks\ORM\RetryingMySQLiConnector`, which retries the connect, and only
the connect, while the server is not there:

- Retried: error codes 2002 and 2003 (no server on the socket or port) and 1053 (server shutting
  down). Never retried: access denied (1045), unknown database (1049), too many connections (1040)
  or any other error. Those fail at once, as before.
- Waits start at 0.2 s and double up to 2 s, within a time budget: 30 s in a CLI process, 3 s in a
  web request. The web budget stays short because a waiting request holds a PHP-FPM worker, and a
  server that is really down must not fill the pool.
- Budget used up: the first exception is rethrown unchanged, so a real outage is reported exactly
  as without this module.
- Recovered: one line at `notice` level, below the usual error-mail and Sentry levels:
  `Database connection recovered after 6 attempts (waited 5.0s, 5.0s in all; first error 2002: No such file or directory)`.
- A query on a connection that is lost mid-run is never retried or replayed: transactions, locks
  and session state go with the connection. For queued jobs that case belongs to
  `ReconnectsAfterDbGoneAway` in
  [restruct/silverstripe-queuedjobs-enhancements](https://github.com/restruct/silverstripe-queuedjobs-enhancements).

Projects on another connector (PostgreSQL, SQLite) are not affected.

```yaml
Restruct\Silverstripe\AdminTweaks\ORM\RetryingMySQLiConnector:
  retry_enabled: true
  retry_budget_cli: 30       # seconds: cron, sake, queue runners
  retry_budget_web: 3        # seconds: web requests
  retry_initial_delay: 0.2   # first wait, doubled after each attempt (never below 0.05)
  retry_max_delay: 2         # longest single wait
  retry_log_level: notice    # PSR-3 level of the recovery line
```

With `APP_LOG_MAIL_LEVEL="info"` the recovery line is mailed as well; set `retry_log_level: debug`
to keep it out of the mail.

**When to turn it off.** Set `retry_enabled: false` when something else already waits for the
database (a proxy such as ProxySQL in front of it, a container entrypoint that waits for MySQL), or
when every request must fail fast. To take the class out completely, put the framework class back
in a block that loads after this module's:

```yaml
---
Name: app-no-connect-retry
After: '#admintweaks-database-connect-retry'
---
SilverStripe\Core\Injector\Injector:
  MySQLiConnector:
    class: SilverStripe\ORM\Connect\MySQLiConnector
```

A project that sets its own class for the `MySQLiConnector` service replaces this one and loses the
retry; extend `RetryingMySQLiConnector` instead to keep it.

## Malformed session cookies

Since framework 6.1 the session save handlers (`FileSessionHandler` by default) throw
`RuntimeException('Invalid session ID')` when the session cookie does not look like a PHP session id:
too short, too long, or with characters such as `.` or `/`. Bots and scanners send such cookies
(`PHPSESSID=abc`), so each of their requests was an HTTP 500, an error mail and a Sentry issue.
Silverstripe 5 used PHP's own handler and started a new session instead.

On install, the framework's `FileSessionHandler`, `CacheSessionHandler` and `DatabaseSessionHandler`
Injector services get a subclass each (`Guarded*SessionHandler`) which:

- refuses a malformed id in `validateId()`, by the same rule the framework's `read()` applies
  (`AbstractSessionHandler::checkSessionID()`), before the parent builds a file path from it or looks it up in storage;
- turns on `session.use_strict_mode` when the handler is created, right before the session starts.
  PHP then asks `validateId()` about the cookie and issues a fresh session id when the answer is no.
  PHP's default is 0, and then `validateId()` is never called.

A malformed cookie now gets the page and a new session. A real session keeps its id. Strict mode also
means a well-formed id the server never issued (or whose session has expired) is replaced by a new one
rather than adopted: PHP's protection against session fixation.

Not affected: a project on PHP's own handler (`Session.save_handler: null`) and a project that names its
own handler class in `Session.save_handler` or `SS_SESSION_SAVE_HANDLER_CLASS`. Extend the matching
`Guarded*SessionHandler`, or use the `GuardsSessionId` trait in your handler (a subclass of the framework's
`AbstractSessionHandler`) and call
`SessionIdGuard::enableStrictMode()` from its constructor, to keep the guard.

```yaml
Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\SessionIdGuard:
  enabled: true   # false: the framework and PHP decide alone, as without this module
```

**When to turn it off.** With `enabled: false` the subclasses behave exactly like the framework classes
and `session.use_strict_mode` is left as php.ini sets it. Distribution php.ini files set it to 0
explicitly, so the module cannot tell a deliberate 0 from the default: turn the guard off if you need
strict mode off. To take the classes out completely, put the framework classes back in a block that
loads after this module's:

```yaml
---
Name: app-no-session-id-guard
After: '#admintweaks-session-id-guard'
---
SilverStripe\Core\Injector\Injector:
  SilverStripe\Control\SessionHandler\FileSessionHandler:
    class: SilverStripe\Control\SessionHandler\FileSessionHandler
```

## Configuration reference

### Applied on install

- `Session.cookie_secure: true`: session cookies over HTTPS only.
- The first database connect is retried while a MySQL/MariaDB server restarts ([Database connect retry](#database-connect-retry)).
- A malformed session cookie gets a new session instead of an HTTP 500, with `session.use_strict_mode` on ([Malformed session cookies](#malformed-session-cookies)).
- UserDefinedForm submissions are not stored by default (`DisableSaveSubmissions`), for GDPR.
- Image backend quality 90 (`Image_Backend.Quality`).
- URL segments: `&` becomes `-et-` instead of core's `-and-` (no other replacement changed).
- The [password policy](#password-policy) and the [breached-password check](#breached-passwords).
- Cache lifetimes: `cacheblock` (template `<% cached %>`) 24 hours; `appcache` and `adminCache` 1 hour.
- The page icons, permission badges, GridField and editable GridField changes described above.
- From env, only when the project has not set them: `Email.admin_email` and
  `Email.queued_job_admin_email` (see [Email and error mails](#email-and-error-mails)).

### With other modules installed

| Module | What happens |
|--------|--------------|
| `symbiote/silverstripe-grouped-cms-menu` (recommended) or `xddesigners/silverstripe-grouped-cms-menu` | Admin sections grouped under "Advanced Config"; the menu keeps the admin's width and colours ([Menu grouping](#menu-grouping)) |
| `symbiote/silverstripe-queuedjobs` | Job context in error mails; report recipient from env |
| `wilr/silverstripe-googlesitemaps` | Sitemap enabled: 1000 objects per sitemap, Google and Bing notification on, honours `ShowInSearch` |
| `silverstripe/mimevalidator` | MIME upload validation active |
| `wedevelopnl/silverstripe-webp-images` | WEBP output at quality 80 (no Silverstripe 6 release of that module yet) |
| `restruct/silverstripe-shortcodable` | `[currentyear]` and `[featuredimage]` shortcodes registered |

### Settings

| Class | Setting | Default | See |
|-------|---------|---------|-----|
| `SilverStripe\Admin\LeftAndMain` | `page_icons` | `true` | [Page icons](#page-icons) |
| | `include_bootstrap_icons` | unset: when a page type uses a `bi-*` class | [Bootstrap Icon classes](#bootstrap-icon-classes) |
| | `bootstrap_icons_cdn_url` | jsDelivr, bootstrap-icons 1.13.1 | [Icons](docs/icons.md#configuration) |
| | `hide_rarely_used_menu_sections` | unset: shown, with a dev notice | [Hide Reports and Campaigns](#hide-the-reports-and-campaigns-sections) |
| `SilverStripe\Admin\ModelAdmin` | `auto_expand_gridfield_search` | `false` | [ModelAdmin](#modeladmin-search-open-csv-buttons-off) |
| | `hide_scaffolded_csv_buttons` | `false` | [ModelAdmin](#modeladmin-search-open-csv-buttons-off) |
| `Restruct\Silverstripe\AdminTweaks\SystemSwitcher` | `current`, `systems`, `environment_suffixes` | off until `systems` is set | [System switcher](docs/system-switcher.md) |
| `Restruct\Silverstripe\AdminTweaks\Security\BreachedPasswords` | `enabled` | `true` on live, `false` elsewhere | [Security](docs/security.md#settings) |
| | `min_breach_count` | `1` | [Security](docs/security.md#settings) |
| | `expire_on_login` | `false` | [Security](docs/security.md#expiring-a-breached-password-at-login) |
| `Restruct\Silverstripe\AdminTweaks\Forms\MinimalEditorConfig` | `minimal_buttons`, `minimal_options` | one toolbar line | [Form fields](docs/form-fields.md#configuration) |
| `Restruct\Silverstripe\AdminTweaks\Logging\DedupSymfonyMailerHandler` | `dedup_time`, `max_emails_per_window`, `rate_window` | `300`, `20`, `3600` | [Email and error mails](docs/email-logging.md#dedupsymfonymailerhandler) |
| `Restruct\Silverstripe\AdminTweaks\Logging\EnhancedErrorFormatter` | `format_mode`, `server_vars` | `html`, a list of request keys | [Email and error mails](docs/email-logging.md#enhancederrorformatter) |
| `Restruct\Silverstripe\AdminTweaks\ORM\RetryingMySQLiConnector` | `retry_enabled`, `retry_budget_cli`, `retry_budget_web` | `true`, `30`, `3` | [Database connect retry](#database-connect-retry) |
| | `retry_initial_delay`, `retry_max_delay`, `retry_log_level` | `0.2`, `2`, `notice` | [Database connect retry](#database-connect-retry) |
| `Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\SessionIdGuard` | `enabled` | `true` | [Malformed session cookies](#malformed-session-cookies) |
| `SilverStripe\SiteConfig\SiteConfig` | `enable_*` and theme settings | off | [SiteConfig](docs/siteconfig.md) |

## Building the front-end assets

The built CSS and JS in `client/dist/` are committed, so installing the module needs no Node
tooling. To change them, edit `client/src/` and rebuild with [Vite](https://vite.dev), from a
checkout of the module (Node `^20.19` or `>=22.12`; the lockfile is `yarn.lock`):

```bash
yarn install
yarn build    # minified, what gets committed
yarn dev      # unminified, with inline source maps
yarn watch    # as dev, rebuilding on every change
```

`build-assets.mjs` holds the build configuration. The output names (`client/dist/css/admintweaks.css`,
`client/dist/css/admintweaks-page-icons.css`, `client/dist/css/admintweaks-grouped-cms-menu.css`,
`client/dist/css/admintweaks-grouped-cms-menu-symbiote.css`,
`client/dist/css/multivaluesortfield.css`,
`client/dist/js/admintweaks.js`, and the FontAwesome webfonts in `client/dist/fonts/`) are fixed,
because the YAML config and the PHP load them by path. Commit `client/src` and `client/dist`
together, built with `yarn build`.

## Tests

The PHPUnit suite in `tests/` needs a Silverstripe 6 host project with
`silverstripe/recipe-testing`; `.github/workflows/ci.yml` builds one and is the reference.

Browser tests (Playwright, against a real CMS) live in `tests/browser/` and run in
`.github/workflows/browser-tests.yml`. The screenshots in this README and in `docs/` are generated
from the same fixtures; see [tests/browser/screenshots/README.md](tests/browser/screenshots/README.md)
to regenerate them.

## License

MIT, see [LICENSE](LICENSE).
