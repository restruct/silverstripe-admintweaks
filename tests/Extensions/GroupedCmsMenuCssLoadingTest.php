<?php

namespace Restruct\Silverstripe\AdminTweaks\Tests\Extensions;

use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Manifest\ModuleLoader;
use SilverStripe\Dev\SapphireTest;

/**
 * The grouped-cms-menu stylesheet (#167) is configured only where xddesigners/silverstripe-grouped-cms-menu
 * is installed (_config/admin.yml, fragment admintweaks-grouped-cms-menu-css, `Only: moduleexists`).
 *
 * The unit CI host does not install that module, so there this is the control that a site without it
 * loads nothing extra; with the module installed it checks the stylesheet is configured. What the
 * stylesheet does in the CMS is checked by the browser spec grouped-cms-menu.spec.ts, whose host
 * installs the module.
 *
 * Compatibility: must run on PHPUnit 9 (SS5) and 11 (SS6). No doc-comment metadata.
 */
class GroupedCmsMenuCssLoadingTest extends SapphireTest
{
    protected $usesDatabase = false;

    private const STYLESHEET = 'restruct/silverstripe-admintweaks:client/dist/css/admintweaks-grouped-cms-menu.css';

    public function testStylesheetIsConfiguredOnlyWithGroupedCmsMenuInstalled()
    {
        $installed = ModuleLoader::inst()->getManifest()->moduleExists('xddesigners/silverstripe-grouped-cms-menu');
        $css = (array) Config::inst()->get(LeftAndMain::class, 'extra_requirements_css');

        if ($installed) {
            $this->assertContains(
                self::STYLESHEET,
                $css,
                'With grouped-cms-menu installed, its admintweaks stylesheet must be required in the CMS'
            );
        } else {
            $this->assertNotContains(
                self::STYLESHEET,
                $css,
                'Without grouped-cms-menu, admintweaks must not require its grouped-cms-menu stylesheet'
            );
        }

        # The main stylesheet is unconditional either way; it also declares the 'FA 7 Free' font
        # faces the grouped-cms-menu stylesheet draws the chevron from
        $this->assertContains('restruct/silverstripe-admintweaks:client/dist/css/admintweaks.css', $css);
    }
}
