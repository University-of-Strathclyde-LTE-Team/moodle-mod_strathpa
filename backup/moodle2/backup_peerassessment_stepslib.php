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

/**
 *
 * @package mod_peerassessment
 */

class backup_peerassessment_activity_structure_step extends backup_activity_structure_step {
    protected function define_structure() {

        $userinfo = $this->get_setting_value('userinfo');
        // Define each element separated
        $pa = new backup_nested_element('peerassessment', ['id'], [
                'name', 'intro', 'introformat', 'timeavailable', 'timedue',
                'canedit', 'lowerbound', 'upperbound',
                'timemodified', 'frequency', 'ratingscale',
                'completionrating',
                'grade',
                'lastcriterionitemnumber',
                'selfratingcounts',
        ]);

        $criteria = new backup_nested_element('criteria');
        $criterion = new backup_nested_element('criterion', ['id'], [
                'name',
                'description',
                'descriptionformat',
                'itemnumber',
                'sortorder',
                'timecreated',
                'timemodified',
        ]);

        $ratings = new backup_nested_element('ratings');

        $rating = new backup_nested_element('rating', ['id'], [
                'userid',
                'rating',
                'timemodified',
                'ratedby',
                'groupid',
                'criterion',
        ]);

        $comments = new backup_nested_element('comments');
        $comment = new backup_nested_element('comment', ['id'], [
            'userid',
            'timemodified',
            'timecreated',
            'studentcomment',
        ]);
        // Build the tree
        $pa->add_child($criteria);
        $criteria->add_child($criterion);
        $pa->add_child($ratings);
        $ratings->add_child($rating);
        $pa->add_child($comments);    // TODO Comments should really belong to Ratings, but we haven't changed that in the code yet.
        $comments->add_child($comment);

        // Define sources
        $pa->set_source_table('peerassessment', ['id' => backup::VAR_ACTIVITYID]);
        // Criteria are activity configuration, so they are backed up with or without user data.
        $criterion->set_source_table('peerassessment_criteria', ['peerassessment' => backup::VAR_PARENTID], 'sortorder ASC');
        // $pa->annotate_ids('scale', 'pagrade');
        if ($userinfo) {
            $rating->set_source_table('peerassessment_ratings', ['peerassessment' => backup::VAR_PARENTID]);
            $comments->set_source_table('peerassessment_comments', ['peerassessment' => backup::VAR_PARENTID]);
        }
        // Define id annotations
        $rating->annotate_ids('user', 'userid');
        $rating->annotate_ids('user', 'ratedby');
        $rating->annotate_ids('group', 'groupid');

        $comment->annotate_ids('user', 'userid');

        // Define file annotations

        // Return the root element (choice), wrapped into standard activity structure
        return $this->prepare_activity_structure($pa);
    }
}
