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

namespace mod_peerassessment;
use core\context\module;
use dml_exception;
use mod_peerassessment\event\rating_created;
use mod_peerassessment\event\rating_deleted;
use mod_peerassessment\event\rating_updated;
use mod_peerassessment\exception\invalid_rating_exception;
use mod_peerassessment\exception\multiplecomments_exception;
use mod_peerassessment\rating\ratingelement;
use moodle_exception;
use stdClass;

/**
 * Manages all of the responses and calculation of peer assessment ratings
 * for a particular group.
 * @author Michael Hughes
 *
 * @package mod_peerassessment
 */
class peerassessment {
    public const RATE_ALL_GROUPS = 1;
    public const RATE_ANY_GROUP = 2;
    /**
     * ID of the group that the Peer assessment is recorded for.
     */
    private $group;

    /**
     * Array of group members indexed by user id.
     * @var array[int]
     */
    private $members;
    /**
     * The Ratings recieved by each user (userid) by their peers (ratedby).
     * This is index by the recieving user.
     */
    private $ratings;
    /**
     * Instantiate a Peer Assessment.
     * @param stdClass $instance A PeerAssessment DB Activity instance.
     */
    public function __construct(/**
                                 * Peer Assessment Instance that this Peer Assessment is associated with.
                                 */
    private $instance, $groupid) {
        global $DB;
        if (is_numeric($this->instance)) {
            // Accept an activity id as well as an activity record.
            $this->instance = $DB->get_record('peerassessment', ['id' => $this->instance], '*', MUST_EXIST);
        }
        if (!$group = groups_get_group($groupid)) {
            throw new moodle_exception('unabletoloadgroups', 'peerassessment');
        }
        $this->group = $group;
    }

    /*
    public function __get($name) {
        if (!isset($this->$name)) {
            peerassessment_trace("Loading $name for the first time", DEBUG_DEVELOPER);
            $loadfunc = "get_{$name}";
            $this->$name = $this->$loadfunc();
        }
        return $this->$name;
    }*/

    /** @var stdClass[]|null The activity's Criteria, keyed by id, in order. */
    private $criteria;

    /**
     * The activity's Criteria, in order.
     *
     * @return stdClass[] Criterion records keyed by id.
     */
    public function get_criteria(): array {
        if ($this->criteria === null) {
            $this->criteria = criteria::get_for_activity($this->instance->id);
        }
        return $this->criteria;
    }

    /**
     * The id of the activity's first Criterion.
     *
     * Used where code still deals with a single Criterion (e.g. the report until GitHub #10).
     *
     * @return int
     */
    public function get_first_criterion_id(): int {
        $criteria = $this->get_criteria();
        if (empty($criteria)) {
            throw new moodle_exception('criteria_error_none', 'peerassessment');
        }
        return (int) array_key_first($criteria);
    }

    /**
     * Fetch the ratings for one Criterion in this group (from the DB if necessary).
     *
     * Array is indexed by "ratee:rater", i.e. the *target* of the rating first.
     *
     * @param int|null $criterionid Criterion to fetch; defaults to the first Criterion.
     * @return array
     */
    public function get_ratings(?int $criterionid = null) {
        global $DB;
        $criterionid = $criterionid ?? $this->get_first_criterion_id();
        if (isset($this->ratings[$criterionid])) {
            return $this->ratings[$criterionid];
        }
        peerassessment_trace("Loading Ratings for PA: {$this->instance->id}, group {$this->group->id}", DEBUG_DEVELOPER);
        $memberids = array_keys($this->get_members());

        if (empty($memberids)) {
            peerassessment_trace("No members found for group {$this->group->id}", DEBUG_DEVELOPER);
            $this->ratings[$criterionid] = [];
            return $this->ratings[$criterionid];
        }
        peerassessment_trace("Member ids: " . implode(',', $memberids), DEBUG_DEVELOPER);
        [$uselect, $uparams] = $DB->get_in_or_equal($memberids);
        $select = "userid {$uselect} AND groupid = ? AND peerassessment = ? AND criterion = ?";
        $params = array_merge($uparams, [$this->group->id, $this->instance->id, $criterionid]);

        $dbratings = $DB->get_records_select('peerassessment_ratings', $select, $params);

        $tmpratings = [];
        foreach ($dbratings as $r) {
            $key = "{$r->userid}:{$r->ratedby}";
            if (!isset($tmpratings[$key])) {
                $tmpratings[$key] = $r;
            }
        }
        // Check that every member has a rating record or null.
        foreach ($memberids as $mid) {
            foreach ($memberids as $mid2) {
                $key = "{$mid}:{$mid2}";
                if (!isset($tmpratings[$key])) {
                    $tmpratings[$key] = null;
                }
            }
        }
        $this->ratings[$criterionid] = $tmpratings;
        return $this->ratings[$criterionid];
    }
    /**
     * Return the underlying DB record.
     * @return stdClass a Peer Assessment database record that was used to instantiate this object.
     */
    public function get_instance() {
        return $this->instance;
    }
    /**
     * Returns the ratings awarded by $userid, indexed by ratee userid and then criterion id.
     *
     * @param int $userid
     * @return array[] [rateeid => [criterionid => rating record]]
     */
    public function get_myratings($userid) {
        global $DB;
        $myratings = $DB->get_records('peerassessment_ratings', [
            'peerassessment' => $this->instance->id,
            'ratedby' => $userid,
            'groupid' => $this->group->id,
        ]);

        $o = [];
        foreach ($myratings as $r) {
            $o[$r->userid][$r->criterion] = $r;
        }
        return $o;
    }
    /**
     * Fetch the members in the Peer Assessment Rating
     */
    public function get_members() {
        if ($this->members === null) {
            peerassessment_trace("Loading members", DEBUG_DEVELOPER);
            $this->members = groups_get_members($this->group->id);
            peerassessment_trace(count($this->members) . ' members loaded');
        }
        return $this->members;
    }

    /**
     * Used to hold ratings prior to insertion to DB.
     * This is indexed by rater|ratee so that it should never hold more than 1 rating
     */
    private $dbratings;

    /**
     *
     * @throws dml_exception
     */
    public function save_ratings() {
        global $DB;
        $ratingtransaction = $DB->start_delegated_transaction();
        $isupdate = false;
        $dbratingrecords = [];
        if (!empty($this->dbratings)) {
            foreach ($this->dbratings as $r) {
                $this->validate_rating($r);
                if (empty($r->id)) {
                    peerassessment_trace('Inserting new rating', DEBUG_DEVELOPER);
                    $r->id = $DB->insert_record('peerassessment_ratings', $r);
                    $isupdate &= false;
                } else {
                    peerassessment_trace('Updating existing rating', DEBUG_DEVELOPER);
                    $isupdate &= true;
                    $DB->update_record('peerassessment_ratings', $r);
                }
            }
            $this->ratings = null;
        }
        if ($this->dbcomment !== null) {
            /*             if (debugging("Student comment is set",  DEBUG_DEVELOPER)) {
                var_dump($this->dbcomment);
                //die();
            }
            */
            if (empty($this->dbcomment->id)) {
                $this->dbcomment->id = $DB->insert_record('peerassessment_comments', $this->dbcomment);
                $isupdate &= false;
            } else {
                $DB->update_record('peerassessment_comments', $this->dbcomment);
                $isupdate &= true;
            }
        }
        $ratingtransaction->allow_commit();
        $cm = get_coursemodule_from_instance('peerassessment', $this->instance->id);
        $context = module::instance($cm->id);
        // Record that ratings were made!
        $eventdata = [
                'objectid' => $this->instance->id,
                'context' => $context,
                'courseid' => $this->instance->course,
        ];

        if ($isupdate) {
            $event = rating_updated::create($eventdata);
        } else {
            $event = rating_created::create($eventdata);
        }
        if (!empty($this->dbratings)) {
            foreach ($this->dbratings as $dbrating) {
                $event->add_record_snapshot('peerassessment_ratings', $dbrating);
            }
        }
        if ($this->dbcomment !== null) {
            $event->add_record_snapshot('peerassessment_comments', $this->dbcomment);
        }
        $event->trigger();
        $this->clear_rating_queue();
        // TODO STRATHPA-100 Update the average rating each student has received.

        peerassessment_update_grades($this->instance);
    }
    public function clear_rating_queue() {
        $this->dbratings = []; // reset the items waiting for update / insert.
        $this->dbcomment = null;
    }
    /**
     * Record a peer assessment for a user (in a current group).
     *
     * This can be called as many timesas you like, the data is only persisted to the DB
     * when save_ratings() is called.
     * @param int $userid The Ratee.
     * @param int $value
     * @param int|false $ratedbyuserid The Rater; defaults to the current user.
     * @param int|null $criterionid The Criterion; defaults to the first Criterion.
     * @throws invalid_rating_exception Thrown if the rating isn't valid (e.g. users aren't in the group);
     */
    public function rate($userid, $value, $ratedbyuserid = false, ?int $criterionid = null) {
        global $USER, $DB;
        if ($ratedbyuserid === false) {
            $ratedbyuserid = $USER->id;
        };
        $criterionid = $criterionid ?? $this->get_first_criterion_id();
        $ratings = $this->get_ratings($criterionid);

        $key = "{$userid}:{$ratedbyuserid}";
        peerassessment_trace("Attempting to rate {$key} : {$value}", DEBUG_DEVELOPER);
        if (isset($ratings[$key])) {
            peerassessment_trace("Rating found for {$key}", DEBUG_DEVELOPER);
            $r = clone $ratings[$key];
        } else {
            peerassessment_trace("Rating not found for {$key}", DEBUG_DEVELOPER);
            $r = new stdClass();
            $r->peerassessment = $this->instance->id;
            $r->userid = $userid;
            $r->ratedby = $ratedbyuserid;
            $r->groupid = $this->group->id;
            $r->criterion = $criterionid;
        }
        $r->rating = $value;
        $r->timemodified = time();
        $key = "{$ratedbyuserid}|{$userid}|{$criterionid}";
        $this->validate_rating($r);
        $this->dbratings[$key] = $r;
    }

    /**
     * Deletes ratings by specified userid.
     * @param int $byuserid ID of user whose ratings to remove.
     */
    public function delete_ratings($byuserid) {
        global $DB, $USER;
        $ratings = $DB->get_records('peerassessment_ratings', [
                'peerassessment' => $this->instance->id,
                'ratedby' => $byuserid,
                'groupid' => $this->group->id,
        ]);
        $DB->delete_records('peerassessment_ratings', [
            'peerassessment' => $this->instance->id,
            'ratedby' => $byuserid,
            'groupid' => $this->group->id,
        ]);
        $this->ratings = null;
        // We should remove the comment too!

        // Log this occurence.
        $cm = get_coursemodule_from_instance('peerassessment', $this->instance->id);
        $context = module::instance($cm->id);
        $eventdata = [
                'contextid' => $context->id,
                'userid' => $USER->id,
                'relateduserid' => $byuserid,
                'other' => [
                        'groupid' => $this->group->id,
                ],
        ];
        $event = rating_deleted::create($eventdata);
        foreach ($ratings as $deleted) {
            $event->add_record_snapshot('peerassessment_ratings', $deleted);
        }
        $event->trigger();
    }

    /**
     * Validates a rating record against the DB.
     * @param unknown $rating
     */
    public function validate_rating($rating) {
        // Check that the person doing the rating is a member of the group.
        if (!in_array($rating->ratedby, array_keys($this->get_members()))) {
            throw new invalid_rating_exception(
                'notamemberofgroup_warning',
                'peerassessment',
                '',
                (object)[
                        'affecteduserid' => $rating->ratedby,
                        'memberids' => array_keys($this->get_members()),
                        'groupid' => $this->group->id,
                ]
            );
        }

        // Check that the person being rated is a member of the group.
        if (!in_array($rating->userid, array_keys($this->get_members()))) {
            throw new invalid_rating_exception(
                'notamemberofgroup_warning',
                'peerassessment',
                '',
                (object)[
                        'affecteduserid' => $rating->userid,
                        'memberids' => array_keys($this->get_members()),
                        'groupid' => $this->group->id,
                ]
            );
        }

        // Check the Criterion belongs to this activity.
        if (!isset($this->get_criteria()[$rating->criterion ?? 0])) {
            throw new invalid_rating_exception('invalidcriterion', 'peerassessment');
        }

        // Check the value is on the activity's Rating scale.
        $value = $rating->rating;
        if (!is_numeric($value) || (int) $value != $value || $value < 1 || $value > $this->get_max_rating()) {
            throw new invalid_rating_exception('invalidratingvalue', 'peerassessment');
        }
    }

    /**
     * The highest value a Rating can take on the activity's Rating scale.
     *
     * Points ratings run 1..points; scale ratings run 1..number of scale items.
     *
     * @return int
     */
    public function get_max_rating(): int {
        global $DB;
        $ratingscale = (int) $this->instance->ratingscale;
        if ($ratingscale >= 0) {
            return $ratingscale;
        }
        $scale = $DB->get_field('scale', 'scale', ['id' => -$ratingscale]);
        return $scale === false ? 0 : count(explode(',', $scale));
    }

    /**
     * The choices on the activity's Rating scale, lowest first.
     *
     * @return ratingelement[] Each with rating (the stored value) and name (what to show).
     */
    public function get_scale_items(): array {
        global $DB;
        $ratingscale = (int) $this->instance->ratingscale;
        if ($ratingscale < 0) {
            $scale = $DB->get_field('scale', 'scale', ['id' => -$ratingscale]);
            return $scale === false ? [] : array_values(self::make_ratings_for_template_from_list($scale));
        }
        $items = [];
        for ($i = 1; $i <= $ratingscale; $i++) {
            $r = new ratingelement();
            $r->rating = $i;
            $r->name = ' ' . $i . '/' . $ratingscale . ' ';
            $items[] = $r;
        }
        return $items;
    }

    /**
     * Format a stored Rating value for display.
     *
     * @param int|null $value
     * @return string|null Scale ratings show the scale item and value; points show the value.
     */
    public function format_rating($value): ?string {
        if ($value === null) {
            return null;
        }
        if ((int) $this->instance->ratingscale >= 0) {
            return (string) $value;
        }
        $items = $this->get_scale_items();
        $item = $items[(int) $value - 1] ?? null;
        if ($item === null) {
            return (string) $value;
        }
        return get_string('scaledisplayformat', 'peerassessment', ['text' => $item->name, 'value' => $value]);
    }

    /**
     * Save a Rater's whole Submission: a Rating for every Ratee on every Criterion, plus a Comment.
     *
     * Submissions are all or nothing (see CONTEXT.md): if any Rating is missing, or any Ratee or
     * Criterion is unknown, nothing is saved.
     *
     * @param int $raterid
     * @param array $values Rating values as [rateeid => [criterionid => value]].
     * @param string $comment
     * @return void
     * @throws invalid_rating_exception If the Submission is incomplete or contains unknown entries.
     */
    public function submit(int $raterid, array $values, string $comment): void {
        $memberids = array_keys($this->get_members());
        $criterionids = array_keys($this->get_criteria());

        $unknownratees = array_diff(array_keys($values), $memberids);
        if ($unknownratees) {
            throw new invalid_rating_exception('notamemberofgroup_warning', 'peerassessment', '', (object) [
                'affecteduserid' => reset($unknownratees),
                'groupid' => $this->group->id,
            ]);
        }
        foreach ($memberids as $rateeid) {
            $given = $values[$rateeid] ?? [];
            if (array_diff(array_keys($given), $criterionids)) {
                throw new invalid_rating_exception('invalidcriterion', 'peerassessment');
            }
            foreach ($criterionids as $criterionid) {
                if (!isset($given[$criterionid]) || $given[$criterionid] === '') {
                    throw new invalid_rating_exception('incompletesubmission', 'peerassessment');
                }
            }
        }

        $this->clear_rating_queue();
        foreach ($memberids as $rateeid) {
            foreach ($criterionids as $criterionid) {
                $this->rate($rateeid, $values[$rateeid][$criterionid], $raterid, $criterionid);
            }
        }
        $this->comment($raterid, $comment);
        $this->save_ratings();
    }
    private $dbcomment;
    /**
     * Saves a comment by userid against the PA activity
     * @param int $userid Moodle ID of user making the comment
     * @param string $commenttext Comment text entered by the user.
     */
    public function comment($userid, $commenttext) {
        global $DB;
        // Save the comment.
        $comments = $DB->get_records(
            'peerassessment_comments',
            [
                'userid' => $userid,
                'groupid' => $this->group->id,
                'peerassessment' => $this->instance->id,
            ],
            'id ASC'
        );
        $commentcount = count($comments);
        $comment = new stdClass();

        if ($commentcount > 1) {
            // debugging("{$commentcount} comments found for {$userid} in peer assessment activity id {$this->instance->id}", DEBUG_DEVELOPER);
            // we have an interesting issue    of multiple previous comments
            // print_error('multiplecommentsfounderror', 'mod_peerassessment', ['count' => $commentcount, 'userid' => $userid, 'instanceid' => $this->instance->id]);
            throw new multiplecomments_exception(
                $commentcount,
                $userid,
                $this->instance->id
            );
        } else if ($commentcount == 1) {
            // We have exactly 1 previous comment (lets update it).
            $comment = array_values($comments)[0];
            $t = time();
            $comment->timemodified = $t;
            $comment->timecreated = $t;
            $comment->groupid = $this->group->id;
        } else {
            // we have no comment, create a    whole new one
            $comment->userid = $userid;
            $comment->peerassessment = $this->instance->id;
            $t = time();
            $comment->timemodified = $t;
            $comment->timecreated = $t;
            $comment->groupid = $this->group->id;
        }
        $comment->studentcomment = $commenttext;
        $this->dbcomment = $comment;
    }

    private $comments;
    /**
     * Returns the comment made by user in the activity.
     */
    public function get_comment($userid = false) {
        global $DB, $USER;
        if ($userid === false) {
            $userid = $USER->id;
        }
        if ($this->comments === null) {
            $comments = $DB->get_records('peerassessment_comments', [
                'peerassessment' => $this->instance->id,
                'groupid' => $this->group->id,
            ]);
            $this->comments = [];
            foreach ($comments as $cid => $c) {
                $this->comments[$c->userid] = $c;
            }
        }
        return $this->comments[$userid] ?? null;
    }

    /**
     * Check if the PAInstance is available to a given user.
     *
     * It is available if the $touserid *hasn't* given a rating to any
     * @param int $touserid User id of user to check if they have given a rating.
     */
    public function has_rated($touserid) {
        global $DB;
        $given = $DB->count_records('peerassessment_ratings', [
            'peerassessment' => $this->instance->id,
            'ratedby' => $touserid,
            'groupid' => $this->group->id,
        ]);
        return $given != 0;
    }
    /**
     * Get the average rating for a given student.
     *
     * With no Criterion given, this averages over all Criteria. Because Submissions are all or
     * nothing, that equals the mean of the student's Criterion results (their Overall result).
     *
     * @param int $userid
     * @param bool $includeself Include ratings user has made of themself.
     * @param int|null $criterionid Limit to one Criterion.
     * @return float|null
     */
    public function get_student_average_rating_received($userid, $includeself = false, ?int $criterionid = null) {
        global $DB;
        $memberids = array_keys($this->get_members());
        if (empty($memberids)) {
            return null;
        }
        [$uselect, $uparams] = $DB->get_in_or_equal($memberids);
        $sql = "SELECT AVG(rating) AS average
            FROM {peerassessment_ratings} pa
            JOIN {groups_members} gm ON gm.groupid = pa.groupid
            WHERE peerassessment = ?
            AND pa.userid = ? 
            AND pa.groupid = ?
            AND pa.ratedby {$uselect}";

        $params = [$this->instance->id, $userid, $this->group->id];
        $params = array_merge($params, $uparams);
        if (!$includeself) {
            peerassessment_trace('Excluding self', DEBUG_DEVELOPER);
            $sql .= " AND pa.ratedby <> ?";
            $params[] = $userid;
        }
        if ($criterionid !== null) {
            $sql .= " AND pa.criterion = ?";
            $params[] = $criterionid;
        }
        $rs = $DB->get_record_sql($sql, $params);
        peerassessment_trace("User {$userid} average rating awarded: {$rs->average}", DEBUG_DEVELOPER);
        return $rs->average;
    }

    /**
     * Get the average rating *given* by a student.
     * @param int $userid ID of the user giving the rating.
     * @param bool $includeself Include ratings use has made of themself.
     * @param int|null $criterionid Limit to one Criterion.
     * @return float|null
     */
    public function get_student_average_rating_given($userid, $includeself = false, ?int $criterionid = null) {
        global $DB;
        $memberids = array_keys($this->get_members());
        if (empty($memberids)) {
            return null;
        }
        [$uselect, $uparams] = $DB->get_in_or_equal($memberids);

        // Average of ratings given by $userid to users currently in the group.
        $sql = "SELECT AVG(rating) AS average
                FROM {peerassessment_ratings} pa
                WHERE peerassessment = ?
                AND pa.ratedby = ?
                AND pa.groupid = ?
                AND pa.userid {$uselect}
                ";
        $params = [$this->instance->id, $userid, $this->group->id];
        $params = array_merge($params, $uparams);
        if (!$includeself) {
            peerassessment_trace('Excluding self', DEBUG_DEVELOPER);
            $sql .= " AND pa.userid <> ?";
            $params[] = $userid;
        }
        if ($criterionid !== null) {
            $sql .= " AND pa.criterion = ?";
            $params[] = $criterionid;
        }

        $rs = $DB->get_record_sql($sql, $params);
        peerassessment_trace("User {$userid} gave an average rating of : {$rs->average}", DEBUG_DEVELOPER);
        return $rs->average;
    }

    public const RATING_POINTS = 0;
    public const RATING_SCALE = 1;
    private $scale;
    public function get_rating_method() {
        global $DB;
        $scaleid = -($this->instance->ratingscale);
        if ($scale = $DB->get_record('scale', ['id' => $scaleid])) {
            $this->scale = $scale;
        }
    }
    private $ratingmethodtype;
    /**
     * Returns what sort of rating method is being used
     */
    public function get_rating_method_type() {
        $scaleid = (int)$this->instance->ratingscale;
        if ($scaleid < 0) {
            return self::RATING_SCALE;
        } else {
            return self::RATING_SCALE;
        }
    }

    private $scaleitems;
    public function get_scaleitems() {
    }

    /**
     * Instead of returning an associative array, return an array with the items
     * as objects;
     * @param unknown $list
     * @param string $separator
     * @return stdClass[]
     */
    static function make_ratings_for_template_from_list($list, $separator = ',') {
        // $array = array_reverse(explode($separator, $list), true);
        $array = explode($separator, $list);
        $outarray = [];
        foreach ($array as $key => $item) {
            $r = new ratingelement();
            $r->rating = $key + 1;
            $r->name = $item;
            $outarray[$key] = $r;
        }
        return $outarray;
    }
    /**
     * Extracts the rater, ratee and criterion from a form field name of the form "rating_X|Y|C".
     *
     * @param string $key
     * @return ratingelement|null Null if the key is not a well-formed rating field.
     */
    public static function extract_rating_values($key) {
        if (!str_starts_with(strtolower((string) $key), 'rating_')) {
            return null;
        }
        $parts = explode('|', substr((string) $key, 7));
        if (count($parts) !== 3 || array_filter($parts, fn($p) => !ctype_digit($p))) {
            return null;
        }
        $r = new ratingelement();
        [$r->rater, $r->ratee, $r->criterion] = array_map('intval', $parts);
        return $r;
    }
}
