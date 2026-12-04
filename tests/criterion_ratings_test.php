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
use backup;
use backup_controller;
use mod_peerassessment\exception\invalid_rating_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use restore_controller;
use stdClass;

/**
 * Tests for Ratings per Criterion, Submissions and the Self-rating setting (GitHub #6).
 *
 * @package    mod_peerassessment
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(peerassessment::class)]
#[CoversFunction('mod_peerassessment_upgrade_assign_rating_criteria')]
#[CoversFunction('mod_peerassessment_upgrade_remove_duplicate_ratings')]
final class criterion_ratings_test extends advanced_testcase {
    /** @var stdClass Course. */
    protected $course;

    /** @var stdClass Group. */
    protected $group;

    /** @var stdClass[] Group members, in creation order. */
    protected $members;

    /**
     * Create a course with one group of three students.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $this->group = $generator->create_group(['courseid' => $this->course->id]);
        $this->members = [];
        foreach (['a', 'b', 'c'] as $name) {
            $user = $generator->create_user(['username' => "student{$name}"]);
            $generator->enrol_user($user->id, $this->course->id, 'student');
            $generator->create_group_member(['groupid' => $this->group->id, 'userid' => $user->id]);
            $this->members[] = $user;
        }
    }

    /**
     * Create an activity in the course.
     *
     * @param array $record Extra settings.
     * @return stdClass
     */
    protected function create_activity(array $record = []): stdClass {
        global $DB;
        $pa = $this->getDataGenerator()->create_module('peerassessment', ['course' => $this->course->id] + $record);
        return $DB->get_record('peerassessment', ['id' => $pa->id], '*', MUST_EXIST);
    }

    /**
     * Build a complete Submission giving every Ratee the same value on every Criterion.
     *
     * @param peerassessment $pai
     * @param int|callable $value A value, or fn(int $rateeid, int $criterionid): int.
     * @return array [rateeid => [criterionid => value]]
     */
    protected function full_submission(peerassessment $pai, $value): array {
        $values = [];
        foreach (array_keys($pai->get_members()) as $rateeid) {
            foreach (array_keys($pai->get_criteria()) as $criterionid) {
                $values[$rateeid][$criterionid] = is_callable($value) ? $value($rateeid, $criterionid) : $value;
            }
        }
        return $values;
    }

    public function test_submit_saves_a_rating_per_ratee_and_criterion(): void {
        global $DB;
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        $pai = new peerassessment($pa, $this->group->id);
        $rater = $this->members[0];

        $pai->submit($rater->id, $this->full_submission($pai, 4), 'Good work');

        // 3 Ratees x 2 Criteria.
        $count = $DB->count_records('peerassessment_ratings', ['peerassessment' => $pa->id, 'ratedby' => $rater->id]);
        $this->assertEquals(6, $count);
        $given = $pai->get_myratings($rater->id);
        foreach ($this->members as $ratee) {
            $this->assertEqualsCanonicalizing(array_keys($pai->get_criteria()), array_keys($given[$ratee->id]));
        }
        $this->assertSame('Good work', $pai->get_comment($rater->id)->studentcomment);
    }

    public function test_resubmitting_updates_rather_than_duplicates(): void {
        global $DB;
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication'], 'canedit' => 1]);
        $rater = $this->members[0];
        $pai = new peerassessment($pa, $this->group->id);
        $pai->submit($rater->id, $this->full_submission($pai, 2), 'First');

        $pai = new peerassessment($pa, $this->group->id);
        $pai->submit($rater->id, $this->full_submission($pai, 5), 'Second');

        $ratings = $DB->get_records('peerassessment_ratings', ['peerassessment' => $pa->id, 'ratedby' => $rater->id]);
        $this->assertCount(6, $ratings);
        $this->assertEquals([5], array_values(array_unique(array_column($ratings, 'rating'))));
    }

    public function test_incomplete_submission_saves_nothing(): void {
        global $DB;
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        $pai = new peerassessment($pa, $this->group->id);
        $values = $this->full_submission($pai, 3);
        // Leave out one Rating.
        $firstratee = array_key_first($values);
        unset($values[$firstratee][array_key_first($values[$firstratee])]);

        try {
            $pai->submit($this->members[0]->id, $values, 'Comment');
            $this->fail('An incomplete Submission should be rejected');
        } catch (invalid_rating_exception $e) {
            $this->assertSame('incompletesubmission', $e->errorcode);
        }
        $this->assertEquals(0, $DB->count_records('peerassessment_ratings', ['peerassessment' => $pa->id]));
        $this->assertEquals(0, $DB->count_records('peerassessment_comments', ['peerassessment' => $pa->id]));
    }

    public function test_submission_rejects_another_activitys_criterion(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution']]);
        $other = $this->create_activity(['criteria' => ['Elsewhere']]);
        $pai = new peerassessment($pa, $this->group->id);
        $values = $this->full_submission($pai, 3);
        $values[$this->members[1]->id][array_key_first(criteria::get_for_activity($other->id))] = 3;

        $this->expectException(invalid_rating_exception::class);
        $pai->submit($this->members[0]->id, $values, 'Comment');
    }

    public function test_submission_rejects_values_off_the_scale(): void {
        $pa = $this->create_activity(['ratingscale' => 5]);
        $pai = new peerassessment($pa, $this->group->id);

        $this->expectException(invalid_rating_exception::class);
        $pai->submit($this->members[0]->id, $this->full_submission($pai, 6), 'Comment');
    }

    public function test_averages_per_criterion_and_overall(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        [$contribution, $communication] = array_keys(criteria::get_for_activity($pa->id));
        // Everyone gives 2 for Contribution and 4 for Communication.
        foreach ($this->members as $rater) {
            $pai = new peerassessment($pa, $this->group->id);
            $pai->submit($rater->id, $this->full_submission($pai, fn($r, $c) => $c == $contribution ? 2 : 4), '');
        }
        $pai = new peerassessment($pa, $this->group->id);
        $rateeid = $this->members[1]->id;

        $this->assertEquals(2, $pai->get_student_average_rating_received($rateeid, true, $contribution));
        $this->assertEquals(4, $pai->get_student_average_rating_received($rateeid, true, $communication));
        // The Overall result is the mean of the Criterion results.
        $this->assertEquals(3, $pai->get_student_average_rating_received($rateeid, true));
    }

    public function test_self_rating_setting_changes_grades(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerassessment/lib.php');
        $pa = $this->create_activity(['criteria' => ['Contribution']]);
        $self = $this->members[0];
        // The student rates themself 5; everyone else rates everyone 1.
        foreach ($this->members as $rater) {
            $pai = new peerassessment($pa, $this->group->id);
            $value = fn($rateeid) => ($rater->id == $self->id && $rateeid == $self->id) ? 5 : 1;
            $pai->submit($rater->id, $this->full_submission($pai, $value), '');
        }

        $pa->selfratingcounts = 1;
        $grades = peerassessment_get_user_grades($pa, $self->id);
        $this->assertEqualsWithDelta((5 + 1 + 1) / 3, $grades[$self->id]->rawgrade, 0.001);

        $pa->selfratingcounts = 0;
        $grades = peerassessment_get_user_grades($pa, $self->id);
        $this->assertEqualsWithDelta(1, $grades[$self->id]->rawgrade, 0.001);
    }

    public function test_extract_rating_values(): void {
        $r = peerassessment::extract_rating_values('rating_12|34|56');
        $this->assertSame([12, 34, 56], [$r->rater, $r->ratee, $r->criterion]);
        // Fields without a criterion, or not ratings at all, are ignored.
        $this->assertNull(peerassessment::extract_rating_values('rating_12|34'));
        $this->assertNull(peerassessment::extract_rating_values('rating_a|b|c'));
        $this->assertNull(peerassessment::extract_rating_values('comment'));
    }

    public function test_upgrade_assigns_criteria_and_removes_duplicates(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/peerassessment/db/upgradelib.php');
        $pa = $this->create_activity(['name' => 'Old activity']);
        $criterionid = array_key_first(criteria::get_for_activity($pa->id));
        $dbman = $DB->get_manager();
        // Old data had no criterion and could hold duplicates, so drop the unique index for this test.
        $table = new \xmldb_table('peerassessment_ratings');
        $fields = ['peerassessment', 'groupid', 'ratedby', 'userid', 'criterion'];
        $index = new \xmldb_index('one_rating', XMLDB_INDEX_UNIQUE, $fields);
        $dbman->drop_index($table, $index);

        $base = ['peerassessment' => $pa->id, 'groupid' => $this->group->id, 'ratedby' => $this->members[0]->id,
            'userid' => $this->members[1]->id, 'criterion' => 0];
        $DB->insert_record('peerassessment_ratings', (object) ($base + ['rating' => 1, 'timemodified' => 100]));
        $newest = $DB->insert_record('peerassessment_ratings', (object) ($base + ['rating' => 4, 'timemodified' => 300]));
        $DB->insert_record('peerassessment_ratings', (object) ($base + ['rating' => 2, 'timemodified' => 200]));
        $other = $DB->insert_record('peerassessment_ratings', (object) (['userid' => $this->members[2]->id] + $base
            + ['rating' => 3, 'timemodified' => 100]));

        mod_peerassessment_upgrade_assign_rating_criteria();
        $deleted = mod_peerassessment_upgrade_remove_duplicate_ratings();
        $dbman->add_index($table, $index);

        $this->assertEquals(2, $deleted);
        $remaining = $DB->get_records('peerassessment_ratings', ['peerassessment' => $pa->id], 'id');
        $this->assertEqualsCanonicalizing([$newest, $other], array_keys($remaining));
        $this->assertEquals([$criterionid], array_values(array_unique(array_column($remaining, 'criterion'))));
    }

    public function test_backup_and_restore_keeps_rating_criteria(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->setAdminUser();
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        $pai = new peerassessment($pa, $this->group->id);
        $pai->submit($this->members[0]->id, $this->full_submission($pai, fn($r, $c) => $c % 5 + 1), '');

        // Back up and restore the course, with user data, into a new course.
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $this->course->category);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newpa = $DB->get_record('peerassessment', ['course' => $newcourseid], '*', MUST_EXIST);
        $newcriteria = criteria::get_for_activity($newpa->id);
        $restored = $DB->get_records('peerassessment_ratings', ['peerassessment' => $newpa->id]);
        $this->assertCount(6, $restored);
        foreach ($restored as $rating) {
            $this->assertArrayHasKey($rating->criterion, $newcriteria);
        }
        // Each Criterion's ratings carried over with their values.
        $oldbyname = [];
        foreach ($DB->get_records('peerassessment_ratings', ['peerassessment' => $pa->id]) as $r) {
            $oldbyname[criteria::get_for_activity($pa->id)[$r->criterion]->name][] = (int) $r->rating;
        }
        $newbyname = [];
        foreach ($restored as $r) {
            $newbyname[$newcriteria[$r->criterion]->name][] = (int) $r->rating;
        }
        $this->assertEqualsCanonicalizing($oldbyname, $newbyname);
    }
}
