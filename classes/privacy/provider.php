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

namespace mod_peerassessment\privacy;

use coding_exception;
use core\context\module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\userlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;
use core_privacy\local\request\core_userlist_provider;
use dml_exception;
use stdClass;

class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'peerassessment_ratings',
            [
                'userid' => 'privacy:metadata:peerassessment_ratings:userid',
                'peerassessment' => 'privacy:metadata:peerassessment_ratings:peerassessment',
                'rating' => 'privacy:metadata:peerassessment_ratings:rating',
                'ratedby' => 'privacy:metadata:peerassessment_ratings:ratedby',
                'groupid' => 'privacy:metadata:groupid',
                'criterion' => 'privacy:metadata:peerassessment_ratings:criterion',
                'timemodified' => 'privacy:metadata:timemodified',
            ],
            'privacy:metadata:peerassessment_ratings'
        );
        $collection->add_database_table(
            'peerassessment_comments',
            [
              'userid' => 'privacy:metadata:peerassessment_comments:userid',
              'peerassessment' => 'privacy:metadata:peerassessment',
              'timecreated' => 'privacy:metadata:timecreated',
              'timemodified' => 'privacy:metadata:timemodified',
              'studentcomment' => 'privacy:metadata:peerassessment_comments:studentcomment',
              'groupid' => 'privacy:metadata:groupid',
            ],
            'privacy:metadata:peerassessment_comments'
        );

        return $collection;
    }

    /**
     * Get contexts for the specified user.
     *
     * Ratings belong to the student being rated. Comments are included for the commenting student
     * (non-empty comments only).
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        // Fetch all the contexts where the subject has been rated or has made a (non-empty) comment.
        $sql = "SELECT DISTINCT c.id
                  FROM {context} c
            INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
            INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
            INNER JOIN {peerassessment} pa ON pa.id = cm.instance
             LEFT JOIN {peerassessment_ratings} par ON par.peerassessment = pa.id
             LEFT JOIN {peerassessment_comments} pac ON pac.peerassessment = pa.id
                 WHERE (
                  par.userid = :userid1
                 )
                 OR (
                  pac.userid = :userid2
                  AND
                  pac.studentcomment != ''
                )
        ";
        $params = [
            'modname' => "peerassessment",
            'contextlevel' => module::LEVEL,
            'userid1'   => $userid,
            'userid2'   => $userid,
        ];

        $contextlist->add_from_sql($sql, $params);

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * Users with data in this activity are:
     * - Users who have been rated (peerassessment_ratings.userid)
     * - Users who have left a comment (peerassessment_comments.userid)
     *
     * @param userlist $userlist The userlist to add users to.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();

        // Only act on activity module contexts.
        if ($context->contextlevel != module::LEVEL) {
            return;
        }

        // Ensure this is a peerassessment cm.
        if (!$cm = get_coursemodule_from_id('peerassessment', $context->instanceid)) {
            return;
        }

        $instanceid = $cm->instance;

        // Users who have been rated in this activity.
        $sql = "SELECT par.userid
                  FROM {peerassessment_ratings} par
                 WHERE par.peerassessment = :pa1";
        $userlist->add_from_sql('userid', $sql, ['pa1' => $instanceid]);

        // Users who have made comments in this activity (non-empty comments only).
        $sql = "SELECT pac.userid
                  FROM {peerassessment_comments} pac
                 WHERE pac.peerassessment = :pa2
                   AND pac.studentcomment <> ''";
        $userlist->add_from_sql('userid', $sql, ['pa2' => $instanceid]);
    }

    /**
     * Export the supplied personal data for a single peer assessment activity,
     * along with any generic data or area files.
     *
     * @see \mod_choice\privacy\provider::export_choice_data_for_user() Basis of this code.
     * @param array $padata
     */
    protected static function export_pa_data_for_user(array $padata, module $context, stdClass $user, $subcontext = []) {
        // Fetch generic module data.
        $contextdata = helper::get_context_data($context, $user);

        // Merge with peer assessment rating data.
        $contextdata = (object) array_merge((array)$contextdata, $padata);
        writer::with_context($context)->export_data($subcontext, $contextdata);

        // Write generic module intro files.
        helper::export_context_files($context, $user);
    }
    /**
     * Export user data.
     *
     * We need to export:
     * 1) The ratings made against this user (where they are the ratee)
     * 2) The comments made by this user (where they are the rater)
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        if (empty($contextlist->count())) {
            return;
        }

        $user = $contextlist->get_user();
        self::export_ratings($contextlist, $user);
        self::export_comments($contextlist, $user);
    }

    /**
     * Export ratings.
     * @throws coding_exception
     * @throws dml_exception
     */
    protected static function export_ratings(approved_contextlist $contextlist, $user) {
        global $DB;

        [$contextsql, $contextparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);

        // Ratings received by the user, with the Criterion each was given for.
        $sql = "SELECT par.id, cm.id AS cmid, crit.name AS criterion, par.rating, par.timemodified
                  FROM {context} c
            INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
            INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
            INNER JOIN {peerassessment_ratings} par ON par.peerassessment = cm.instance
             LEFT JOIN {peerassessment_criteria} crit ON crit.id = par.criterion
                 WHERE c.id {$contextsql}
                       AND par.userid = :userid
              ORDER BY cm.id, crit.sortorder, par.id";

        $params = ['userid' => $user->id, 'contextlevel' => CONTEXT_MODULE, 'modname' => 'peerassessment'] + $contextparams;

        $bycm = [];
        $ratings = $DB->get_recordset_sql($sql, $params);
        foreach ($ratings as $rating) {
            $bycm[$rating->cmid][] = (object) [
                'criterion' => $rating->criterion,
                'rating' => $rating->rating,
                'timemodified' => transform::datetime($rating->timemodified),
            ];
        }
        $ratings->close();

        foreach ($bycm as $cmid => $ratingdata) {
            self::export_pa_data_for_user(['ratings' => $ratingdata], module::instance($cmid), $user, ['ratings']);
        }
    }

    /**
     * Export peer assessment comments made by the user.
     *
     * @param approved_contextlist $contextlist
     * @param stdClass $user
     */
    protected static function export_comments(approved_contextlist $contextlist, $user) {
        global $DB;
        if (empty($contextlist->get_contextids())) {
            // This will also prevent an empty array being passed to get_in_or_equal().
            return;
        }
        [$contextsql, $contextparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);

        $sql = "SELECT cm.id AS cmid,
                      pac.studentcomment AS comment,
                      pac.timecreated AS timecreated,
                      pac.timemodified AS timemodified
                 FROM {context} c
           INNER JOIN {course_modules} cm ON cm.id = c.instanceid
           INNER JOIN {peerassessment_comments} pac ON pac.peerassessment = cm.instance
                WHERE c.id {$contextsql}
                      AND pac.userid = :userid
             ORDER BY cm.id";

        $params = ['userid' => $user->id] + $contextparams;

        $lastcmid = null;

        $comments = $DB->get_recordset_sql($sql, $params);
        $commentdata = [];
        foreach ($comments as $comment) {
            if ($lastcmid != $comment->cmid) {
                if ($commentdata !== []) {
                    $context = module::instance($lastcmid);
                    self::export_pa_data_for_user($commentdata, $context, $user, ['comments']);
                }
                $commentdata = [
                    'comment' => [],
                    'timecreated' => transform::datetime($comment->timecreated),
                    'timemodified' => transform::datetime($comment->timemodified),

                ];
            }
            $commentdata['comment'] = $comment->comment;
            $lastcmid = $comment->cmid;
        }
        $comments->close();

        if ($commentdata !== []) {
            $context = module::instance($lastcmid);
            self::export_pa_data_for_user($commentdata, $context, $user, ['comments']);
        }
    }
    /**
     * Delete all user data in the specified context.
     *
     * @param \core\context $context
     */
    public static function delete_data_for_all_users_in_context(\core\context $context) {
        global $DB;

        if ($context->contextlevel != module::LEVEL) {
            return;
        }
        if (!$cm = get_coursemodule_from_id('peerassessment', $context->instanceid)) {
            return;
        }

        $instanceid = $cm->instance;

        $tx = $DB->start_delegated_transaction();
        $DB->delete_records('peerassessment_ratings', [
            'peerassessment' => $instanceid,
        ]);

        $DB->delete_records('peerassessment_comments', [
            'peerassessment' => $instanceid,
        ]);
        $tx->allow_commit();
    }

    /**
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        if (empty($contextlist->count())) {
            return;
        }
        $tx = $DB->start_delegated_transaction();
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            // Sanity check that the context is a peerassessment context.
            if (!$cm = get_coursemodule_from_id('peerassessment', $context->instanceid)) {
                continue;
            }
            $instanceid = $cm->instance;

            $DB->delete_records('peerassessment_ratings', [
                'peerassessment' => $instanceid,
                'ratedby' => $userid,
            ]);
            $DB->delete_records('peerassessment_comments', [
                'peerassessment' => $instanceid,
                'userid' => $userid,
            ]);
        }
        $tx->allow_commit();
    }

    /**
     * Delete multiple users within a single context.
     *
     * For peerassessment we remove:
     * - Ratings made by the specified users (peerassessment_ratings.ratedby)
     * - Comments made by the specified users (peerassessment_comments.userid)
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();

        if ($context->contextlevel != module::LEVEL) {
            return;
        }
        if (!$cm = get_coursemodule_from_id('peerassessment', $context->instanceid)) {
            return;
        }

        $instanceid = $cm->instance;
        $userids = $userlist->get_userids();

        if (empty($userids)) {
            return;
        }

        list($insql, $inparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        $tx = $DB->start_delegated_transaction();

        // Delete ratings made by the users in this activity.
        $params = ['pa' => $instanceid] + $inparams;
        $DB->delete_records_select('peerassessment_ratings',
            "peerassessment = :pa AND ratedby {$insql}", $params);

        // Delete comments made by the users in this activity.
        $params = ['pa' => $instanceid] + $inparams;
        $DB->delete_records_select('peerassessment_comments',
            "peerassessment = :pa AND userid {$insql}", $params);

        $tx->allow_commit();
    }
}
