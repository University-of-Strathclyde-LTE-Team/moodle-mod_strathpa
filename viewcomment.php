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

// use mod_peerassessment;
use core\context\module;
use mod_peerassessment\output\rating_data;
use mod_peerassessment\peerassessment;

require(__DIR__ . '/../../config.php');
// require_once("{$CFG->dirroot}/mod/peerassessment/locallib.php");
// set_debugging(DEBUG_NORMAL);
$id      = required_param('id', PARAM_INT);             // Course Module ID

$cm = get_coursemodule_from_id('peerassessment', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$pa = $DB->get_record('peerassessment', ['id' => $cm->instance], '*', MUST_EXIST);
$userid = required_param('userid', PARAM_INT);
$groupid = required_param('groupid', PARAM_INT);
$mode = optional_param('mode', 0, PARAM_INT);
require_login($course, false, $cm);

$context = module::instance($cm->id);
$canmanage = has_capability('mod/peerassessment:viewreport', $context, $USER);

$tdata = [];
$painstance = new peerassessment($pa, $groupid);
$user = core_user::get_user($userid);
$group = groups_get_group($groupid);

$url = new moodle_url(
    '/mod/peerassessment/viewcomment.php',
    [
        'id' => $id,
        'groupid' => $groupid,
        'userid' => $userid,
        'mode' => $mode,
    ]
);

$backurl = new moodle_url('/mod/peerassessment/view.php', [
    'id' => $id,
    'groupid' => $groupid,
    'mode' => $mode,
]);
$PAGE->set_url($url);
$PAGE->set_button($OUTPUT->render(new single_button($backurl, 'Back to Group', 'GET')));



$tdata['criteriaheadings'] = rating_data::criteria_headings($painstance, $context);
$tdata['criteriacount'] = count($tdata['criteriaheadings']);
$tdata['myratings'] = rating_data::given_ratings($painstance, $user->id, $OUTPUT);
$tdata['comment'] = $painstance->get_comment($user->id);

$PAGE->set_title($pa->name);
$PAGE->set_heading($course->fullname);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('heading_viewcomment', 'peerassessment', [
        'activity' => $pa->name,
        'groupname' => $group->name,
        'username' => fullname($user),
]));
        // [$pa->name .'-'. fullname($user));
echo $OUTPUT->render_from_template("mod_peerassessment/userratings", $tdata);
echo $OUTPUT->footer();
