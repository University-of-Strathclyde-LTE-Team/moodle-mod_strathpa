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

use core_text;
use moodle_exception;
use stdClass;

/**
 * The Criteria of a peer assessment activity.
 *
 * A Criterion is one aspect of a student's contribution that the teacher defines and students rate.
 * Every activity has at least one. See CONTEXT.md for the vocabulary and docs/adr/0001 for why each
 * Criterion owns a grade itemnumber that is never changed or reused.
 *
 * @package    mod_peerassessment
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class criteria {
    /** @var string Database table holding Criteria. */
    public const TABLE = 'peerassessment_criteria';

    /** @var int Maximum number of Criteria in one activity. */
    public const MAX_CRITERIA = 20;

    /** @var int Highest grade itemnumber a Criterion may use; 1000 and above belong to outcomes. */
    public const MAX_ITEMNUMBER = 999;

    /** @var int Maximum length of a Criterion Name. */
    public const MAX_NAME_LENGTH = 255;

    /** @var string Form field: hidden Criterion id. */
    public const FIELD_ID = 'criterionid';

    /** @var string Form field: Criterion Name. */
    public const FIELD_NAME = 'criterionname';

    /** @var string Form field: Criterion Description editor. */
    public const FIELD_DESCRIPTION = 'criteriondescription';

    /** @var string Form field: Criterion position select. */
    public const FIELD_POSITION = 'criterionposition';

    /** @var string Form field: delete button for a Criterion row. */
    public const FIELD_DELETE = 'criteriondelete';

    /** @var string Form field: hidden count of Criterion rows. */
    public const FIELD_REPEATS = 'criteria_repeats';

    /** @var string Form field: "Add another criterion" button. */
    public const FIELD_ADD = 'criteria_add';

    /**
     * Get the Criteria of an activity, in order.
     *
     * @param int $peerassessmentid
     * @return stdClass[] Criterion records keyed by id, ordered by sortorder.
     */
    public static function get_for_activity(int $peerassessmentid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['peerassessment' => $peerassessmentid], 'sortorder ASC, id ASC');
    }

    /**
     * Give an activity its default Criterion, named after the activity, if it has none.
     *
     * Used when an activity is created without any Criteria being specified, and when restoring a
     * backup made before Criteria existed.
     *
     * @param stdClass $peerassessment Activity record (needs id and name).
     * @return void
     */
    public static function ensure_default(stdClass $peerassessment): void {
        global $DB;
        if ($DB->record_exists(self::TABLE, ['peerassessment' => $peerassessment->id])) {
            return;
        }
        self::save($peerassessment->id, [
            (object) [
                'id' => 0,
                'name' => core_text::substr(trim($peerassessment->name), 0, self::MAX_NAME_LENGTH),
                'description' => '',
                'descriptionformat' => FORMAT_HTML,
            ],
        ]);
    }

    /**
     * Replace an activity's Criteria with the given ordered list.
     *
     * Criteria in the list with an id are updated, those without are created, and existing Criteria
     * missing from the list are deleted. Sort order follows list order. New Criteria get a grade
     * itemnumber that has never been used in this activity.
     *
     * @param int $peerassessmentid
     * @param stdClass[] $criteria Ordered list of objects with id (0 for new), name, description, descriptionformat.
     * @return void
     */
    public static function save(int $peerassessmentid, array $criteria): void {
        global $DB;

        $existing = self::get_for_activity($peerassessmentid);
        $now = time();
        $transaction = $DB->start_delegated_transaction();

        $keep = [];
        foreach (array_values($criteria) as $sortorder => $criterion) {
            $record = (object) [
                'name' => trim($criterion->name),
                'description' => $criterion->description ?? '',
                'descriptionformat' => $criterion->descriptionformat ?? FORMAT_HTML,
                'sortorder' => $sortorder,
                'timemodified' => $now,
            ];
            if (!empty($criterion->id) && isset($existing[$criterion->id])) {
                $record->id = $criterion->id;
                $DB->update_record(self::TABLE, $record);
                $keep[$criterion->id] = true;
            } else {
                $record->peerassessment = $peerassessmentid;
                $record->itemnumber = self::allocate_itemnumber($peerassessmentid);
                $record->timecreated = $now;
                $DB->insert_record(self::TABLE, $record);
            }
        }

        foreach (array_keys($existing) as $id) {
            if (!isset($keep[$id])) {
                $DB->delete_records(self::TABLE, ['id' => $id]);
            }
        }

        $transaction->allow_commit();
    }

    /**
     * Delete all Criteria of an activity.
     *
     * @param int $peerassessmentid
     * @return void
     */
    public static function delete_for_activity(int $peerassessmentid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['peerassessment' => $peerassessmentid]);
    }

    /**
     * Turn submitted settings form data into an ordered list of Criteria.
     *
     * Rows removed with the row delete button are absent from the data and so are dropped. Rows are
     * ordered by their chosen position; rows with the same position keep their form order.
     *
     * @param stdClass $data Data from the activity settings form.
     * @return stdClass[] Ordered list of objects with formindex, id, name, description, descriptionformat.
     */
    public static function from_form_data(stdClass $data): array {
        $names = (array) ($data->{self::FIELD_NAME} ?? []);
        $ids = (array) ($data->{self::FIELD_ID} ?? []);
        $descriptions = (array) ($data->{self::FIELD_DESCRIPTION} ?? []);
        $positions = (array) ($data->{self::FIELD_POSITION} ?? []);

        $criteria = [];
        foreach ($names as $index => $name) {
            $description = $descriptions[$index] ?? ['text' => '', 'format' => FORMAT_HTML];
            $criteria[] = (object) [
                'formindex' => $index,
                'id' => (int) ($ids[$index] ?? 0),
                'name' => trim((string) $name),
                'description' => (string) ($description['text'] ?? ''),
                'descriptionformat' => (int) ($description['format'] ?? FORMAT_HTML),
                'position' => (int) ($positions[$index] ?? PHP_INT_MAX),
            ];
        }

        // Stable sort by position, falling back to form order.
        usort($criteria, fn($a, $b) => [$a->position, $a->formindex] <=> [$b->position, $b->formindex]);
        foreach ($criteria as $criterion) {
            unset($criterion->position);
        }
        return $criteria;
    }

    /**
     * Build settings form default values for an activity's Criteria.
     *
     * @param stdClass[] $criteria Ordered Criterion records.
     * @return array Form default values keyed by element name.
     */
    public static function to_form_data(array $criteria): array {
        $values = [];
        foreach (array_values($criteria) as $index => $criterion) {
            $values[self::FIELD_ID . "[$index]"] = $criterion->id;
            $values[self::FIELD_NAME . "[$index]"] = $criterion->name;
            $values[self::FIELD_DESCRIPTION . "[$index]"] = [
                'text' => $criterion->description ?? '',
                'format' => $criterion->descriptionformat ?? FORMAT_HTML,
            ];
            $values[self::FIELD_POSITION . "[$index]"] = $index + 1;
        }
        return $values;
    }

    /**
     * Check a submitted list of Criteria.
     *
     * @param stdClass[] $criteria List as returned by {@see from_form_data()}.
     * @return array Errors keyed by settings form element name.
     */
    public static function validate(array $criteria): array {
        $errors = [];
        if (empty($criteria)) {
            $errors[self::FIELD_ADD] = get_string('criteria_error_none', 'peerassessment');
            return $errors;
        }
        if (count($criteria) > self::MAX_CRITERIA) {
            $errors[self::FIELD_ADD] = get_string('criteria_error_toomany', 'peerassessment', self::MAX_CRITERIA);
        }

        $seen = [];
        foreach ($criteria as $criterion) {
            $element = self::FIELD_NAME . "[{$criterion->formindex}]";
            if ($criterion->name === '') {
                $errors[$element] = get_string('criteria_error_namerequired', 'peerassessment');
                continue;
            }
            if (core_text::strlen($criterion->name) > self::MAX_NAME_LENGTH) {
                $errors[$element] = get_string('maximumchars', '', self::MAX_NAME_LENGTH);
                continue;
            }
            $key = core_text::strtolower($criterion->name);
            if (isset($seen[$key])) {
                $errors[$element] = get_string('criteria_error_nameduplicate', 'peerassessment');
                continue;
            }
            $seen[$key] = true;
        }
        return $errors;
    }

    /**
     * Allocate the next unused grade itemnumber for a Criterion in an activity.
     *
     * @param int $peerassessmentid
     * @return int
     * @throws moodle_exception If the activity has used up every itemnumber.
     */
    protected static function allocate_itemnumber(int $peerassessmentid): int {
        global $DB;
        $last = (int) $DB->get_field('peerassessment', 'lastcriterionitemnumber', ['id' => $peerassessmentid], MUST_EXIST);
        $next = $last + 1;
        if ($next > self::MAX_ITEMNUMBER) {
            throw new moodle_exception('criteria_error_itemnumbers', 'peerassessment');
        }
        $DB->set_field('peerassessment', 'lastcriterionitemnumber', $next, ['id' => $peerassessmentid]);
        return $next;
    }
}
