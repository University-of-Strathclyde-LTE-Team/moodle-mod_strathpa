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

/**
 * Give every activity without Criteria a single Criterion named after the activity.
 *
 * Existing activities had one implicit rating per peer; this makes that explicit as their only
 * Criterion (GitHub #5). The Criterion takes grade itemnumber 1. Deliberately does not use
 * \mod_peerassessment\criteria so the step stays fixed if that class changes.
 *
 * @return void
 */
function mod_peerassessment_upgrade_create_default_criteria(): void {
    global $DB;

    $sql = "SELECT pa.id, pa.name
              FROM {peerassessment} pa
         LEFT JOIN {peerassessment_criteria} c ON c.peerassessment = pa.id
             WHERE c.id IS NULL";
    $activities = $DB->get_recordset_sql($sql);
    $now = time();
    foreach ($activities as $pa) {
        $DB->insert_record('peerassessment_criteria', (object) [
            'peerassessment' => $pa->id,
            'name' => core_text::substr(trim((string) $pa->name), 0, 255),
            'description' => '',
            'descriptionformat' => FORMAT_HTML,
            'itemnumber' => 1,
            'sortorder' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $DB->set_field('peerassessment', 'lastcriterionitemnumber', 1, ['id' => $pa->id]);
    }
    $activities->close();
}

/**
 * Point every rating without a criterion at its activity's first criterion (GitHub #6).
 *
 * Before multiple criteria, each activity had a single implicit criterion, which the 2026120400
 * upgrade made explicit. Ratings made before that belong to it.
 *
 * @return void
 */
function mod_peerassessment_upgrade_assign_rating_criteria(): void {
    global $DB;

    $sql = "SELECT DISTINCT r.peerassessment
              FROM {peerassessment_ratings} r
             WHERE r.criterion = 0";
    $activityids = $DB->get_fieldset_sql($sql);
    foreach ($activityids as $paid) {
        $first = $DB->get_records('peerassessment_criteria', ['peerassessment' => $paid], 'sortorder ASC, id ASC', 'id', 0, 1);
        if (!$first) {
            // Ratings left behind by a deleted activity; nothing to point them at.
            continue;
        }
        $DB->set_field('peerassessment_ratings', 'criterion', reset($first)->id, ['peerassessment' => $paid, 'criterion' => 0]);
    }
}

/**
 * Remove duplicate ratings, keeping the most recent one for each rater, ratee and criterion (GitHub #6).
 *
 * Nothing used to stop the same rating being stored twice. Duplicates must go before the unique
 * index is added.
 *
 * @return int Number of rows deleted.
 */
function mod_peerassessment_upgrade_remove_duplicate_ratings(): int {
    global $DB;

    $sql = "SELECT r.id, r.peerassessment, r.groupid, r.ratedby, r.userid, r.criterion
              FROM {peerassessment_ratings} r
              JOIN (
                    SELECT peerassessment, groupid, ratedby, userid, criterion
                      FROM {peerassessment_ratings}
                  GROUP BY peerassessment, groupid, ratedby, userid, criterion
                    HAVING COUNT(1) > 1
                   ) d ON d.peerassessment = r.peerassessment AND d.groupid = r.groupid AND d.ratedby = r.ratedby
                      AND d.userid = r.userid AND d.criterion = r.criterion
          ORDER BY r.peerassessment, r.groupid, r.ratedby, r.userid, r.criterion, r.timemodified DESC, r.id DESC";
    $rows = $DB->get_recordset_sql($sql);
    $previous = null;
    $delete = [];
    foreach ($rows as $row) {
        $key = "{$row->peerassessment}:{$row->groupid}:{$row->ratedby}:{$row->userid}:{$row->criterion}";
        if ($key === $previous) {
            $delete[] = $row->id;
        }
        $previous = $key;
    }
    $rows->close();

    foreach (array_chunk($delete, 500) as $chunk) {
        $DB->delete_records_list('peerassessment_ratings', 'id', $chunk);
    }
    return count($delete);
}
