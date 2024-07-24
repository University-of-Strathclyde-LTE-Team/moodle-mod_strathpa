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

namespace mod_peerassessment\output;

defined('MOODLE_INTERNAL') || die();

// use mod_peerassessment_exter

/**
 * Mobile output class for peer assessment
 * @copyright 2018 Michael Hughes, University of Strathclyde
 * @package mod_peerassessment
 * @license http://www.gnu.org/copyhleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /**
     * Display view of assessment activity
     * @param $args
     */
    public static function view($args) {
    }
    /**
     * Display rating form.
     * @param $args
     */
    public static function rate($args) {
        global $OUTPUT, $USER, $DB;
    }

    /**
     * Display readonly - view
     * @param $args
     */
    public static function readonly_view($args) {
    }
}
