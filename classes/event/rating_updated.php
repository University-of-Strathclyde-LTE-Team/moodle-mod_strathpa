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

use core\event\assessable_submitted;

defined('MOODLE_INTERNAL') || die();

/**
 * Represents a change to an existing Peer Assessment Rating.
 *
 * @package mod_peerassessment
 * @since Moodle 3.2
 * @copyright University of Strathclyde
 * @author Michael Hughes
 * @property-read array $other {
 *  - int groupid: Moodle ID of the group affected.
 * }
 */
class rating_updated extends assessable_submitted {
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'peerassessment_ratings';
    }
    public function get_description() {
        return "The user with id '$this->userid' updated ratings for group '$this->relateduserid's rating for group id '{$this->other['groupid']}' in peer assessment module id '$this->contextinstanceid'.";
    }
    public static function get_name() {
        return get_string('eventratingupdated', 'peerassessment');
    }
}
