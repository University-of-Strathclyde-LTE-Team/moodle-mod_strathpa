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
    // Whether Self-ratings count changes every grade, so recalculate them.
    if (isset($data->selfratingcounts) && (int) $data->selfratingcounts !== (int) $before->selfratingcounts) {
        peerassessment_update_grades($DB->get_record('peerassessment', ['id' => $data->id], '*', MUST_EXIST));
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
 * Update activity grades
 * @category grade
 *
 * @param stdClass $peerassessment Null means all peerassessments (with extra cmidnumber property)
 * @param number $userid specific user only, 0 means all
 * @param boolean $nullifnone If true and the user has no grade then a grade item with rawgrade == null will be inserted
 * @package mod_peerassessment
 */
function peerassessment_update_grades($peerassessment = null, $userid = 0, $nullifnone = true) {
    global $CFG, $DB;
    require_once($CFG->libdir . '/gradelib.php');
    if (!isset($peerassessment->cmidnumber)) {
        $cm = get_coursemodule_from_instance("peerassessment", $peerassessment->id);
        $peerassessment->cmidnumber = $cm->id;
    }
    if ($peerassessment->ratingscale == 0) {
        peerassessment_grade_item_update($peerassessment);
    } else if ($grades = peerassessment_get_user_grades($peerassessment, $userid)) {
        peerassessment_grade_item_update($peerassessment, $grades);
    } else if ($userid && $nullifnone) {
        $grade = new stdClass();
        $grade->userid = $userid;
        $grade->rawgrade = null;
        peerassessment_grade_item_update($peerassessment, $grade);
    } else {
        peerassessment_grade_item_update($peerassessment);
    }
    return true;
}

/**
 * Generate a "grade" for student.
 * @param unknown $peerassessment
 * @param unknown $userid
 * @package mod_peerassessment
 */
function peerassessment_get_user_grades($peerassessment, $userid) {
    if (is_null($peerassessment)) {
        return false;
    }
    $cm = get_coursemodule_from_instance("peerassessment", $peerassessment->id);
    $context = module::instance($cm->id);
    if ($userid == 0) {
        $users = get_enrolled_users($context);
        $grades = [];
        foreach (array_keys($users) as $uid) {
            $total = 0;
            $numgroups = 0;
            $groups = groups_get_activity_allowed_groups($cm, $uid);
            foreach (array_keys($groups) as $groupid) {
                $painstance = new peerassessment($peerassessment, $groupid);
                $rating = $painstance->get_student_average_rating_received($uid, (bool) ($peerassessment->selfratingcounts ?? 1));

                if (!is_null($rating)) {
                    $total += $rating;
                    $numgroups++;
                }

                if ($numgroups > 0) {
                    $avg = $total / $numgroups;
                    $grade = new stdClass();
                    $grade->userid = $uid;
                    $grade->timecreated = time();
                    if ($total > 0) {
                        $grade->feedback = "Average rating received {$avg} over {$numgroups} group ({$total}/{$numgroups})";
                    } else {
                        $grade->feedback = '';
                    }
                    $grade->feedbackformat = "";
                    $grade->rawgrade = $avg;
                    $grades[$uid] = $grade;
                }
            }
        }

        return $grades;
    } else {
        $total = 0;
        $numgroups = 0;
        $groups = groups_get_activity_allowed_groups($cm);
        foreach (array_keys($groups) as $groupid) {
            $painstance = new peerassessment($peerassessment, $groupid);
            $rating = $painstance->get_student_average_rating_received($userid, (bool) ($peerassessment->selfratingcounts ?? 1));
            if (!is_null($rating)) {
                $total += $rating;
                $numgroups++;
            }
        }
        if ($numgroups > 0) {
            $avg = $total / $numgroups;
            $grade = new stdClass();
            $grade->userid = $userid;
            $grade->timecreated = time();
            if ($total > 0) {
                $grade->feedback = "Average rating received {$avg} over {$numgroups} group ({$total}/{$numgroups})";
            } else {
                $grade->feedback = '';
            }
            $grade->feedbackformat = "";
            $grade->rawgrade = $avg;
            return [$userid => $grade];
        }
    }
}

/**
 * Create grade item for given peer assessment
 * @param unknown $data
 * @param unknown $grades
 * @return int 0 if ok, error code otherwise.
 * @package mod_peerassessment
 */
function peerassessment_grade_item_update($data, $grades = null) {
    global $CFG;
    if (!function_exists('grade_update')) {
        require_once("{$CFG->libdir}/gradelib.php");
    }
    // Based on the data module implementation..
    $params = ['itemname' => $data->name, 'idnumber' => $data->cmidnumber];
    if ($data->ratingscale == 0) {
        // No grading. NB. This can *never* happen!
        $params['gradetype'] = GRADE_TYPE_NONE;
    } else if ($data->ratingscale > 0) {
        // Grade Type value.
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax']  = $data->ratingscale;
        $params['grademin']  = 0;
    } else if ($data->ratingscale < 0) {
        // Grade type scale.
        $params['gradetype'] = GRADE_TYPE_SCALE;
        $params['scaleid']   = -$data->ratingscale;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/peerassessment', $data->course, 'mod', 'peerassessment', $data->id, 0, $grades, $params);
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
