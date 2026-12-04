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

namespace mod_peerassessment\event;

/**
 * A criterion was added to a peer assessment activity.
 *
 * Criteria changes are audited because changing what students rated, after they rated it, could
 * misrepresent their ratings (GitHub #8).
 *
 * @package    mod_peerassessment
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @property-read array $other {
 *  - array after: the new criterion (name, description, itemnumber, sortorder).
 *  - string reason: why the criteria were changed, if they were unlocked.
 * }
 */
class criterion_created extends \core\event\base {
    /**
     * Set basic properties.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'peerassessment_criteria';
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventcriterioncreated', 'peerassessment');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' added criterion id '$this->objectid' to the peer assessment " .
            "with course module id '$this->contextinstanceid'.";
    }

    /**
     * Check the event data.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['after'])) {
            throw new \coding_exception('The \'after\' value must be set in other.');
        }
    }

    /**
     * Map the criterion id when restoring logs.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'peerassessment_criteria', 'restore' => 'peerassessment_criterion'];
    }

    /**
     * Nothing in 'other' needs mapping when restoring logs.
     *
     * @return false
     */
    public static function get_other_mapping() {
        return false;
    }
}
