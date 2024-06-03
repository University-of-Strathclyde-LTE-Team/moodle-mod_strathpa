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

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

// Transaction.
$transaction = $DB->start_delegated_transaction();

// Create new course.
$folder             = "cad59d08db00e34d9ebb51a215f817c5"; // as found in: $CFG->dataroot . '/temp/backup/'
$categoryid         = 1; // e.g. 1 == Miscellaneous
$userdoingrestore   = 2; // e.g. 2 == admin
$courseid           = restore_dbops::create_new_course('AA', 'AA', $categoryid);

// Restore backup into course.
$controller = new restore_controller(
    $folder,
    $courseid,
    backup::INTERACTIVE_NO,
    backup::MODE_SAMESITE,
    $userdoingrestore,
    backup::TARGET_NEW_COURSE
);
$controller->execute_precheck();
$controller->execute_plan();

// Commit.
$transaction->allow_commit();
