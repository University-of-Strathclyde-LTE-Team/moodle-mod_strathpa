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

use core\context;
use core\context\course;
use core\context\module;
use mod_peerassessment\criteria;
use mod_peerassessment\event\criteria_unlocked;
use mod_peerassessment\peerassessment;

defined('MOODLE_INTERNAL') || die();

/**
 *
 * @param unknown $feature
 * @return boolean|NULL
 * @package mod_peerassessment
 */
function peerassessment_supports($feature) {
    // Support the new Moodle 4 icons and make sure it still works on 3.11
    if (defined('FEATURE_MOD_PURPOSE') && $feature === FEATURE_MOD_PURPOSE) {
        return MOD_PURPOSE_ASSESSMENT;
    }

    switch ($feature) {
        case FEATURE_GROUPS:
            return true;
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return false;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_RATE:
            return false;
        case FEATURE_ADVANCED_GRADING:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ASSESSMENT;
        default:
            return null;
    }
}

/**
 * Adds a new Peer Assessment activity
 * @package mod_peerassessment
 */
function peerassessment_add_instance($data, $mform) {
    global $DB, $USER;
    if (!$returnid = $DB->insert_record('peerassessment', $data)) {
        return false;
    }
    $data->id = $returnid;
    $context = !empty($data->coursemodule) ? module::instance($data->coursemodule) : null;
    peerassessment_save_criteria($data, true, $context);
    peerassessment_grade_item_update($data);
    return $returnid;
}

/**
 * Update Peer Assessment Activity Instance
 * @package mod_peerassessment
 */
function peerassessment_update_instance($data, $mform) {
    global $DB;
    $data->id = $data->instance;
    $cmid = $data->coursemodule;
    unset($data->introformat);
    $before = $DB->get_record('peerassessment', ['id' => $data->id], 'id, ratingscale, selfratingcounts', MUST_EXIST);
    $context = module::instance($cmid);

    // Criteria lock (GitHub #8): once any Rating exists the Rating scale never changes, and Criteria
    // change only after a deliberate Unlock by someone allowed to. Checked here as well as in the form
    // because the hidden "unlocked" flag comes from the browser.
    $ratingcounts = criteria::count_ratings($data->id);
    $locked = !empty($ratingcounts);
    $unlocked = $locked && !empty($data->{criteria::FIELD_UNLOCKED})
        && has_capability(criteria::CAPABILITY_UNLOCK, $context);
    if ($locked) {
        $data->ratingscale = $before->ratingscale;
    }

    if (!$returnid = $DB->update_record('peerassessment', $data)) {
        return false;
    }

    $reason = trim((string) ($data->{criteria::FIELD_UNLOCK_REASON} ?? ''));
    if ($unlocked) {
        criteria_unlocked::create([
            'context' => $context,
            'objectid' => $data->id,
            'other' => ['reason' => $reason, 'ratings' => array_sum($ratingcounts)],
        ])->trigger();
    }
    if (!$locked || $unlocked) {
        peerassessment_save_criteria($data, false, $context, $unlocked ? $reason : '');
    }
    peerassessment_grade_item_update($data);
    // Recalculate grades when there are Ratings: Criteria may have been added or removed (so criterion
    // grade items appear or go), or whether Self-ratings count may have changed.
    if ($locked) {
        $record = $DB->get_record('peerassessment', ['id' => $data->id], '*', MUST_EXIST);
        $record->cmidnumber = $data->cmidnumber ?? null;
        peerassessment_update_grades($record);
    }
    return $returnid;
}

/**
 * Save an activity's Criteria from instance data.
 *
 * Criteria come from the settings form fields, or from a 'criteria' list of names (e.g. from the test
 * data generator). A new activity given no Criteria gets one named after the activity. Callers must
 * already have applied the Criteria lock.
 *
 * @param stdClass $data Instance data, with id and name.
 * @param bool $isnew Whether the activity has just been created.
 * @param module|null $context Activity context, to log the changes in.
 * @param string $reason Why the Criteria were unlocked, if they were.
 * @return void
 */
function peerassessment_save_criteria(stdClass $data, bool $isnew, ?module $context = null, string $reason = ''): void {
    if (isset($data->{criteria::FIELD_NAME})) {
        criteria::save($data->id, criteria::from_form_data($data), $context, $reason);
    } else if (!empty($data->criteria) && is_array($data->criteria)) {
        $list = [];
        foreach ($data->criteria as $criterion) {
            $criterion = is_object($criterion) ? $criterion : (object) (is_array($criterion) ? $criterion : ['name' => $criterion]);
            $criterion->id = $criterion->id ?? 0;
            $list[] = $criterion;
        }
        criteria::save($data->id, $list, $context, $reason);
    } else if ($isnew) {
        criteria::ensure_default($data);
    }
}

/**
 * Remove a Peer Assessment activity instance
 * @package mod_peerassessment
 */
function peerassessment_delete_instance($id) {
    global $DB;
    $cm = get_coursemodule_from_instance('peerassessment', $id);
    if (! $data = $DB->get_record('peerassessment', ['id' => $id])) {
        return false;
    }
    $result = true;
    if (! $DB->delete_records('peerassessment', ['id' => $data->id])) {
        $result = false;
    }
    if (! $DB->delete_records('peerassessment_ratings', ['peerassessment' => $data->id])) {
        $result = false;
    }
    criteria::delete_for_activity($data->id);

    if ($events = $DB->get_records_select('event', "modulename = 'peerassessment' and instance = '{$data->id}'")) {
        $coursecontext = course::instance($cm->course);
        foreach ($events as $event) {
            $event->context = $coursecontext;
            // $ca->delete();
            $ce = calendar_event::load($event);
            $ce->delete();
        }
    }

    // peerassessment_grade_item_delete($data);
    return $result;
}

/**
 * Update activity grades: the Overall result (item 0) and, with several Criteria, each Criterion result.
 *
 * @category grade
 * @param stdClass $peerassessment Activity record (cmidnumber is looked up if missing).
 * @param int $userid Specific user only, 0 means all.
 * @param bool $nullifnone If true and the user has no grade then a null grade is written.
 * @return bool
 * @package mod_peerassessment
 */
function peerassessment_update_grades($peerassessment = null, $userid = 0, $nullifnone = true) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    if (!isset($peerassessment->cmidnumber)) {
        $cm = get_coursemodule_from_instance("peerassessment", $peerassessment->id);
        $peerassessment->cmidnumber = $cm->idnumber;
    }
    if ($peerassessment->ratingscale == 0) {
        peerassessment_grade_item_update($peerassessment);
        return true;
    }

    $results = peerassessment_get_results($peerassessment, (int) $userid);
    $grades = peerassessment_grades_from_results($results);
    $criteriongrades = peerassessment_criterion_grades_from_results($peerassessment, $results);

    if ($userid && $nullifnone && !isset($results[$userid])) {
        $grades = (object) ['userid' => $userid, 'rawgrade' => null];
        foreach (criteria::get_for_activity($peerassessment->id) as $criterion) {
            $criteriongrades[$criterion->itemnumber] = (object) ['userid' => $userid, 'rawgrade' => null];
        }
    }
    peerassessment_grade_item_update($peerassessment, $grades ?: null, $criteriongrades);
    return true;
}

/**
 * Work out students' results: their Overall result and each Criterion result.
 *
 * A result is the mean Rating received from current members of the student's Group, with Self-ratings
 * counted unless the activity excludes them (see CONTEXT.md). A student in more than one Group gets
 * the mean of their per-Group results; GitHub #9 makes that a Setup issue.
 *
 * @param stdClass $peerassessment Activity record.
 * @param int $userid Specific user only, 0 means all enrolled users.
 * @return array [userid => (object) ['overall' => float, 'groups' => int, 'criteria' => [criterionid => float]]]
 *     Students with no Ratings are absent.
 */
function peerassessment_get_results(stdClass $peerassessment, int $userid = 0): array {
    $cm = get_coursemodule_from_instance('peerassessment', $peerassessment->id, 0, false, MUST_EXIST);
    $context = module::instance($cm->id);
    $includeself = (bool) ($peerassessment->selfratingcounts ?? 1);
    $criterionids = array_keys(criteria::get_for_activity($peerassessment->id));
    $userids = $userid ? [$userid] : array_keys(get_enrolled_users($context, '', 0, 'u.id'));

    $instances = [];
    $results = [];
    foreach ($userids as $uid) {
        $overall = [];
        $bycriterion = [];
        foreach (array_keys(groups_get_activity_allowed_groups($cm, $uid)) as $groupid) {
            $instances[$groupid] = $instances[$groupid] ?? new peerassessment($peerassessment, $groupid);
            $painstance = $instances[$groupid];
            $average = $painstance->get_student_average_rating_received($uid, $includeself);
            if ($average === null) {
                continue;
            }
            $overall[] = (float) $average;
            foreach ($criterionids as $criterionid) {
                $criterionaverage = $painstance->get_student_average_rating_received($uid, $includeself, $criterionid);
                if ($criterionaverage !== null) {
                    $bycriterion[$criterionid][] = (float) $criterionaverage;
                }
            }
        }
        if (empty($overall)) {
            continue;
        }
        $results[$uid] = (object) [
            'overall' => array_sum($overall) / count($overall),
            'groups' => count($overall),
            'criteria' => array_map(fn($values) => array_sum($values) / count($values), $bycriterion),
        ];
    }
    return $results;
}

/**
 * Overall result grades (item 0) from results.
 *
 * @param array $results As returned by {@see peerassessment_get_results()}.
 * @return array [userid => grade object]
 */
function peerassessment_grades_from_results(array $results): array {
    $grades = [];
    foreach ($results as $uid => $result) {
        $grades[$uid] = (object) [
            'userid' => $uid,
            'rawgrade' => $result->overall,
            'feedback' => "Average rating received {$result->overall} over {$result->groups} group",
            'feedbackformat' => FORMAT_PLAIN,
            'timecreated' => time(),
        ];
    }
    return $grades;
}

/**
 * Criterion result grades from results, keyed by each Criterion's grade itemnumber.
 *
 * @param stdClass $peerassessment
 * @param array $results As returned by {@see peerassessment_get_results()}.
 * @return array [itemnumber => [userid => grade object]]
 */
function peerassessment_criterion_grades_from_results(stdClass $peerassessment, array $results): array {
    $grades = [];
    foreach (criteria::get_for_activity($peerassessment->id) as $criterionid => $criterion) {
        foreach ($results as $uid => $result) {
            if (isset($result->criteria[$criterionid])) {
                $grades[$criterion->itemnumber][$uid] = (object) [
                    'userid' => $uid,
                    'rawgrade' => $result->criteria[$criterionid],
                ];
            }
        }
    }
    return $grades;
}

/**
 * Generate the Overall result grades for students.
 *
 * @param stdClass $peerassessment
 * @param int $userid Specific user only, 0 means all.
 * @return array|false [userid => grade object], or false with no activity.
 * @package mod_peerassessment
 */
function peerassessment_get_user_grades($peerassessment, $userid) {
    if (is_null($peerassessment)) {
        return false;
    }
    return peerassessment_grades_from_results(peerassessment_get_results($peerassessment, (int) $userid));
}

/**
 * Create, update or reset the activity's grade items (GitHub #7, docs/adr/0001).
 *
 * Item 0 holds the Overall result and is named after the activity. With several Criteria, each
 * Criterion also has an item, numbered by the Criterion's itemnumber and named "Activity: Criterion".
 * All items use the activity's Rating scale. Criterion items no longer needed (a Criterion was
 * removed, or only one is left) are deleted. A new criterion item starts in item 0's grade category;
 * after that, teachers can move it wherever they like.
 *
 * @param stdClass $data Activity record (with cmidnumber when available).
 * @param array|stdClass|string|null $grades Overall result grades, or 'reset' to reset every item.
 * @param array $criteriongrades Criterion grades as [itemnumber => grades].
 * @return int 0 if ok, error code otherwise (for item 0).
 * @package mod_peerassessment
 */
function peerassessment_grade_item_update($data, $grades = null, array $criteriongrades = []) {
    global $CFG;
    if (!function_exists('grade_update')) {
        require_once("{$CFG->libdir}/gradelib.php");
    }
    $reset = ($grades === 'reset');
    if ($reset) {
        $grades = null;
    }

    // Settings shared by every item: they all use the activity's Rating scale.
    $common = [];
    if ($data->ratingscale == 0) {
        // No grading. NB. This can *never* happen!
        $common['gradetype'] = GRADE_TYPE_NONE;
    } else if ($data->ratingscale > 0) {
        $common['gradetype'] = GRADE_TYPE_VALUE;
        $common['grademax'] = $data->ratingscale;
        $common['grademin'] = 0;
    } else {
        $common['gradetype'] = GRADE_TYPE_SCALE;
        $common['scaleid'] = -$data->ratingscale;
    }
    if ($reset) {
        $common['reset'] = true;
    }

    $params = $common + ['itemname' => $data->name];
    if (isset($data->cmidnumber)) {
        $params['idnumber'] = $data->cmidnumber;
    }
    $result = grade_update('mod/peerassessment', $data->course, 'mod', 'peerassessment', $data->id, 0, $grades, $params);

    if (empty($data->id)) {
        return $result;
    }

    // Criterion items, only when there is more than one Criterion.
    $criteria = criteria::get_for_activity($data->id);
    $wanted = [];
    if (count($criteria) > 1) {
        foreach ($criteria as $criterion) {
            $wanted[(int) $criterion->itemnumber] = $criterion;
        }
    }

    $existing = [];
    $items = grade_item::fetch_all([
        'itemtype' => 'mod',
        'itemmodule' => 'peerassessment',
        'iteminstance' => $data->id,
        'courseid' => $data->course,
    ]) ?: [];
    $overallitem = null;
    foreach ($items as $item) {
        $itemnumber = (int) $item->itemnumber;
        if ($itemnumber === 0) {
            $overallitem = $item;
        } else if ($itemnumber < criteria::MAX_ITEMNUMBER + 1) {
            $existing[$itemnumber] = $item;
        }
    }

    $source = 'mod/peerassessment';
    foreach (array_keys(array_diff_key($existing, $wanted)) as $itemnumber) {
        grade_update($source, $data->course, 'mod', 'peerassessment', $data->id, $itemnumber, null, ['deleted' => true]);
    }

    foreach ($wanted as $itemnumber => $criterion) {
        $names = ['activity' => $data->name, 'criterion' => $criterion->name];
        $itemparams = $common + ['itemname' => get_string('criteriongradeitemname', 'peerassessment', $names)];
        $itemgrades = $criteriongrades[$itemnumber] ?? null;
        grade_update($source, $data->course, 'mod', 'peerassessment', $data->id, $itemnumber, $itemgrades, $itemparams);

        if (!isset($existing[$itemnumber]) && $overallitem) {
            $newitem = grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'peerassessment',
                'iteminstance' => $data->id, 'itemnumber' => $itemnumber, 'courseid' => $data->course]);
            if ($newitem && $newitem->categoryid != $overallitem->categoryid) {
                $newitem->set_parent($overallitem->categoryid);
            }
        }
    }
    return $result;
}

/**
 * Handle course reset data.
 * @param $data
 * @return array
 * @throws coding_exception
 * @throws dml_exception
 */
function peerassessment_reset_userdata($data) {
    global $DB;
    $comstr = get_string('modulename', 'peerassessment');
    $resultratings = false;
    $resultcomments = false;
    $resultgradebook = false;
    $overall = true;
    $errorstr  = '';
    $status = [];

    if (!empty($data->reset_peerassessment_all)) {
        $pasql = "SELECT pa.id
                       FROM {peerassessment} pa
                      WHERE pa.course = ?";

        $params = [$data->courseid];
        // Delete the ratings.
        $resultratings = $DB->delete_records_select(
            'peerassessment_ratings',
            "peerassessment IN ($pasql)",
            $params
        );
        if (!$resultratings) {
            $status[] = ['component' => $comstr, 'item' => 'Remove ratings', 'error' => 'Unable to delete ratings'];
            $overall &= false;
        } else {
            $status[] = ['component' => $comstr, 'item' => 'Remove ratings', 'error' => false];
            $overall &= true;
        }

        // Delete the comments.
        $resultcomments = $DB->delete_records_select(
            'peerassessment_comments',
            "peerassessment IN ($pasql)",
            $params
        );
        if (!$resultcomments) {
            $status[] = ['component' => $comstr, 'item' => 'Remove comments', 'error' => 'Unable to delete comments'];
            $overall &= false;
        } else {
            $status[] = ['component' => $comstr, 'item' => 'Remove comments', 'error' => false];
            $overall &= true;
        }

        // Reset grades.
        peerassessment_reset_gradebook($data->courseid);
        if ($overall !== 0) {
            $status[]  = ['component' => $comstr, 'item' => 'Reset Peer Assessments', 'error' => false];
        } else {
            // $status[]  =  array('component' => $comstr, 'item' => 'Reset Peer Assessments', 'error' => $error_str);
        }
    }
    return $status;
}

/**
 * We only allow a full reset of everything!
 * @param unknown $mform
 * @package mod_peerassessment
 */
function peerassessment_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'peerassessmentheader', get_string('modulenameplural', 'peerassessment'));

    $mform->addElement('checkbox', 'reset_peerassessment_all', get_string('resetpeerassessmentall', 'peerassessment'));
}

/**
 * Course reset form defaults.
 * @return array
 * @package mod_peerassessment
 */
function peerassessment_reset_course_form_defaults($course): array {
    return ['reset_peerassessment_all' => 1];
}

/**
 * Resets the grade boook data.
 * @param unknown $courseid
 * @param string $type
 * @package mod_peerassessment
 */
function peerassessment_reset_gradebook($courseid) {
    global $CFG, $DB;

    $wheresql = '';
    $params = [$courseid];

    $sql = "SELECT pa.*, cm.idnumber as cmidnumber, pa.course as courseid
    FROM {peerassessment} pa, {course_modules} cm, {modules} m
    WHERE m.name='peerassessment' AND m.id=cm.module AND cm.instance=pa.id AND pa.course=? $wheresql";

    if ($pas = $DB->get_records_sql($sql, $params)) {
        foreach ($pas as $pa) {
            peerassessment_grade_item_update($pa, 'reset');
        }
    }
}

/**
 * Trace function
 * @param string $message Message to output
 * @param int $level Unused at the moment
 * @package mod_peerassessment
 */
function peerassessment_trace($message, $level = DEBUG_DEVELOPER): void {
    global $CFG, $USER;
    return;
    /*
    if (debugging('', DEBUG_DEVELOPER) && !empty($message)) {
        $forcedebug = false;
        if (!empty($CFG->debugusers) && $USER) {
            $debugusers = explode(',', (string) $CFG->debugusers);
            $forcedebug = in_array($USER->id, $debugusers);
        }

        if (!$forcedebug && (empty($CFG->debug) || ($CFG->debug != -1 && $CFG->debug < $level))) {
            return false;
        }

        if (!isset($CFG->debugdisplay)) {
            $CFG->debugdisplay = ini_get_bool('display_errors');
        }
        $backtrace = debug_backtrace();
        $from = format_backtrace($backtrace, CLI_SCRIPT || NO_DEBUG_DISPLAY);
        if (PHPUNIT_TEST) {
            // NOP do nothing with this.
        } else if (NO_DEBUG_DISPLAY) {
            // Script does not want any errors or debugging in output,
            // we send the info to error log instead.
            error_log('Debugging: ' . $message . ' in ' . PHP_EOL . $from);
        } else if ($forcedebug || $CFG->debugdisplay) {
            if (!defined('DEBUGGING_PRINTED')) {
                define('DEBUGGING_PRINTED', 1); // Indicates we have printed something.
            }
            if (CLI_SCRIPT !== 0) {
                echo "++ $message ++\n$from";
            } else {
                echo '<div class="notifytiny debuggingmessage" data-rel="debugging">', $message, $from, '</div>';
            }
        } else {
            trigger_error($message . $from, E_USER_NOTICE);
        }
    }
    */
}

/**
 * @param navigation_node $settings
 * @param context $context
 * @return void
 * @package mod_peerassessment
 */
function peerassessment_extend_settings_navigation(settings_navigation $settings, navigation_node $navref): void {
    global $PAGE, $USER;
    if (has_capability('mod/peerassessment:viewreport', $PAGE->context, $USER)) {
        $strexport = get_string('export', 'mod_peerassessment');
        $exportaction = new moodle_url(
            '/mod/peerassessment/export.php',
            [
                'id' => $PAGE->cm->id,
            ]
        );
        $node = navigation_node::create(
            $strexport,
            $exportaction,
            navigation_node::NODETYPE_LEAF,
            null,
            'mod_peerassessment_export',
            new pix_icon('i/report', $strexport)
        );
        $navref->add_node($node);
    }
}

/**
 * @param $course
 * @param $cm
 * @param $userid
 * @param $type
 * @return bool|mixed
 * @throws coding_exception
 * @throws dml_exception
 * @throws moodle_exception
 */
function peerassessment_get_completion_state($course, $cm, $userid, $type) {
    global $DB, $CFG;
    if (!($pa = $DB->get_record('peerassessment', ['id' => $cm->instance]))) {
        throw new moodle_exception("Can't find peer assessment {$cm->instance}");
    }

    if ($pa->completionrating) {
        $usergroups = groups_get_activity_allowed_groups($cm, $userid);

        if (empty($usergroups)) {
            return false;
        }

        $usergroupids = array_keys($usergroups);
        [$ugsql, $params] = $DB->get_in_or_equal($usergroupids);
        $completionssql = "SELECT count(distinct groupid) 
                FROM {peerassessment_ratings} 
                WHERE groupid $ugsql
                AND ratedby = ?
                AND peerassessment = ?";
        $params[] = $userid;
        $params[] = $cm->instance;
        $completions = $DB->count_records_sql($completionssql, $params);

        if ($pa->completionrating == peerassessment::RATE_ALL_GROUPS) {
            $expected = count($usergroupids);
            if ($completions == $expected) {
                return true;
            } else {
                return false;
            }
        } else if ($pa->completionrating == peerassessment::RATE_ANY_GROUP) {
            if ($completions > 0) {
                return true;
            } else {
                return false;
            }
        }
    }

    return $type;
}
