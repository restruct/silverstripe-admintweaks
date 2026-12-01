<?php

namespace Restruct\Silverstripe\AdminTweaks\Shortcodes {

    use SilverStripe\Control\Controller;
    use SilverStripe\Dev\Debug;
    use SilverStripe\Model\ModelData;

    class CurrentYearShortcode extends ModelData
    {
        /**
         * @config string
         */
        private static $shortcode = 'currentyear';

        public function singular_name()
        {
            # Module-namespaced key, English default; the old key belonged to a project (admintweaks#145)
            return _t(self::class . '.SINGULARNAME', 'Current year');
        }

        // Shortcode stuff
        public static function shortcode_attribute_fields()
        {
        }

        // handles [year]
        public static function parse_shortcode($arguments, $content, $parser, $shortcode)
        {
            # The bare year: the shortcode sits inside a line of text (a copyright notice), where a
            # block-level <div> broke the line. Nothing in this module styled .me (admintweaks#145).
            return date("Y");
        }
    }
}
