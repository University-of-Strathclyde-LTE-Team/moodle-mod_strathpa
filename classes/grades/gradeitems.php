<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_peerassessment\grades;

use core_grades\local\gradeitem\fieldname_mapping;
use core_grades\local\gradeitem\itemnumber_mapping;

/**
 * Grade item mapping for peer assessment.
 *
 * An activity with several Criteria has grade item 0 for the Overall result plus one item per
 * Criterion, numbered 1-999 and different in every activity (see docs/adr/0001). Core's mapping can
 * only describe a fixed list of items, so this deliberately maps item 0 alone:
 *
 * - Listing criterion items here would switch every activity's completion settings to a
 *   multi-item dropdown, for items most activities don't have. Do not add them.
 * - Without this class, core's activity settings code (course/modlib.php, course/moodleform_mod.php)
 *   throws for any item numbered 1-999. get_field_name_for_itemnumber() gives criterion items field
 *   names that don't exist in the settings form, so core skips them instead.
 *
 * @package    mod_peerassessment
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradeitems implements fieldname_mapping, itemnumber_mapping {
    /**
     * Only the Overall result item (0) is mapped; see the class comment.
     *
     * @return array
     */
    public static function get_itemname_mapping_for_component(): array {
        return [0 => ''];
    }

    /**
     * Settings form field name for a grade item's field.
     *
     * Item 0 uses the standard names (gradepass, gradecat, ...). Criterion items get suffixed names
     * that the settings form never contains, so core leaves them alone; the plugin manages them.
     *
     * @param string $component
     * @param int $itemnumber
     * @param string $fieldname
     * @return string
     */
    public static function get_field_name_for_itemnumber(string $component, int $itemnumber, string $fieldname): string {
        if ($itemnumber === 0) {
            return $fieldname;
        }
        return "{$fieldname}_criterion{$itemnumber}";
    }
}
