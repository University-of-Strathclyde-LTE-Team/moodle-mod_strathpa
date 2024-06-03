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

use mod_peerassessment\peerassessment;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . "/lib.php");
$id = required_param('id', PARAM_INT);
$userid = 0;
echo '<pre>';
$groupid = 1;
$group = groups_get_group($groupid);
$members = groups_get_members($groupid);


$cm = get_coursemodule_from_id('peerassessment', $id);
$instance = $DB->get_record('peerassessment', ['id' => $cm->instance]);

var_dump($instance);
$pa = new peerassessment($instance, $groupid);
// var_dump($pa);
peerassessment_update_grades($instance, $userid);
/*
foreach($members as $m) {
    foreach($members as $m2) {
        $pa->rate($m->id, 5, $m2->id);
    }
}

var_dump($pa->ratings);
foreach($members as $m) {
    var_dump($pa->get_student_average_rating($m->id));
}
*/
echo '</pre>';
