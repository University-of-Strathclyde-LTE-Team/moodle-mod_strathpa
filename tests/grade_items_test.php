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
use grade_item;
use mod_peerassessment\grades\gradeitems;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use stdClass;

/**
 * Tests for one grade item per Criterion (GitHub #7, docs/adr/0001).
 *
 * @package    mod_peerassessment
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(gradeitems::class)]
#[CoversFunction('peerassessment_grade_item_update')]
#[CoversFunction('peerassessment_update_grades')]
#[CoversFunction('peerassessment_get_results')]
final class grade_items_test extends advanced_testcase {
    /** @var stdClass Course. */
    protected $course;

    /** @var stdClass Group. */
    protected $group;

    /** @var stdClass[] Students in the group. */
    protected $students;

    /**
     * Course with one group of three students.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/peerassessment/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/gradelib.php');
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $this->group = $generator->create_group(['courseid' => $this->course->id]);
        $this->students = [];
        foreach ([1, 2, 3] as $i) {
            $student = $generator->create_and_enrol($this->course, 'student');
            $generator->create_group_member(['groupid' => $this->group->id, 'userid' => $student->id]);
            $this->students[] = $student;
        }
    }

    /**
     * Create an activity.
     *
     * @param array $settings
     * @return stdClass Activity record with cmid.
     */
    protected function create_activity(array $settings): stdClass {
        global $DB;
        $settings = ['course' => $this->course->id, 'ratingscale' => 5] + $settings;
        $pa = $this->getDataGenerator()->create_module('peerassessment', $settings);
        $record = $DB->get_record('peerassessment', ['id' => $pa->id], '*', MUST_EXIST);
        $record->cmid = $pa->cmid;
        return $record;
    }

    /**
     * Every student rates everyone 2 on the first Criterion and 4 on any other.
     *
     * @param stdClass $pa
     * @return void
     */
    protected function rate_all(stdClass $pa): void {
        $first = array_key_first(criteria::get_for_activity($pa->id));
        foreach ($this->students as $rater) {
            $pai = new peerassessment($pa, $this->group->id);
            $values = [];
            foreach (array_keys($pai->get_members()) as $rateeid) {
                foreach (array_keys($pai->get_criteria()) as $criterionid) {
                    $values[$rateeid][$criterionid] = $criterionid == $first ? 2 : 4;
                }
            }
            $pai->submit($rater->id, $values, '');
        }
    }

    /**
     * The activity's grade items, keyed by itemnumber.
     *
     * @param stdClass $pa
     * @return grade_item[]
     */
    protected function items(stdClass $pa): array {
        $items = grade_item::fetch_all(['itemtype' => 'mod', 'itemmodule' => 'peerassessment',
            'iteminstance' => $pa->id, 'courseid' => $this->course->id]) ?: [];
        $byitemnumber = [];
        foreach ($items as $item) {
            $byitemnumber[(int) $item->itemnumber] = $item;
        }
        ksort($byitemnumber);
        return $byitemnumber;
    }

    /**
     * A student's grade on each of the activity's items, keyed by itemnumber.
     *
     * @param stdClass $pa
     * @param int $userid
     * @return array
     */
    protected function grades(stdClass $pa, int $userid): array {
        $grades = [];
        foreach ($this->items($pa) as $itemnumber => $item) {
            $grade = $item->get_grade($userid, false);
            $grades[$itemnumber] = $grade->finalgrade === null ? null : (float) $grade->finalgrade;
        }
        return $grades;
    }

    /**
     * Settings form data for an activity, keeping its Criteria and applying changes.
     *
     * @param stdClass $pa
     * @param string[] $names Criterion names by current position; null keeps the existing name.
     * @param array $extra
     * @return stdClass
     */
    protected function form_data(stdClass $pa, array $names, array $extra = []): stdClass {
        $data = clone $pa;
        $data->instance = $pa->id;
        $data->coursemodule = $pa->cmid;
        $data->cmidnumber = '';
        $existing = array_values(criteria::get_for_activity($pa->id));
        foreach (array_values($names) as $i => $name) {
            $data->{criteria::FIELD_ID}[$i] = $existing[$i]->id ?? 0;
            $data->{criteria::FIELD_NAME}[$i] = $name;
            $data->{criteria::FIELD_DESCRIPTION}[$i] = ['text' => '', 'format' => FORMAT_HTML];
            $data->{criteria::FIELD_POSITION}[$i] = $i + 1;
        }
        foreach ($extra as $field => $value) {
            $data->$field = $value;
        }
        return $data;
    }

    public function test_mapping_covers_item_zero_only(): void {
        $component = 'mod_peerassessment';
        $this->assertSame([0 => ''], gradeitems::get_itemname_mapping_for_component());
        $this->assertSame('gradepass', gradeitems::get_field_name_for_itemnumber($component, 0, 'gradepass'));
        $this->assertSame('gradecat_criterion3', gradeitems::get_field_name_for_itemnumber($component, 3, 'gradecat'));
        // Core goes through the mapping without throwing for criterion items.
        $corename = \core_grades\component_gradeitems::get_field_name_for_itemnumber($component, 7, 'gradepass');
        $this->assertSame('gradepass_criterion7', $corename);
    }

    public function test_single_criterion_has_only_the_overall_item(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution']]);
        $this->rate_all($pa);

        $this->assertSame([0], array_keys($this->items($pa)));
        $this->assertEqualsWithDelta(2, $this->grades($pa, $this->students[0]->id)[0], 0.001);
    }

    public function test_several_criteria_have_an_item_each_plus_overall(): void {
        $pa = $this->create_activity(['name' => 'Group project PA', 'criteria' => ['Contribution', 'Communication']]);
        $this->rate_all($pa);

        $items = $this->items($pa);
        $this->assertSame([0, 1, 2], array_keys($items));
        $this->assertSame('Group project PA', $items[0]->itemname);
        $this->assertSame('Group project PA: Contribution', $items[1]->itemname);
        $this->assertSame('Group project PA: Communication', $items[2]->itemname);
        foreach ($items as $item) {
            $this->assertEquals(5, $item->grademax);
        }
        // Contribution 2, Communication 4, Overall the mean of the two.
        $this->assertEqualsWithDelta([0 => 3, 1 => 2, 2 => 4], $this->grades($pa, $this->students[1]->id), 0.001);
    }

    public function test_items_follow_criteria_changes(): void {
        $pa = $this->create_activity(['name' => 'PA', 'criteria' => ['Contribution', 'Communication']]);
        $category = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id]);
        $this->items($pa)[0]->set_parent($category->id);

        // Add a third Criterion: its new item starts in item 0's category.
        peerassessment_update_instance($this->form_data($pa, ['Contribution', 'Communication', 'Reliability']), null);
        $items = $this->items($pa);
        $this->assertSame([0, 1, 2, 3], array_keys($items));
        $this->assertEquals($category->id, $items[3]->categoryid);

        // Rename the activity and a Criterion, and remove Communication (itemnumber 2).
        $pa->name = 'Renamed PA';
        $data = $this->form_data($pa, ['Effort', 'Communication', 'Reliability']);
        unset($data->{criteria::FIELD_NAME}[1], $data->{criteria::FIELD_ID}[1]);
        peerassessment_update_instance($data, null);
        $items = $this->items($pa);
        $this->assertSame([0, 1, 3], array_keys($items));
        $this->assertSame('Renamed PA', $items[0]->itemname);
        $this->assertSame('Renamed PA: Effort', $items[1]->itemname);

        // Down to one Criterion: only the overall item remains.
        $data = $this->form_data($pa, ['Effort']);
        peerassessment_update_instance($data, null);
        $this->assertSame([0], array_keys($this->items($pa)));
    }

    public function test_scale_change_updates_every_item(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);

        peerassessment_update_instance($this->form_data($pa, ['Contribution', 'Communication'], ['ratingscale' => 7]), null);

        foreach ($this->items($pa) as $item) {
            $this->assertEquals(7, $item->grademax);
        }
    }

    public function test_core_settings_code_handles_criterion_items(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        $cm = get_coursemodule_from_id('peerassessment', $pa->cmid, 0, false, MUST_EXIST);

        // Both walk every grade item of the activity; without the mapping these throw for items 1 and 2.
        [, , , , $data] = get_moduleinfo_data($cm, $this->course);
        $data->modulename = 'peerassessment';
        $data->coursemodule = $cm->id;
        $data->instance = $pa->id;
        $data->cmidnumber = $cm->idnumber;
        edit_module_post_actions($data, $this->course);

        $this->assertSame([0, 1, 2], array_keys($this->items($pa)));
    }

    public function test_gradebook_can_combine_criterion_items(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        $this->rate_all($pa);
        $items = $this->items($pa);
        $items[1]->add_idnumber('contribution');
        $items[2]->add_idnumber('communication');

        // A teacher weights Communication three times as much as Contribution.
        $calculated = new grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual', 'itemname' => 'Weighted PA',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 5, 'grademin' => 0], false);
        $calculated->insert();
        $calculated->set_calculation('=([[contribution]] + 3 * [[communication]]) / 4');
        grade_regrade_final_grades($this->course->id);

        $grade = $calculated->get_grade($this->students[0]->id, false);
        $this->assertEqualsWithDelta((2 + 3 * 4) / 4, $grade->finalgrade, 0.001);
    }

    public function test_reset_clears_every_item(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution', 'Communication']]);
        $this->rate_all($pa);

        peerassessment_reset_gradebook($this->course->id);

        $this->assertSame([0 => null, 1 => null, 2 => null], $this->grades($pa, $this->students[0]->id));
    }

    public function test_regrading_keeps_the_activity_id_number(): void {
        $pa = $this->create_activity(['criteria' => ['Contribution'], 'idnumber' => 'PA1']);

        $this->rate_all($pa);

        $this->assertSame('PA1', $this->items($pa)[0]->idnumber);
    }
}
