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

namespace mod_peerassessment\output;

use core\context\module;
use core\output\renderer_base;
use mod_peerassessment\peerassessment;

/**
 * Template data for the student rating form and the "ratings given" table (GitHub #6).
 *
 * @package    mod_peerassessment
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rating_data {
    /**
     * Data for the rating form: one section per Criterion, each listing every Ratee with the scale choices.
     *
     * Existing ratings by the Rater are pre-selected so a permitted change starts from what they gave.
     *
     * @param peerassessment $painstance
     * @param int $raterid
     * @param module $context
     * @param renderer_base $output
     * @return array List of Criterion sections for the rateui template.
     */
    public static function rating_form(peerassessment $painstance, int $raterid, module $context, renderer_base $output): array {
        $given = $painstance->get_myratings($raterid);
        $scaleitems = $painstance->get_scale_items();
        $sections = [];
        foreach ($painstance->get_criteria() as $criterion) {
            $name = format_string($criterion->name, true, ['context' => $context]);
            $members = [];
            foreach ($painstance->get_members() as $member) {
                $current = $given[$member->id][$criterion->id]->rating ?? null;
                $options = [];
                foreach ($scaleitems as $item) {
                    $options[] = [
                        'rater' => $raterid,
                        'ratee' => $member->id,
                        'criterion' => $criterion->id,
                        'criterionname' => $name,
                        'rating' => $item->rating,
                        'name' => $item->name,
                        'checked' => $current !== null && (int) $current === (int) $item->rating,
                    ];
                }
                $members[] = [
                    'lastname' => $member->lastname,
                    'firstname' => $member->firstname,
                    'userpicture' => $output->user_picture($member),
                    'self' => $member->id == $raterid,
                    'options' => $options,
                ];
            }
            $sections[] = [
                'criterionid' => $criterion->id,
                'name' => $name,
                'description' => trim((string) $criterion->description) === '' ? '' :
                    format_text($criterion->description, $criterion->descriptionformat, ['context' => $context]),
                'members' => $members,
            ];
        }
        return $sections;
    }

    /**
     * Data for the table of ratings a Rater has given: one row per Ratee, one column per Criterion.
     *
     * @param peerassessment $painstance
     * @param int $raterid
     * @param renderer_base $output
     * @return array List of rows for the userratings template.
     */
    public static function given_ratings(peerassessment $painstance, int $raterid, renderer_base $output): array {
        $given = $painstance->get_myratings($raterid);
        $rows = [];
        foreach ($painstance->get_members() as $member) {
            $ratings = [];
            foreach (array_keys($painstance->get_criteria()) as $criterionid) {
                $value = $given[$member->id][$criterionid]->rating ?? null;
                $ratings[] = ['rating' => $painstance->format_rating($value)];
            }
            $rows[] = [
                'userid' => $member->id,
                'lastname' => $member->lastname,
                'firstname' => $member->firstname,
                'userpicture' => $output->user_picture($member),
                'ratings' => $ratings,
            ];
        }
        return $rows;
    }

    /**
     * Criterion column headings: each Criterion's Name and, if it has one, its formatted Description.
     *
     * @param peerassessment $painstance
     * @param module $context
     * @return array
     */
    public static function criteria_headings(peerassessment $painstance, module $context): array {
        $headings = [];
        foreach ($painstance->get_criteria() as $criterion) {
            $headings[] = [
                'name' => format_string($criterion->name, true, ['context' => $context]),
                'description' => trim((string) $criterion->description) === '' ? '' :
                    format_text($criterion->description, $criterion->descriptionformat, ['context' => $context]),
            ];
        }
        return $headings;
    }
}
