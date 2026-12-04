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

class restore_peerassessment_activity_structure_step extends restore_activity_structure_step {
    protected function define_structure() {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');
        $paths[] = new restore_path_element('peerassessment', '/activity/peerassessment');
        $paths[] = new restore_path_element('peerassessment_criterion', '/activity/peerassessment/criteria/criterion');
        if ($userinfo) {
            $paths[] = new restore_path_element('peerassessment_rating', '/activity/peerassessment/ratings/rating');
            $paths[] = new restore_path_element('peerassessment_comment', '/activity/peerassessment/comments/comment');
        }

        return $this->prepare_activity_structure($paths);
    }

    protected function process_peerassessment($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->course = $this->get_courseid();

        // TODO Shift the cut off dates
        // timeavailable
        if ($data->timeavailable > 0) {
            $data->timeavailable = $this->apply_date_offset($data->timeavailable);
        }
        // timedue fields.
        if ($data->timedue > 0) {
            $data->timedue = $this->apply_date_offset($data->timedue);
        }
        if ($data->ratingscale < 0) {
            $data->ratingscale = - ($this->get_mappingid('scale', abs($data->ratingscale)));
        }

        $newitemid = $DB->insert_record('peerassessment', $data);
        $this->apply_activity_instance($newitemid);
    }

    /** @var bool Whether any restored rating had no criterion (pre-GitHub #6 backup). */
    protected $ratingswithoutcriterion = false;

    /**
     * Restore a Criterion, keeping its grade itemnumber.
     *
     * @param array $data
     * @return void
     */
    protected function process_peerassessment_criterion($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->peerassessment = $this->get_new_parentid('peerassessment');
        $newitemid = $DB->insert_record('peerassessment_criteria', $data);
        $this->set_mapping('peerassessment_criterion', $oldid, $newitemid);
    }

    protected function process_peerassessment_rating($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->peerassessment = $this->get_new_parentid('peerassessment');
        if ($data->userid > 0) {
            $data->userid = $this->get_mappingid('user', $data->userid);
        }
        if ($data->ratedby > 0) {
            $data->ratedby = $this->get_mappingid('user', $data->ratedby);
        }
        if ($data->groupid > 0) {
            $data->groupid = $this->get_mappingid('group', $data->groupid);
        }
        if (!empty($data->criterion)) {
            $data->criterion = $this->get_mappingid('peerassessment_criterion', $data->criterion);
        } else {
            // Backups made before ratings had criteria: these belong to the activity's single criterion.
            $this->ratingswithoutcriterion = true;
            $data->criterion = 0;
        }

        // $data->timemodified = $this->apply_date_offset($data->modified)    // TODO concerns about changing this!
        $newitemid = $DB->insert_record('peerassessment_ratings', $data);
        $this->set_mapping('peerassessment_rating', $oldid, $newitemid);
    }

    protected function process_peerassessment_comment($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->peerassessment = $this->get_new_parentid('peerassessment');
        if ($data->userid > 0) {
            $data->userid = $this->get_mappingid('user', $data->userid);
        }
        // $data->timemodified = $this->apply_date_offset($data->modified)    // TODO concerns about changing this!
        $newitemid = $DB->insert_record('peerassessment_comments', $data);
        $this->set_mapping('peerassessment_rating', $oldid, $newitemid);
    }
    protected function after_execute() {
        global $DB;

        // Backups made before Criteria existed (GitHub #5) restore with the default Criterion.
        $paid = $this->get_new_parentid('peerassessment');
        $pa = $DB->get_record('peerassessment', ['id' => $paid], 'id, name, lastcriterionitemnumber', MUST_EXIST);
        \mod_peerassessment\criteria::ensure_default($pa);

        // Ratings from backups made before ratings had criteria (GitHub #6) belong to the first criterion.
        if ($this->ratingswithoutcriterion) {
            $first = $DB->get_records('peerassessment_criteria', ['peerassessment' => $paid], 'sortorder ASC, id ASC', 'id', 0, 1);
            $DB->set_field('peerassessment_ratings', 'criterion', reset($first)->id, ['peerassessment' => $paid, 'criterion' => 0]);
        }

        // Make sure new Criteria never reuse a restored Criterion's itemnumber.
        $maxitemnumber = (int) $DB->get_field('peerassessment_criteria', 'MAX(itemnumber)', ['peerassessment' => $paid]);
        if ($maxitemnumber > $pa->lastcriterionitemnumber) {
            $DB->set_field('peerassessment', 'lastcriterionitemnumber', $maxitemnumber, ['id' => $paid]);
        }
    }
}
