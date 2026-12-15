# Browser-test targets for this module, sourced by the shared runner
# (~/Sites/0_ss-mods-maintenance/tools/browser/run.sh) and by .github/workflows/browser-tests.yml.
# Plain bash assignments only. CI tests only the targets with an empty SS<n>_SRC_REF (= this
# checkout).
# Ports are assigned in ~/Sites/0_ss-mods-maintenance/tools/browser/PORTS.md; take new ones there.

BROWSER_PACKAGE="restruct/silverstripe-admintweaks"
# ss6-xd: a second SS6 host (variant target, tools/browser/ci/README.md "Variant targets") with
# xddesigners/silverstripe-grouped-cms-menu instead of symbiote's: both override the CMS menu template,
# so they cannot share a host. It runs only the *.xd.spec.ts specs (playwright.config.ts).
# BROWSER_TARGETS="ss5 ss6"
BROWSER_TARGETS="ss5 ss6 ss6-xd"

# main (4.x) requires framework ^6, so it serves SS6 only. SS5 is served by the v3 line
# (3.x, framework ^4 | ^5), which carries its own copy of these tests with both refs empty; from
# here the runner tests it through a worktree of origin/v3, and CI on main skips it.
SS5_RECIPE="^5"
SS5_PHP="8.3"
SS5_PORT="8861"
SS5_SRC_REF="origin/v3"

SS6_RECIPE="^6"
SS6_PHP="8.3"
SS6_PORT="8862"
SS6_SRC_REF=""
# lumberjack: the SelectiveLumberjack fixture (fixtures/AtBHolder.php, site-tree.spec.ts, #105).
# htmleditor-tinymce: recipe-cms 6 has no HTML editor without it (minimal-editor.spec.ts, #116).
# gridfieldextensions: GridFieldEditableColumns in fixtures/AtBEditableAdmin.php (editable-gridfield.spec.ts, #114)
# and fixtures/AtBParentRecord.php (editable-gridfield-save.spec.ts).
# grouped-cms-menu: symbiote's, the recommended module since 4.16: the "Advanced Config" group and
# the stylesheet that neutralises its menu width and colours (grouped-cms-menu.symbiote.spec.ts).
# The whole suite runs on this host, so every other spec also runs with the grouped menu installed.
# (Up to 4.15 this host carried xddesigners/silverstripe-grouped-cms-menu:^1, now on ss6-xd below.)
SS6_EXTRA_REQUIRE="silverstripe/lumberjack:^4 silverstripe/htmleditor-tinymce:^1 symbiote/silverstripe-gridfieldextensions:^5 symbiote/silverstripe-grouped-cms-menu:^5"

# xddesigners' grouped-cms-menu: the "Advanced Config" group and its CSS fixes
# (grouped-cms-menu.xd.spec.ts, #167), with its Font Awesome CDN stylesheet off
# (fixtures/_config/groupedcmsmenu.yml). Port 8918 in PORTS.md.
SS6_XD_RECIPE="^6"
SS6_XD_PHP="8.3"
SS6_XD_PORT="8918"
SS6_XD_SRC_REF=""
SS6_XD_EXTRA_REQUIRE="silverstripe/lumberjack:^4 silverstripe/htmleditor-tinymce:^1 symbiote/silverstripe-gridfieldextensions:^5 xddesigners/silverstripe-grouped-cms-menu:^1"
