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

use core\context\course;
use core\context\module;
use core\context\system;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_peerassessment\peerassessment;
use mod_peerassessment\privacy\provider;

// namespace mod_peerassessment\tests;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/peerassessment/lib.php');

/**
 * Class mod_peerassessment_provider_testcase
 * @package mod_peerassessment
 */
class provider_test extends provider_testcase {
    public $testCourse;
    public $testGroups;
    public $testUsers;
    /**
     * @var \stdClass
     */
    public $emptyGroup;
    public $testPa;
    public $testPa2;
    protected $testcourse;
    protected $testusers;
    protected $testgroups;
    protected $emptygroup;
    protected $testpa;
    protected $testpa2;

    /**
     * Number of Database tables expected
     */
    public const DBTABLECOUNT = 2;

    /**
     * SetUp test baseline
     *
     * We have:
     *  * 1 course
     *  * 10 users in the course
     *  * 2 groups, each containing 5 members
     *
     * {@inheritDoc}
     * @see PHPUnit_Framework_TestCase::setUp()
     */
    protected function setUp(): void {
        $this->testCourse = $this->getDataGenerator()->create_course();
        $this->testGroups = [];
        for ($i = 0; $i < 2; $i++) {
            $this->testGroups[] = $this->getDataGenerator()->create_group(['courseid' => $this->testCourse->id]);
        }
        $this->testUsers = [];
        $memberlimit = 5;
        $mcount = 0;
        $gindex = 0;
        $group = $this->testGroups[$gindex];
        for ($i = 0; $i < 10; $i++) {
            $u = $this->getDataGenerator()->create_user();
            $this->testUsers[] = $u;
            $this->getDataGenerator()->enrol_user($u->id, $this->testCourse->id);
            if ($mcount < $memberlimit) {
                $result = $this->getDataGenerator()->create_group_member([
                    'userid' => $u->id,
                    'groupid' => $group->id,
                ]);
                $this->assertTrue($result, 'Failed to create group member');
                $mcount++;
            } else {
                $mcount = 1;
                $gindex++;
                $group = $this->testGroups[$gindex];
                $result = $this->getDataGenerator()->create_group_member([
                    'userid' => $u->id,
                    'groupid' => $group->id,
                ]);
                $this->assertTrue($result, 'Failed to create group member');
            }
        }
        $this->assertEquals(10, count($this->testUsers), 'There should be 10 test users');
        $this->assertEquals(2, count($this->testGroups), 'There should be 2 test groups');
        foreach ($this->testGroups as $g) {
            $gms = groups_get_members($g->id);
            $this->assertEquals(5, count($gms), 'There should be 5 members in each group:' . $g->id . $g->name);
        }

        $this->emptyGroup = $this->getDataGenerator()->create_group(['courseid' => $this->testCourse->id]);
        $this->testGroups[] = $this->emptyGroup;
        $this->assertEquals(3, count($this->testGroups), 'There should be 3 test groups (1 with no members).');

        $this->testPa = $this->getDataGenerator()->create_module('peerassessment', ['course' => $this->testCourse->id, 'groupmode' => SEPARATEGROUPS]);
        $this->testPa2 = $this->getDataGenerator()->create_module('peerassessment', ['course' => $this->testCourse->id, 'groupmode' => SEPARATEGROUPS]);
        $this->generate_ratings($this->testPa->id, 5, 0);
        $this->generate_ratings($this->testPa2->id, 5, 0, true);    // We comment on the second
    }

    /**
     * @group contexts
     */
    public function test_get_contexts_for_userid() {
        $this->resetAfterTest();
        /*
         * There should be one peerassessment context for any user
         * we select
         */
        $activitycontext = module::instance($this->testPa->cmid);
        $testuser = $this->testUsers[0];
        $contextdata = provider::get_contexts_for_userid($testuser->id);
        $this->assertEquals(2, $contextdata->count());
        $foundmatching = false;
        foreach ($contextdata as $ctx) {
            if ($ctx->id == $activitycontext->id) {
                $foundmatching = true;
                continue;
            }
        }
        $this->assertTrue($foundmatching);
    }

    /**
     * We test the user export with the 1st member of group[0]
     * @throws dml_exception
     * @group export_user_data
     */
    public function test_export_user_data() {
        $this->resetAfterTest();

        $pai = new peerassessment($this->testPa->id, $this->testGroups[0]->id);
        $testuser = array_values($pai->get_members())[0];

        $activitycontext = module::instance($this->testPa->cmid);
        $ac2 = module::instance($this->testPa2->cmid);
        $contexts = [
            $activitycontext->id => $activitycontext,
            $ac2->id => $ac2,
        ];
        $contextlist = new approved_contextlist(
            $testuser,
            'mod_peerassessment',
            array_keys($contexts)
        );
        // provider::export_user_data($contextlist);

        // This calls the provider::export_user_data() function.
        $this->export_all_data_for_user($testuser->id, 'mod_peerassessment');

        $writer = writer::with_context(system::instance());
        $this->assertTrue($writer->has_any_data_in_any_context());

        /* 1st should have ratings but no comment */
        $writer = writer::with_context($activitycontext);
        $this->assertTrue($writer->has_any_data());
        $hasrating = !empty($writer->get_data(['ratings']));
        $hascomment = is_object($writer->get_data(['comments'])) || !empty($writer->get_data(['comments']));
        $this->assertTrue($hasrating);
        $this->assertFalse($hascomment);

        /* 2nd should have rating and comment */
        $writer = writer::with_context($ac2);
        $this->assertTrue($writer->has_any_data());
        $hasrating = !empty($writer->get_data(['ratings']));
        $hascomment = is_object($writer->get_data(['comments'])) || !empty($writer->get_data(['comments']));
        $comment = $writer->get_data(['comments'])->comment;

        $this->assertTrue($hasrating);
        $this->assertTrue($hascomment);
        $this->assertEquals("Comment " . $testuser->id, $comment); // Check comment matches user id.
    }

    /**
     * @group deleteall
     */
    public function test_delete_data_for_all_users_in_context() {
        global $DB;
        $this->resetAfterTest();
        $modulecontext1 = module::instance($this->testPa->cmid);
        $modulecontext2 = module::instance($this->testPa2->cmid);
        $numpas = $DB->count_records('peerassessment', [
            'course' => $this->testCourse->id,
        ]);
        $this->assertEquals(2, $numpas);
        [$insql, $params] = $DB->get_in_or_equal([
            $this->testPa->id,
            $this->testPa2->id,
        ]);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        // 5 users x 5 ratings x 2 activities
        $this->assertEquals(50, $numratings);
        provider::delete_data_for_all_users_in_context($modulecontext1);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        $this->assertEquals(25, $numratings);
        provider::delete_data_for_all_users_in_context($modulecontext2);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        $this->assertEquals(0, $numratings);
    }

    /**
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     * @group delete_data_for_user
     */
    public function test_delete_data_for_user() {
        global $DB;
        $this->resetAfterTest();
        $modulecontext1 = module::instance($this->testPa->cmid);
        $modulecontext2 = module::instance($this->testPa2->cmid);
        $numpas = $DB->count_records('peerassessment', [
            'course' => $this->testCourse->id,
        ]);
        $this->assertEquals(2, $numpas);
        [$insql, $params] = $DB->get_in_or_equal([
            $this->testPa->id,
            $this->testPa2->id,
        ]);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        $this->assertEquals(50, $numratings);
        /* we'll take 1 user from testPa and expire 1 activity instance
         * 50 ratings - 1users ratings (5 ratings) == 45!
         */
        $pai = new peerassessment($this->testPa->id, $this->testGroups[0]->id);
        $testuser = array_values($pai->get_members())[0];

        $contextlist = new approved_contextlist($testuser, 'mod_peerassessment', [
            $modulecontext1->id,
        ]);

        provider::delete_data_for_user($contextlist);

        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        $this->assertEquals(45, $numratings);
    }

    /**
     * This is like the test_delete_for_data_user() function
     * but passes in all the contexts for peer assessments.
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function test_delete_data_for_user2() {
        global $DB;
        $this->resetAfterTest();
        $modulecontext1 = module::instance($this->testPa->cmid);
        $modulecontext2 = module::instance($this->testPa2->cmid);
        $numpas = $DB->count_records('peerassessment', [
            'course' => $this->testCourse->id,
        ]);
        $this->assertEquals(2, $numpas);
        [$insql, $params] = $DB->get_in_or_equal([
            $this->testPa->id,
            $this->testPa2->id,
        ]);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        $this->assertEquals(50, $numratings);
        /* we'll take 1 user from testPa and expire all the PA modules.
         * This is closer the effect when the user has been expired.
         * 2 ratings by 1 user = 10 ratings
         * -> 50 - 10 = 40 ratings expected.
         */
        $pai = new peerassessment($this->testPa->id, $this->testGroups[0]->id);
        $testuser = array_values($pai->get_members())[0];

        $contextlist = new approved_contextlist($testuser, 'mod_peerassessment', [
            $modulecontext1->id,
            $modulecontext2->id,
        ]);

        provider::delete_data_for_user($contextlist);

        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );
        $this->assertEquals(40, $numratings);
    }

    /**
     * This checks provider behaviour if a non PA context is passed in
     * @group invalid_contexts
     */
    public function test_non_pa_context1() {
        global $DB;
        $this->resetAfterTest();
        $numpas = $DB->count_records('peerassessment', []);
        [$insql, $params] = $DB->get_in_or_equal([
            $this->testPa->id,
            $this->testPa2->id,
        ]);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );

        $c = system::instance();

        $this->assertEquals(2, $numpas);
        $this->assertEquals(50, $numratings);

        provider::delete_data_for_all_users_in_context($c);

        $this->assertEquals(2, $numpas);
        $this->assertEquals(50, $numratings);
    }

    /**
     * This checks provider behaviour if a non PA context is passed in
     * @group invalid_contexts
     */
    public function test_non_pa_context2() {
        global $DB;
        $this->resetAfterTest();
        $numpas = $DB->count_records('peerassessment', []);
        [$insql, $params] = $DB->get_in_or_equal([
            $this->testPa->id,
            $this->testPa2->id,
        ]);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );

        $c = course::instance($this->testCourse->id);
        $this->assertEquals(2, $numpas);
        $this->assertEquals(50, $numratings);

        provider::delete_data_for_all_users_in_context($c);

        $this->assertEquals(2, $numpas);
        $this->assertEquals(50, $numratings);
    }
    /**
     * This checks provider behaviour if a non PA context is passed in
     * @group invalid_contexts
     */
    public function test_non_pa_context3() {
        global $DB;
        $this->resetAfterTest();
        $numpas = $DB->count_records('peerassessment', []);
        [$insql, $params] = $DB->get_in_or_equal([
            $this->testPa->id,
            $this->testPa2->id,
        ]);
        $numratings = $DB->count_records_select(
            'peerassessment_ratings',
            "peerassessment {$insql}",
            $params
        );

        $c = course::instance($this->testCourse->id);
        $this->assertEquals(2, $numpas);
        $this->assertEquals(50, $numratings);

        $pai = new peerassessment($this->testPa->id, $this->testGroups[0]->id);
        $testuser = array_values($pai->get_members())[0];

        $contextlist = new approved_contextlist($testuser, 'mod_peerassessment', [
            system::instance()->id,
            $c->id,
        ]);
        provider::delete_data_for_user($contextlist);

        $this->assertEquals(2, $numpas);
        $this->assertEquals(50, $numratings);
    }
    /**
     * Configure activity with a specifed rating
     *
     * @param int $rating Value that each student will rate each other student.
     */
    private function generate_ratings($paid, $rating, $testgroup = 0, $comment = false) {
        // Generate some ratings
        global $DB;
        $instance = $DB->get_record('peerassessment', ['id' => $paid]);
        $group = $this->testGroups[$testgroup];
        $pai = new peerassessment($instance, $group->id);
        // For first group everyone rates everyone "1"
        foreach ($pai->get_members() as $mid => $member1) {
            foreach ($pai->get_members() as $mid2 => $member2) {
                $pai->rate($mid2, $rating, $mid);
            }
        }

        $pai->save_ratings();
        if ($comment) {
            $pai = new peerassessment($instance, $group->id);
            $cuser = array_values($pai->get_members())[0];
            $pai->comment($cuser->id, "Comment {$cuser->id}");
            $pai->save_ratings();
        }

        foreach ($pai->get_members() as $mid => $member1) {
            $this->assertEquals($rating, $pai->get_student_average_rating_received($mid), "Calculated Average Rating Received incorrect");
            $this->assertEquals($rating, $pai->get_student_average_rating_given($mid), "Calculated Average Rating Given incorrect");
        }
    }
}
