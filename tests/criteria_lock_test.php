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

use advanced_testcase;
use core\context\module;
use mod_peerassessment\event\criteria_unlocked;
use mod_peerassessment\event\criterion_created;
use mod_peerassessment\event\criterion_deleted;
use mod_peerassessment\event\criterion_updated;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use stdClass;

/**
 * Tests for the Criteria lock, Unlock and audit events (GitHub #8).
 *
 * @package    mod_peerassessment
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(criteria::class)]
#[CoversFunction('peerassessment_update_instance')]
final class criteria_lock_test extends advanced_testcase {
    /** @var stdClass Course. */
    protected $course;

    /** @var stdClass Group. */
    protected $group;

    /** @var stdClass[] Students in the group. */
    protected $students;

    /** @var stdClass Editing teacher. */
    protected $teacher;

    /** @var stdClass Non-editing teacher (no unlock capability). */
    protected $nonediting;

    /**
     * Course with an editing teacher, a non-editing teacher and a group of two students.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerassessment/lib.php');
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $this->group = $generator->create_group(['courseid' => $this->course->id]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->nonediting = $generator->create_and_enrol($this->course, 'teacher');
        $this->students = [];
        foreach ([1, 2] as $i) {
            $student = $generator->create_and_enrol($this->course, 'student');
            $generator->create_group_member(['groupid' => $this->group->id, 'userid' => $student->id]);
            $this->students[] = $student;
        }
    }

    /**
     * Create an activity with the given Criteria.
     *
     * @param string[] $names
     * @return stdClass Activity record with cmid.
     */
    protected function create_activity(array $names): stdClass {
        global $DB;
        $settings = ['course' => $this->course->id, 'criteria' => $names, 'ratingscale' => 5];
        $pa = $this->getDataGenerator()->create_module('peerassessment', $settings);
        $record = $DB->get_record('peerassessment', ['id' => $pa->id], '*', MUST_EXIST);
        $record->cmid = $pa->cmid;
        return $record;
    }

    /**
     * Have the first student submit ratings of 3 for everyone on every Criterion.
     *
     * @param stdClass $pa
     * @return void
     */
    protected function rate(stdClass $pa): void {
        $pai = new peerassessment($pa, $this->group->id);
        $values = [];
        foreach (array_keys($pai->get_members()) as $rateeid) {
            foreach (array_keys($pai->get_criteria()) as $criterionid) {
                $values[$rateeid][$criterionid] = 3;
            }
        }
        $pai->submit($this->students[0]->id, $values, '');
    }

    /**
     * Settings form data for an activity, with the Criteria given as [id => name] (id 0 for new).
     *
     * @param stdClass $pa
     * @param array $criteria List of [id, name].
     * @param array $extra Other form fields.
     * @return stdClass
     */
    protected function form_data(stdClass $pa, array $criteria, array $extra = []): stdClass {
        $data = clone $pa;
        $data->instance = $pa->id;
        $data->coursemodule = $pa->cmid;
        $data->cmidnumber = '';
        foreach (array_values($criteria) as $i => [$id, $name]) {
            $data->{criteria::FIELD_ID}[$i] = $id;
            $data->{criteria::FIELD_NAME}[$i] = $name;
            $data->{criteria::FIELD_DESCRIPTION}[$i] = ['text' => '', 'format' => FORMAT_HTML];
            $data->{criteria::FIELD_POSITION}[$i] = $i + 1;
        }
        foreach ($extra as $field => $value) {
            $data->$field = $value;
        }
        return $data;
    }

    /**
     * Names of the activity's Criteria, in order.
     *
     * @param stdClass $pa
     * @return string[]
     */
    protected function names(stdClass $pa): array {
        return array_values(array_column(criteria::get_for_activity($pa->id), 'name'));
    }

    public function test_removing_a_criterion_deletes_its_ratings_and_is_logged(): void {
        global $DB;
        $pa = $this->create_activity(['Contribution', 'Communication']);
        [$contribution, $communication] = array_values(criteria::get_for_activity($pa->id));
        $this->rate($pa);
        $sink = $this->redirectEvents();

        criteria::save($pa->id, [$contribution], module::instance($pa->cmid), 'Added by mistake');

        $this->assertEquals(0, $DB->count_records('peerassessment_ratings', ['criterion' => $communication->id]));
        $this->assertEquals(2, $DB->count_records('peerassessment_ratings', ['criterion' => $contribution->id]));
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof criterion_deleted));
        $this->assertCount(1, $events);
        $this->assertEquals($communication->id, $events[0]->objectid);
        $this->assertSame('Communication', $events[0]->other['before']['name']);
        $this->assertEquals(2, $events[0]->other['ratingsdeleted']);
        $this->assertSame('Added by mistake', $events[0]->other['reason']);
    }

    public function test_changes_are_logged_with_before_and_after(): void {
        $pa = $this->create_activity(['Contribution', 'Communication']);
        [$contribution, $communication] = array_values(criteria::get_for_activity($pa->id));
        $sink = $this->redirectEvents();

        $contribution->name = 'Effort';
        $new = (object) ['id' => 0, 'name' => 'Reliability', 'description' => '', 'descriptionformat' => FORMAT_HTML];
        criteria::save($pa->id, [$contribution, $communication, $new], module::instance($pa->cmid));

        $updated = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof criterion_updated));
        $created = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof criterion_created));
        // Communication did not change, so only Contribution is logged as updated.
        $this->assertCount(1, $updated);
        $this->assertSame('Contribution', $updated[0]->other['before']['name']);
        $this->assertSame('Effort', $updated[0]->other['after']['name']);
        $this->assertCount(1, $created);
        $this->assertSame('Reliability', $created[0]->other['after']['name']);
    }

    public function test_locked_settings_ignore_criteria_and_scale_changes(): void {
        global $DB;
        $pa = $this->create_activity(['Contribution']);
        $criterion = array_values(criteria::get_for_activity($pa->id))[0];
        $this->rate($pa);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();

        peerassessment_update_instance($this->form_data($pa, [[$criterion->id, 'Renamed'], [0, 'Added']], [
            'ratingscale' => 7,
        ]), null);

        $this->assertSame(['Contribution'], $this->names($pa));
        $this->assertEquals(5, $DB->get_field('peerassessment', 'ratingscale', ['id' => $pa->id]));
        $this->assertEmpty(array_filter($sink->get_events(), fn($e) => $e instanceof criterion_updated));
    }

    public function test_unlock_without_capability_is_ignored(): void {
        $pa = $this->create_activity(['Contribution']);
        $criterion = array_values(criteria::get_for_activity($pa->id))[0];
        $this->rate($pa);
        $this->setUser($this->nonediting);

        // A tampered hidden field claims the form was unlocked.
        peerassessment_update_instance($this->form_data($pa, [[$criterion->id, 'Renamed']], [
            criteria::FIELD_UNLOCKED => 1,
            criteria::FIELD_UNLOCK_REASON => 'Sneaky',
        ]), null);

        $this->assertSame(['Contribution'], $this->names($pa));
    }

    public function test_unlock_with_capability_applies_changes_and_logs_reason(): void {
        global $DB;
        $pa = $this->create_activity(['Contribution']);
        $criterion = array_values(criteria::get_for_activity($pa->id))[0];
        $this->rate($pa);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();

        peerassessment_update_instance($this->form_data($pa, [[$criterion->id, 'Effort'], [0, 'Communication']], [
            criteria::FIELD_UNLOCKED => 1,
            criteria::FIELD_UNLOCK_REASON => 'Wording was unclear',
            'ratingscale' => 7,
        ]), null);

        $this->assertSame(['Effort', 'Communication'], $this->names($pa));
        // Even when unlocked, the Rating scale never changes.
        $this->assertEquals(5, $DB->get_field('peerassessment', 'ratingscale', ['id' => $pa->id]));
        $unlocked = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof criteria_unlocked));
        $this->assertCount(1, $unlocked);
        $this->assertSame('Wording was unclear', $unlocked[0]->other['reason']);
        $this->assertEquals(2, $unlocked[0]->other['ratings']);
        $updated = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof criterion_updated));
        $this->assertSame('Wording was unclear', $updated[0]->other['reason']);
    }

    public function test_unlocked_settings_without_ratings_need_no_unlock(): void {
        $pa = $this->create_activity(['Contribution']);
        $criterion = array_values(criteria::get_for_activity($pa->id))[0];
        $this->setUser($this->nonediting);

        peerassessment_update_instance($this->form_data($pa, [[$criterion->id, 'Effort']]), null);

        $this->assertSame(['Effort'], $this->names($pa));
    }

    public function test_validate_locked_changes(): void {
        $pa = $this->create_activity(['Contribution', 'Communication']);
        [$contribution, $communication] = array_values(criteria::get_for_activity($pa->id));
        $keepboth = (array) $this->form_data($pa, [[$contribution->id, 'Contribution'], [$communication->id, 'Communication']]);
        $dropone = (array) $this->form_data($pa, [[$contribution->id, 'Contribution']]);

        // No Ratings: nothing is locked.
        $this->assertSame([], criteria::validate_locked_changes($pa->id, 5, ['ratingscale' => 7] + $dropone));

        $this->rate($pa);

        // The scale can never change.
        $errors = criteria::validate_locked_changes($pa->id, 5, ['ratingscale' => 7] + $keepboth);
        $this->assertArrayHasKey('ratingscale', $errors);
        // Locked and not unlocked: Criteria changes are ignored, so not reported.
        $this->assertSame([], criteria::validate_locked_changes($pa->id, 5, $dropone));
        // Unlocked: a reason is required, and removing a rated Criterion must be confirmed.
        $errors = criteria::validate_locked_changes($pa->id, 5, [criteria::FIELD_UNLOCKED => 1] + $dropone);
        $this->assertArrayHasKey(criteria::FIELD_UNLOCK_REASON, $errors);
        $this->assertArrayHasKey(criteria::FIELD_CONFIRM_REMOVAL, $errors);
        $this->assertStringContainsString('Communication', $errors[criteria::FIELD_CONFIRM_REMOVAL]);
        $confirmed = [
            criteria::FIELD_UNLOCKED => 1,
            criteria::FIELD_UNLOCK_REASON => 'Mistake',
            criteria::FIELD_CONFIRM_REMOVAL => 1,
        ] + $dropone;
        $this->assertSame([], criteria::validate_locked_changes($pa->id, 5, $confirmed));
    }
}
