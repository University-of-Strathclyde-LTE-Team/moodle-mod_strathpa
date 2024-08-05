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

/**
 * Unit tests for the Mod Peer Assessment Generator
 * @author Michael Hughes
 * @category phpunit
 * @copyright 2016 Michael Hughes
 * @group mod_peerassessment
 * @package mod_peerassessment
 */
class generator_test extends advanced_testcase {
    /**
     * Test the Generator.
     */
    public function test_generator() {
        global $DB;
        $this->resetAfterTest();

        $this->assertEquals(0, $DB->count_records('peerassessment'));

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_peerassessment');
        $this->assertInstanceOf('mod_peerassessment_generator', $generator);
        $this->assertEquals('peerassessment', $generator->get_modulename());
    }

    /**
     * Test the Generator create instance method.
     */
    public function test_create_instance() {
        global $DB;
        $this->resetAfterTest();

        $this->assertEquals(0, $DB->count_records('peerassessment'));
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();

        $this->assertFalse($DB->record_exists('lesson', ['course' => $course->id]));

        $this->getDataGenerator()->create_module('peerassessment', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('peerassessment', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('peerassessment', ['course' => $course->id]);
        $pa = $this->getDataGenerator()->create_module('peerassessment', ['course' => $course->id]);
        $this->assertEquals(4, $DB->count_records('peerassessment'));

        $cm = get_coursemodule_from_instance('peerassessment', $pa->id);
        $this->assertEquals($pa->id, $cm->instance);
        $this->assertEquals('peerassessment', $cm->modname);
        $this->assertEquals($course->id, $cm->course);

        $context = module::instance($cm->id);
        $this->assertEquals($pa->cmid, $context->instanceid);
    }
}
