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

$capabilities = [
    'mod/peerassessment:addinstance' => [
        'riskbitmask' => 0,
        'captype' => 'write',
        'contextlevel' => module::LEVEL,
        'archetypes' => [
                'manager' => CAP_ALLOW,
                'teacher' => CAP_ALLOW,
                ],
    ],
    'mod/peerassessment:usepeerassessment' => [
      'riskbitmask' => 0,
      'captype' => 'read',
      'contextlevel' => module::LEVEL,
      'archetypes' => [
      ],
    ],
    'mod/peerassessment:recordrating' => [
      'riskbitmask' => RISK_PERSONAL,
      'captype' => 'write',
      'contextlevel' => module::LEVEL,
      'archetypes' => [
        'student' => CAP_ALLOW,
      ],
    ],
    'mod/peerassessment:viewreport' => [
      'riskbitmask' => RISK_PERSONAL,
      'captype' => 'read',
      'contextlevel' => module::LEVEL,
      'archetypes' => [
          'manager' => CAP_ALLOW,
          'teacher' => CAP_ALLOW,
      ],
    ],
    // Unlock an activity's criteria after students have rated them (GitHub #8).
    'mod/peerassessment:unlockcriteria' => [
      'riskbitmask' => RISK_DATALOSS,
      'captype' => 'write',
      'contextlevel' => module::LEVEL,
      'archetypes' => [
          'manager' => CAP_ALLOW,
          'editingteacher' => CAP_ALLOW,
      ],
    ],
    'mod/peerassessment:deleteratings' => [
      'riskbitmask' => RISK_PERSONAL,
      'captype' => 'write',
      'contextlevel' => module::LEVEL,
      'archetypes' => [
          'manager' => CAP_ALLOW,
          'teacher' => CAP_ALLOW,
      ],
    ],
];
