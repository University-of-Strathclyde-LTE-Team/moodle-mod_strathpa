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

use core\context\module;
use mod_peerassessment\export_form;
use mod_peerassessment\exporter;

require(__DIR__ . '/../../config.php');
$id = required_param('id', PARAM_INT);             // Course Module ID.

$cm = get_coursemodule_from_id('peerassessment', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$pa = $DB->get_record('peerassessment', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);

$context = module::instance($cm->id);
require_capability('mod/peerassessment:viewreport', $context, $USER);

/** @var array $tdata * @package mod_peerassessment
 * @package mod_peerassessment
 */
$tdata = [];

$PAGE->set_title($pa->name);
$PAGE->set_heading($course->fullname);

$groups = groups_get_activity_allowed_groups($cm);

$form = new export_form(
    new moodle_url('/mod/peerassessment/export.php', ['id' => $id]),
    $groups,
    $cm,
    []
);
// Handle data entry.
if ($form->is_cancelled()) {
    redirect('view.php?id=' . $id);
} else if (!$data = $form->get_data()) {
    $groupid = optional_param('groupid', false, PARAM_INT);
    if ($groupid == false && count($groups) > 0) {
        $groupid = groups_get_activity_group($cm);
        // Choose the "active" one.
        $group = array_values($groups)[0];
        $groupid = $group->id;
    }
    $PAGE->set_url('/mod/peerassessment/export.php', ['id' => $id, 'groupid' => $groupid]);
    echo $OUTPUT->header();
    $form->display();
    echo $OUTPUT->footer();
    exit();
}
$groups = [];
foreach ($data as $prop => $value) {
    $p = explode('_', (string) $prop);
    if ($p[0] === 'group' && $value == '1') {
        $groups[] = $p[1];
    }
}

$exporter = new exporter(
    $pa,
    $data->exporttype,
    $data->delimiter_name,
    ['comment'],
    ['comment'],
    $groups
);

$exporter->export();
exit();
