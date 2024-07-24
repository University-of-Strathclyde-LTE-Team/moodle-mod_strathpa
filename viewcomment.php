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
use mod_peerassessment\peerassessment;
use mod_peerassessment\rating\ratingelement;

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
$myratings = $painstance->get_myratings($user->id);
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



// Prepare rating scales for rating UI as it saves multiple loops later!
$scaleid = (int)$pa->ratingscale;    // NOTE Scales are negative, points are +
if ($scaleid < 0) {
    peerassessment_trace("Rating is via Scale {$scaleid}");
    if ($scale = $DB->get_record('scale', ['id' => (-$scaleid)])) {
        $scaleitems = peerassessment::make_ratings_for_template_from_list($scale->scale);
        $scalename = $scale->name;
        $tdata['scaleitems'] = array_values($scaleitems);
        $tdata['scalecount'] = count($scaleitems);
        $tdata['scalename'] = $scalename;
    }
} else {
    // we have a points system.
    peerassessment_trace("Rating is via Points");
    $scalename = "Points";

    $scaleitems = [];
    for ($i = 1; $i <= $scaleid; $i++) {
        $r = new ratingelement();
        $r->rating = $i;
        $r->name = ' ' . $i . '/' . $scaleid . ' ';
        $scaleitems[] = $r;
    }
    $tdata['scaleitems'] = $scaleitems;
}
$tdata['isscale'] = ($scaleid < 0);
$tdata['scalecount'] = count($scaleitems);
$tdata['scalename'] = $scalename;

foreach ($painstance->get_members() as $mid => $member) {
    $r = [
            'userid' => $member->id,
            'lastname' => $member->lastname,
            'firstname' => $member->firstname,
            'userpicture' => $OUTPUT->user_picture($member),
            'rating' => isset($myratings[$member->id]) ? $myratings[$member->id]->rating : null,
    ];

    if ($scaleid < 0 && isset($r['rating'])) {
        peerassessment_trace("Displaying rating scale name");
        $scalekey = ($r['rating']->rating) - 1;
        $r['rating'] = get_string(
            'scaledisplayformat',
            'peerassessment',
            [
                        'text' => $scaleitems[$scalekey]->name,
                        'value' => $myratings[$member->id]->rating,
            ]
        );
    }
    $tdata['myratings'][] = $r;
}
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
