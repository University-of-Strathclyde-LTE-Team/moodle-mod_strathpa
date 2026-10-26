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
use mod_peerassessment\event\course_module_viewed;
use mod_peerassessment\event\report_viewed;
use mod_peerassessment\exception\invalid_rating_exception;
use mod_peerassessment\exception\peerassessment_exception;
use mod_peerassessment\exception\security_exception;
use mod_peerassessment\peerassessment;
use mod_peerassessment\rating\ratingelement;

require(__DIR__ . '/../../config.php');
// require_once("{$CFG->dirroot}/mod/peerassessment/locallib.php");
// set_debugging(DEBUG_NORMAL);
$id      = required_param('id', PARAM_INT);             // Course Module ID

$cm = get_coursemodule_from_id('peerassessment', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$pa = $DB->get_record('peerassessment', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);

const MOD_PEERASSESSMENT_MODE_VIEW = 0;
const MOD_PEERASSESSMENT_MODE_REPORT = 1;
const MOD_PEERASSESSMENT_MODE_VIEW_SINGLE = 2;
$mode = optional_param('mode', MOD_PEERASSESSMENT_MODE_VIEW, PARAM_INT);

/**
 * Any error messages to display
 * @var array $errors
 * @package mod_peerassessment
 */
$errors = [];
/**
 * Exceptions thrown that we've caught (ie we can handle)
 * @var array $exceptions
 */
$exceptions = [];
/**
 * Can the user modify their ratings or make them in the 1st place.
 * @var bool $force_readonly
 */
$forcereadonly = false;

/**
 * Template Data
 * @var array $tdata
 */
$tdata = [];

// Mark as viewed
$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$PAGE->set_title($pa->name);
$PAGE->set_heading($course->fullname);

$context = module::instance($cm->id);
$canmanage = has_capability('mod/peerassessment:viewreport', $context, $USER);
$isadmin = false; // in_array($USER->id, array_keys(get_admins()));

$isopen = $pa->timeavailable > 0 ? time() >= $pa->timeavailable : true;
$hasexpired = $pa->timedue ? time() >= $pa->timedue : false;

$canrate = has_capability('mod/peerassessment:recordrating', $context, $USER, false);

if (!$canmanage) {
    $mode = MOD_PEERASSESSMENT_MODE_VIEW;
}

// Handle data entry
$data = data_submitted();
if ($data) {
    require_sesskey();
    if ((!$canrate | $hasexpired) !== 0) {
        // user doesn't hold the capability to rate in this assignment
        throw new moodle_exception('cantrate', 'peerassessment');
    }

    // Validate this
    $groupid = required_param('groupid', PARAM_INT);

    // Check user is member of the group
    $group = groups_get_group($groupid);
    if (!$group) {
        // Fail as group trying to rate for doesn't exist
        throw new moodle_exception('groupdoesnotexist', 'peerassessment');
    }
    if (!groups_is_member($groupid, $USER->id)) {
        throw new moodle_exception('notamemberofgroupspecified', 'peerassessment');
    }

    // Construct a PA instance
    $painstance = new peerassessment($pa, $groupid);
    $allowratechange = !$hasexpired & $canrate & groups_is_member($group->id, $USER->id) & $pa->canedit;
    if (($painstance->has_rated($USER->id) & !$allowratechange) !== 0) {
        throw new moodle_exception('alreadyrated', 'peerassessment');
    }

    if ($data->rate) {
        $oktorate = false;
        // Now we're good to go!
        // extract rating_{rater|ratee} items
        $ratingstostore = [];
        $memberids = array_keys($painstance->get_members());
        foreach ($data as $key => $value) {
            if (!is_null($r = peerassessment::extract_rating_values($key))) {
                // it is a rating!
                $r->rating = $value;
                $ratingstostore[] = $r;
            }
        }

        try {
            foreach ($ratingstostore as $r2s) {
                $painstance->rate($r2s->ratee, $r2s->rating, $USER->id);
            }
            $painstance->comment($USER->id, $data->comment);
        } catch (security_exception $ex) {
            // This is a more serious attempt to bypass things
            throw $ex;
        } catch (invalid_rating_exception | peerassessment_exception $ex) {
            $exceptions[] = $ex;
        }
        if (empty($exceptions)) {
            $painstance->save_ratings();
            $completion = new completion_info($course);
            if ($completion->is_enabled($cm) && $pa->completionrating) {
                $completion->update_state($cm, COMPLETION_COMPLETE);
            }
            // peerassessment_update_grades($pa, $USER->id);   // This is redundant as its done in save_ratings();
            redirect(new moodle_url('/mod/peerassessment/view.php', ['id' => $id, 'groupid' => $groupid, 'mode' => $mode]));
            exit();
        } else {
            throw new coding_exception('Unable to save ratings', $exceptions);
            // var_dump($exceptions);
        }
        // We fall through to displaying the form again
    }
}

$delete = optional_param('delete', false, PARAM_TEXT);
if ($delete === 'delete') {
    require_sesskey();
    // Validate this
    $groupid = required_param('groupid', PARAM_INT);

    // Check user is member of the group
    $group = groups_get_group($groupid);
    if (!$group) {
        // Fail as group trying to rate for doesn't exist
        throw new moodle_exception('groupdoesnotexist', 'peerassessment');
    }

    if (!$canmanage) {
        throw new moodle_exception('onlystaffcandeletearating', 'peerassessment');
    }
    $ratedbyid = required_param('ratedby', PARAM_INT);
    $painstance = new peerassessment($pa, $groupid);
    $painstance->delete_ratings($ratedbyid);
    peerassessment_update_grades($pa);
    redirect(new moodle_url('/mod/peerassessment/view.php', ['id' => $id, 'groupid' => $groupid, 'mode' => $mode]));
}
// Deal with broken setups really early, not using templates
$problems = [];

if (groups_get_activity_groupmode($cm) == 0) {
    if (groups_get_course_groupmode($course) == 0) {
        $fixurl = new moodle_url('/course/edit.php', [ 'id' => $course->id]);
        $fixlink = $OUTPUT->action_link($fixurl, get_string('fixcourse', 'peerassessment'));
        if ($course->groupmodeforce == 1) {
            $problems[] = get_string('issue_coursegroupmodeforced', 'peerassessment', $fixlink);
        } else {
            $problems[] = get_string('issue_nogroupmode', 'peerassessment', $fixlink);
        }
    } else {
        // course is set to a group mode, but the local activity isn't
        $fixurl = new moodle_url('/course/modedit.php', ['update' => $cm->id]);
        $fixlink = $OUTPUT->action_link($fixurl, get_string('fixactivity', 'peerassessment'));
        $problems[] = get_string('issue_activitygroupmode', 'peerassessment', $fixlink);
    }
}
if ($pa->ratingscale == 0) {
    $problems[] = get_string('issue_noratingscale', 'peerassessment');
}
if ($problems !== []) {
    $PAGE->set_url('/mod/peerassessment/view.php', ['id' => $id]);
    $editlink = new moodle_url('/course/modedit.php', ['update' => $id, 'return' => 1]);
    $btn = $OUTPUT->single_button($editlink, get_string('editsettings'), 'post', ['type' => single_button::BUTTON_PRIMARY]);

    echo $OUTPUT->header();
    echo $OUTPUT->heading($pa->name);
    if ($canmanage) {
        $PAGE->set_button($btn);
        $attributes = [
            'role' => 'alert',
            'data-aria-autofocus' => 'true',
        ];
        echo $OUTPUT->box_start('generalbox alert alert-danger', null, $attributes);
        echo html_writer::tag('p', get_string('issues_staff', 'peerassessment'));
        echo html_writer::start_tag('ol');
        foreach ($problems as $p) {
            echo html_writer::tag('li', $p);
        }
        echo html_writer::end_tag('ol');
        echo $btn;
        echo $OUTPUT->box_end();
    } else {
        echo $OUTPUT->box(get_string('issues_student', 'peerassessment'), 'generalbox alert alert-warning');
    }
    echo $OUTPUT->footer();
    exit();
}

/**
 * Peer Assessment Instance
 * @var peerassessment $pa_instance
 */
$painstance = null;
$groups = groups_get_activity_allowed_groups($cm);
$groupid = optional_param('groupid', false, PARAM_INT);
if ($groupid == false && count($groups) > 0) {
    $groupid = groups_get_activity_group($cm);
    // Choose the "active" one
    $group = array_values($groups)[0];
    $groupid = $group->id;
}
$group = false;
if ($groupid) {
    $group = groups_get_group($groupid);
    if ((!$canmanage & !groups_is_member($group->id, $USER->id)) !== 0) {
        $PAGE->set_url(new moodle_url('/mod/peerassessment/view.php', ['id' => $id, 'groupid' => $groupid]));
        echo $OUTPUT->header();
        echo $OUTPUT->heading($pa->name);
        echo $OUTPUT->box_start();
        echo $OUTPUT->error_text(get_string("notamemberofgroup", "peerassessment"));
        echo $OUTPUT->box_end();
        // print_error
        echo $OUTPUT->footer();
        exit();
    } else {
    }
}

// Prepare shared Data
// Most of this is all about marshalling the data from the PeerAssessment object
// into a format that is easily used in the mustache templates.
$tdata['cmid'] = $id;    // Page data first
$tdata['backlink'] = $OUTPUT->render(
    new single_button(
        new moodle_url('/course/view.php', ['id' => $course->id]),
        get_string('backtocourse', 'peerassessment'),
        'get'
    )
);
$tdata['sesskey'] = sesskey();
$tdata['duedate'] = userdate($pa->timedue);
// Permission data
$tdata['canmanage'] = $canmanage;
$tdata['pagemode'] = $mode;
// Activity Data
$tdata['name'] = $pa->name;
$tdata['intro'] = format_module_intro('peerassessment', $pa, $cm->id);
foreach ($exceptions as $ex) {
    $errors[] = $ex->getMessage();
}
$tdata['errors'] = $errors;

/* Group Jump box */
$tdata['groupselect'] = '';

if ($group) {
    /* Initialise variables */
    $scaleitems = null;
    $scalename = null;

    $painstance = new peerassessment($pa, $group->id);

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
        $scalename = get_string('points', 'peerassessment');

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

    $hasrated = $painstance->has_rated($USER->id);
    $deleteratingurl = new moodle_url('/mod/peerassessment/view.php', [
        'id' => $id, 'groupid' => $groupid, 'delete' => 'delete', 'sesskey' => sesskey(), 'ratedby' => false, 'mode' => $mode]);
    $tdata['allowratechange'] = !$hasexpired & $canrate & groups_is_member($group->id, $USER->id) & $pa->canedit;
    $tdata['canrate'] = !$hasexpired & $canrate & groups_is_member($group->id, $USER->id) & ($pa->canedit || !$hasrated );
    $tdata['hasexpired'] = $hasexpired;
    $tdata['isopen'] = $isopen;
    $tdata['hasrated'] = $hasrated;
    $tdata['isadmin'] = $isadmin;
    $tdata['ratings'] = [];
    $tdata['members'] = [];// array_values($pa_instance->members);
    $tdata['ratings'] = $painstance->get_ratings();

    $tdata['group'] = $group;
    $tdata['groupid'] = $groupid;
    $tdata['groupname'] = $group->name;
    $tdata['membercount'] = count($painstance->get_members());
    $tdata['comment'] = $painstance->get_comment();
    if (count($groups) > 1) {
        $groupoptions = array_map(fn($o) => $o->name, $groups);
        $tdata['groupselect'] = $OUTPUT->single_select(
            new moodle_url('/mod/peerassessment/view.php', [
                        'id' => $id,
                        'mode' => $mode,
                ]),
            'groupid',
            $groupoptions,
            $groupid,
            $attributes = ['label' => get_string('switchgroups', 'peerassessment')]
        );
    }

    foreach ($painstance->get_members() as $mid => $member) {
        $mdata = [
            'userid' => $member->id,
            'lastname' => $member->lastname,
            'firstname' => $member->firstname,
            'userpicture' => $OUTPUT->user_picture($member),
            'ratings' => [],
            'scaleitems' => [],
            'comment' => $painstance->get_comment($member->id),
            'deletelink' => '',
            'self' => $member->id == $USER->id,
            'commentlink' => '',
        ];
        if ($painstance->has_rated($member->id)) {
            $mdata['deletelink'] = $OUTPUT->action_link(
                $deleteratingurl->out(false, ['ratedby' => $member->id]),
                $OUTPUT->pix_icon('t/delete', get_string('delete')),
                new confirm_action(get_string('confirmdelete', 'peerassessment'))
            );
            $commentlinkurl = new moodle_url('/mod/peerassessment/viewcomment.php', [
                    'id' => $id, 'groupid' => $groupid, 'userid' => $member->id, 'mode' => $mode,
            ]);
            if (!empty($mdata['comment'])) {
                $commenttext = $mdata['comment']->studentcomment;
                $islongcomment = strlen((string) $commenttext) > 500;
                $commenttext = $islongcomment ? substr((string) $commenttext, 0, 500) : $commenttext;
                if ($islongcomment) {
                    $mdata['commentlink'] = $OUTPUT->action_link(
                        $commentlinkurl->out(false, []),
                        get_string('viewcomment', 'peerassessment'),
                        null,
                        ['title' => $commenttext]
                    );
                } else {
                    $mdata['commentlink'] = $commenttext;
                }
            }
        }
        peerassessment_trace("Ratings awarded to {$member->id}", DEBUG_DEVELOPER);
        foreach ($painstance->get_members() as $mid2 => $member2) {
            $key = "{$mid}:{$mid2}";
            $rating = $painstance->get_ratings()[$key];
            if ($scaleid < 0 && isset($rating)) {
                $scalekey = ($rating->rating) - 1;
                peerassessment_trace("Rating:{$rating->rating}, Scalekey: $scalekey, Name:{$scaleitems[$scalekey]->name}");
                $mdata['ratings'][] = ['rating' => get_string(
                    'scaledisplayformat',
                    'peerassessment',
                    [
                        'text' => $scaleitems[$scalekey]->name,
                        'value' => $rating->rating,
                    ]
                ),
                ];
            } else {
                $mdata['ratings'][] = $painstance->get_ratings()[$key];
            }

            $mdata['averagerating_received'] = $painstance->get_student_average_rating_received($mid, true);
            $avgrec = $mdata['averagerating_received'];
            // debugging($avgrec .'>='. $pa->upperbound . '='. (int)($avgrec >= $pa->upperbound));
            if (!$tdata['isscale']) {
                if (empty($avgrec)) {
                    $mdata['averagerating_received_bound'] = '';
                } else if ($avgrec <= $pa->lowerbound) {
                    $mdata['averagerating_received_bound'] = 'exceedlowerbounds';
                } else if ($avgrec >= $pa->upperbound) {
                    $mdata['averagerating_received_bound'] = 'exceedupperbounds';
                }
            }
            if ($scaleid < 0) {
                $averagescalekey = abs($avgrec) - 1;
                if (abs($avgrec)) {
                    $mdata['averagerating_received'] = get_string(
                        'scaledisplayformat',
                        'peerassessment',
                        [
                            'text' => $scaleitems[$averagescalekey]->name,
                            'value' => $avgrec,
                        ]
                    );
                }
            }
            $ratingitems = [];
        }
        $mdata['averagerating_given'] = $painstance->get_student_average_rating_given($mid, true);
        $avggiven = $mdata['averagerating_given'];
        if (!$tdata['isscale']) {
            if (empty($avggiven)) {
                $mdata['averagerating_given_bound'] = '';
            } else if ($avggiven <= $pa->lowerbound) {
                $mdata['averagerating_given_bound'] = 'exceedlowerbounds';
            } else if ($avggiven >= $pa->upperbound) {
                $mdata['averagerating_given_bound'] = 'exceedupperbounds';
            }
        }
        if ($scaleid < 0) {
            $averagescalekey = abs(round($avggiven)) - 1;
            if (abs($avggiven)) {    // Only display if we've gotten to a sensible value.
                $mdata['averagerating_given'] = get_string(
                    'scaledisplayformat',
                    'peerassessment',
                    [
                        'text' => $scaleitems[$averagescalekey]->name,
                        'value' => $avggiven,
                    ]
                );
            }
        }
        foreach ($scaleitems as $sc) {
            $r = clone $sc;
            $r->rater = $USER->id;
            $r->ratee = $mid;
            $mdata['scaleitems'][] = $r;
        }

        $tdata['members'][] = $mdata;
    }

    $myratings = $painstance->get_myratings($USER->id);
    $tdata['averagerating_given'] = [];

    // Output data about the current user's ratings that they've made.
    $tdata['myratings'] = [];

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
            $scalekey = ($r['rating']) - 1;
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
    $tdata['averagerating_given'] = $painstance->get_student_average_rating_given($USER->id, true);
    if ($scaleid < 0) {
        $avgiven = $tdata['averagerating_given'];
        $averagescalekey = abs(round($avgiven)) - 1;
        if (abs($avgiven)) {
            $tdata['averagerating_given'] = get_string(
                'scaledisplayformat',
                'peerassessment',
                [
                    'text' => $scaleitems[$averagescalekey]->name,
                    'value' => $avgiven,
                ]
            );
        }
    }
}

if ($mode == MOD_PEERASSESSMENT_MODE_VIEW && !$canrate & $canmanage) {
    $mode = MOD_PEERASSESSMENT_MODE_REPORT;
}

$url = new moodle_url('/mod/peerassessment/view.php', [
    'id' => $id,
    'groupid' => $groupid,
    'mode' => $mode,
]);
$PAGE->set_url($url);

$showscalevalues = true;
if ($mode == MOD_PEERASSESSMENT_MODE_VIEW) {
    if ($canmanage) {
        $reporturl = new moodle_url($PAGE->url, ['mode' => MOD_PEERASSESSMENT_MODE_REPORT]);
        $viewreportbutton = $OUTPUT->action_link(
            $reporturl,
            get_string('viewreport', 'peerassessment'),
            null,
            ['class' => 'btn btn-primary']
        );
        $PAGE->set_button($viewreportbutton);
        $tdata['viewreportbutton'] = $viewreportbutton;
    } else {
        $PAGE->set_button($tdata['groupselect']);
    }
} else if ($mode == MOD_PEERASSESSMENT_MODE_REPORT) {
    $PAGE->set_button($tdata['groupselect']);
}
/* Render the actual page */
if (isset($tdata['group'])) {
    $PAGE->set_title($pa->name . ": " . $group->name);
}

echo $OUTPUT->header();
if (!$canmanage && !$isopen) {
    echo $OUTPUT->render_from_template("mod_peerassessment/notavailable", $tdata);
    echo $OUTPUT->footer();
    exit();
}
if ($mode == MOD_PEERASSESSMENT_MODE_REPORT) {
    report_viewed::create([
        'contextid' => $context->id,
        'objectid' => $pa->id,
        'other' => [
                'groupid' => $groupid,
        ],
    ])->trigger();
    $USER->ajax_updatable_user_prefs['mod_peerassessment/showtransposewarning'] = true;
    $tdata['showtransposewarning'] = get_user_preferences('mod_peerassessment/showtransposewarning', true) !== "false";
    echo $OUTPUT->render_from_template("mod_peerassessment/report", $tdata);
} else {
    course_module_viewed::create([
            'contextid' => $context->id,
            'objectid' => $pa->id,
            'other' => [
                    'groupid' => $groupid,
            ],
    ])->trigger();
    echo $OUTPUT->render_from_template("mod_peerassessment/view", $tdata);
}

echo $OUTPUT->footer();
