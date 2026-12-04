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
 * mod_peerassessment peer assessment data generator
 * @package mod_peerassessment
 */
defined('MOODLE_INTERNAL') || die();

class mod_peerassessment_generator extends testing_module_generator {
    public function reset() {
        parent::reset();
    }

    public function create_instance($record = null, ?array $options = null) {
        $paconfig = get_config("mod_peerassessment");
        $record = (object)(array)$record;
        $defaultsettings = [
            'ratingscale' => 5,
            'grade' => 100,
            'lowerbound' => 2.5,
                'upperbound' => 4.5,
                'groupmode' => 1,
        ];
        // Allow Behat to give criteria as a comma-separated list of names.
        if (isset($record->criteria) && is_string($record->criteria)) {
            $record->criteria = array_map('trim', explode(',', $record->criteria));
        }
        foreach ($defaultsettings as $name => $value) {
            if (!isset($record->{$name})) {
                $record->{$name} = $value;
            }
        }
        return parent::create_instance($record, (array)$options);
    }
}
