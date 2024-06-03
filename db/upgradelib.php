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

/**
 * Converts pre 2016092305 instances
 *
 * Pre 2016092305 instances had\;
 * * no option for the number of rating values that could be specified, it
 * was always 5.
 * * no "completion" rating. This is allows the peer assessment to be used as a completion requirement.
 *
 * This step will primarily:
 * * convert these to have a *points* rating of 1-5 (not a scale).
 * @param unknown $dbmanager
 * @package mod_peerassessment
 */
function mod_peerassessment_upgrade_to_2016092305() {
    global $DB;

    return $DB->set_field_select('peerassessment', 'ratingscale', 5, 'ratingscale IS NULL or ratingscale = 0');
}
