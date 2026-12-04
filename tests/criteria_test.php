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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

/**
 * Tests for the Criteria of a peer assessment activity (GitHub #5).
 *
 * @package    mod_peerassessment
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(criteria::class)]
final class criteria_test extends advanced_testcase {
    /**
     * Create a course and a peer assessment activity in it.
     *
     * @param array $record Extra activity settings.
     * @return stdClass Activity record.
     */
    protected function create_activity(array $record = []): stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->create_module('peerassessment', ['course' => $course->id] + $record);
    }

    /**
     * Build a Criterion as {@see criteria::save()} expects it.
     *
     * @param string $name
     * @param int $id 0 for a new Criterion.
     * @return stdClass
     */
    protected function criterion(string $name, int $id = 0): stdClass {
        return (object) ['id' => $id, 'name' => $name, 'description' => '', 'descriptionformat' => FORMAT_HTML];
    }

    public function test_new_activity_gets_default_criterion_named_after_activity(): void {
        $this->resetAfterTest();
        $pa = $this->create_activity(['name' => 'Group project PA']);

        $criteria = array_values(criteria::get_for_activity($pa->id));

        $this->assertCount(1, $criteria);
        $this->assertSame('Group project PA', $criteria[0]->name);
        $this->assertEquals(1, $criteria[0]->itemnumber);
        $this->assertEquals(0, $criteria[0]->sortorder);
    }

    public function test_new_activity_with_criteria_list(): void {
        $this->resetAfterTest();
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);

        $criteria = array_values(criteria::get_for_activity($pa->id));

        $this->assertSame(['Contribution', 'Communication'], array_column($criteria, 'name'));
        $this->assertEquals([1, 2], array_column($criteria, 'itemnumber'));
    }

    public function test_save_updates_adds_reorders_and_deletes(): void {
        $this->resetAfterTest();
        $pa = $this->create_activity(['criteria' => ['A', 'B', 'C']]);
        [$a, $b, $c] = array_values(criteria::get_for_activity($pa->id));

        // Rename A, move C to the front, drop B, add D.
        criteria::save($pa->id, [
            $this->criterion('C', $c->id),
            $this->criterion('A renamed', $a->id),
            $this->criterion('D'),
        ]);

        $criteria = array_values(criteria::get_for_activity($pa->id));
        $this->assertSame(['C', 'A renamed', 'D'], array_column($criteria, 'name'));
        $this->assertEquals([$c->id, $a->id], [$criteria[0]->id, $criteria[1]->id]);
        // Itemnumbers stay with their Criterion; the new one gets the next unused number.
        $this->assertEquals([3, 1, 4], array_column($criteria, 'itemnumber'));
    }

    public function test_itemnumbers_are_never_reused(): void {
        global $DB;
        $this->resetAfterTest();
        $pa = $this->create_activity(['criteria' => ['A', 'B']]);
        [$a, $b] = array_values(criteria::get_for_activity($pa->id));

        // Delete B (itemnumber 2), then add a new Criterion.
        criteria::save($pa->id, [$this->criterion('A', $a->id)]);
        criteria::save($pa->id, [$this->criterion('A', $a->id), $this->criterion('E')]);

        $criteria = array_values(criteria::get_for_activity($pa->id));
        $this->assertEquals([1, 3], array_column($criteria, 'itemnumber'));
        $this->assertEquals(3, $DB->get_field('peerassessment', 'lastcriterionitemnumber', ['id' => $pa->id]));
    }

    public function test_itemnumbers_stop_before_outcomes(): void {
        global $DB;
        $this->resetAfterTest();
        $pa = $this->create_activity();
        $DB->set_field('peerassessment', 'lastcriterionitemnumber', criteria::MAX_ITEMNUMBER, ['id' => $pa->id]);
        $existing = array_values(criteria::get_for_activity($pa->id));

        $this->expectException(\moodle_exception::class);
        criteria::save($pa->id, [$this->criterion($existing[0]->name, $existing[0]->id), $this->criterion('Too many')]);
    }

    public function test_delete_instance_removes_criteria(): void {
        global $DB;
        $this->resetAfterTest();
        $pa = $this->create_activity(['criteria' => ['A', 'B']]);

        course_delete_module($pa->cmid);

        $this->assertFalse($DB->record_exists(criteria::TABLE, ['peerassessment' => $pa->id]));
    }

    public function test_from_form_data_orders_by_position_and_skips_deleted_rows(): void {
        // Row 1 was deleted with its delete button, so it is absent from the submitted data.
        $data = (object) [
            criteria::FIELD_ID => [0 => 11, 2 => 12, 3 => 0],
            criteria::FIELD_NAME => [0 => ' First ', 2 => 'Second', 3 => 'Third'],
            criteria::FIELD_DESCRIPTION => [
                0 => ['text' => '<p>One</p>', 'format' => FORMAT_HTML],
                2 => ['text' => '', 'format' => FORMAT_HTML],
                3 => ['text' => 'Three', 'format' => FORMAT_PLAIN],
            ],
            criteria::FIELD_POSITION => [0 => 2, 2 => 1, 3 => 2],
        ];

        $criteria = criteria::from_form_data($data);

        $this->assertSame(['Second', 'First', 'Third'], array_column($criteria, 'name'));
        $this->assertSame([2, 0, 3], array_column($criteria, 'formindex'));
        $this->assertSame([12, 11, 0], array_column($criteria, 'id'));
        $this->assertSame('<p>One</p>', $criteria[1]->description);
        $this->assertEquals(FORMAT_PLAIN, $criteria[2]->descriptionformat);
    }

    public function test_to_form_data_round_trips(): void {
        $this->resetAfterTest();
        $pa = $this->create_activity(['criteria' => ['A', 'B']]);
        $records = criteria::get_for_activity($pa->id);

        $defaults = criteria::to_form_data($records);
        $data = new stdClass();
        foreach ($defaults as $element => $value) {
            preg_match('/^(\w+)\[(\d+)\]$/', $element, $m);
            $data->{$m[1]}[(int) $m[2]] = $value;
        }
        $criteria = criteria::from_form_data($data);

        $this->assertSame(['A', 'B'], array_column($criteria, 'name'));
        $this->assertEquals(array_keys($records), array_column($criteria, 'id'));
    }

    /**
     * Validation cases.
     *
     * @return array
     */
    public static function validate_provider(): array {
        return [
            'valid' => [['Contribution', 'Communication'], []],
            'none' => [[], [criteria::FIELD_ADD]],
            'empty name' => [['Contribution', ''], [criteria::FIELD_NAME . '[1]']],
            'duplicate ignoring case' => [['Contribution', 'contribution'], [criteria::FIELD_NAME . '[1]']],
            'too long' => [[str_repeat('x', criteria::MAX_NAME_LENGTH + 1)], [criteria::FIELD_NAME . '[0]']],
            'too many' => [array_map(fn($i) => "C$i", range(1, criteria::MAX_CRITERIA + 1)), [criteria::FIELD_ADD]],
        ];
    }

    /**
     * Validation reports errors against the right form elements.
     *
     * @param string[] $names
     * @param string[] $expectederrors Element names expected to have errors.
     */
    #[DataProvider('validate_provider')]
    public function test_validate(array $names, array $expectederrors): void {
        $criteria = [];
        foreach ($names as $index => $name) {
            $criteria[] = (object) ['formindex' => $index, 'id' => 0, 'name' => $name];
        }

        $errors = criteria::validate($criteria);

        $this->assertEqualsCanonicalizing($expectederrors, array_keys($errors));
    }

    public function test_upgrade_creates_default_criterion_for_existing_activities(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/peerassessment/db/upgradelib.php');
        $this->resetAfterTest();
        $old = $this->create_activity(['name' => 'Old activity']);
        $new = $this->create_activity(['criteria' => ['Kept']]);
        // Make $old look like an activity from before Criteria existed.
        $DB->delete_records(criteria::TABLE, ['peerassessment' => $old->id]);
        $DB->set_field('peerassessment', 'lastcriterionitemnumber', 0, ['id' => $old->id]);

        mod_peerassessment_upgrade_create_default_criteria();

        $oldcriteria = array_values(criteria::get_for_activity($old->id));
        $this->assertCount(1, $oldcriteria);
        $this->assertSame('Old activity', $oldcriteria[0]->name);
        $this->assertEquals(1, $oldcriteria[0]->itemnumber);
        $this->assertEquals(1, $DB->get_field('peerassessment', 'lastcriterionitemnumber', ['id' => $old->id]));
        // Activities that already have Criteria are left alone.
        $this->assertSame(['Kept'], array_column(criteria::get_for_activity($new->id), 'name'));
    }

    public function test_backup_and_restore_keeps_criteria_and_itemnumbers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $pa = $this->create_activity(['criteria' => ['A', 'B', 'C']]);
        [$a, $b, $c] = array_values(criteria::get_for_activity($pa->id));
        criteria::save($pa->id, [$this->criterion('C', $c->id), $this->criterion('A', $a->id)]);

        $course = get_course($pa->course);
        $cm = get_coursemodule_from_id('peerassessment', $pa->cmid);
        $newcm = duplicate_module($course, $cm);

        $restored = array_values(criteria::get_for_activity($newcm->instance));
        $this->assertSame(['C', 'A'], array_column($restored, 'name'));
        $this->assertEquals([3, 1], array_column($restored, 'itemnumber'));
        $this->assertEquals(3, $DB->get_field('peerassessment', 'lastcriterionitemnumber', ['id' => $newcm->instance]));
    }
}
