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

function xmldb_peerassessment_upgrade($oldversion = 0) {
    global $CFG, $THEME, $DB;
    $dbman = $DB->get_manager();
    $result = true;
    /*
    if ($result && $oldversion < 2010091407) {

    /// Define field lowerbound to be added to peerassessment
        $table = new xmldb_table('peerassessment');
        $field = new xmldb_field('lowerbound');
        $field->setAttributes(XMLDB_TYPE_NUMBER, '3, 2', XMLDB_UNSIGNED, null, null, null, null, '2.5', 'canedit');

    /// Launch add field lowerbound
        $result = $result && add_field($table, $field);


    /// Define field upperbound to be added to peerassessment
        $table = new XMLDBTable('peerassessment');
        $field = new XMLDBField('upperbound');
        $field->setAttributes(XMLDB_TYPE_NUMBER, '3, 2', XMLDB_UNSIGNED, null, null, null, null, '3.5', 'lowerbound');

    /// Launch add field upperbound
        $result = $result && add_field($table, $field);
    }
    */
    if ($result && $oldversion < 2010120304) {
        // Define table classcatalogue to be created
        $table = new xmldb_table('peerassessment');

        $field = new xmldb_field('course', XMLDB_TYPE_INTEGER, '11', XMLDB_UNSIGNED, null, null, null, 'cachelastupdated');

        // Conditionally launch add field course
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('intro', XMLDB_TYPE_TEXT, 'small', null, null, null, null, 'course');

        // Conditionally launch add field intro
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('introformat', XMLDB_TYPE_INTEGER, '4', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, 0, 'intro');

        // Conditionally launch add field introformat
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // classcatalogue savepoint reached
        upgrade_mod_savepoint(true, 2010120304, 'peerassessment');
    }
    /*
     * All of the subsequent updates can be rolled in to a single update later.
     */
    if ($oldversion < 2016092305) {
        // Define field groupid to be added to peerassessment_ratings.
        $table = new xmldb_table('peerassessment_ratings');
        $field = new xmldb_field('groupid', XMLDB_TYPE_INTEGER, '11', null, XMLDB_NOTNULL, null, 0, 'ratedby');

        // Conditionally launch add field groupid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('peerassessment');
        $field = new xmldb_field('ratingscale', XMLDB_TYPE_INTEGER, '11', null, XMLDB_NOTNULL, null, 0, 'introformat');
        // Conditionally launch add field groupid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('completionrating', XMLDB_TYPE_INTEGER, '1', null, null, null, 0, 'ratingscale');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define field groupid to be added to peerassessment_ratings.
        $table = new xmldb_table('peerassessment_comments');
        $field = new xmldb_field('groupid', XMLDB_TYPE_INTEGER, '11', null, XMLDB_NOTNULL, null, 0, 'studentcomment');
        // Conditionally launch add field groupid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Migrate all "old" peer assessments to use simple 5 point ratings
        require_once("{$CFG->dirroot}/mod/peerassessment/db/upgradelib.php");
        mod_peerassessment_upgrade_to_2016092305();
        upgrade_mod_savepoint(true, 2016092305, 'peerassessment');
    }

    if ($oldversion < 2026120400) {
        // Multiple criteria (GitHub #4, #5): highest criterion grade itemnumber allocated per activity.
        $table = new xmldb_table('peerassessment');
        $after = 'completionrating';
        $field = new xmldb_field('lastcriterionitemnumber', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', $after);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define table peerassessment_criteria to be created.
        $table = new xmldb_table('peerassessment_criteria');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('peerassessment', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('descriptionformat', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('itemnumber', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('peerassessment', XMLDB_KEY_FOREIGN, ['peerassessment'], 'peerassessment', ['id']);
        $table->add_index('pa_itemnumber', XMLDB_INDEX_UNIQUE, ['peerassessment', 'itemnumber']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Give every existing activity one Criterion named after the activity.
        require_once("{$CFG->dirroot}/mod/peerassessment/db/upgradelib.php");
        mod_peerassessment_upgrade_create_default_criteria();

        upgrade_mod_savepoint(true, 2026120400, 'peerassessment');
    }

    if ($oldversion < 2026120500) {
        // Multiple criteria (GitHub #6): ratings belong to a criterion; self-rating setting.
        $table = new xmldb_table('peerassessment');
        $after = 'lastcriterionitemnumber';
        $field = new xmldb_field('selfratingcounts', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', $after);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('peerassessment_ratings');
        $field = new xmldb_field('criterion', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'groupid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Point existing ratings at their activity's criterion, then remove duplicates so the
        // one-rating-per-rater-ratee-criterion index can be created.
        require_once("{$CFG->dirroot}/mod/peerassessment/db/upgradelib.php");
        mod_peerassessment_upgrade_assign_rating_criteria();
        mod_peerassessment_upgrade_remove_duplicate_ratings();

        $key = new xmldb_key('criterion', XMLDB_KEY_FOREIGN, ['criterion'], 'peerassessment_criteria', ['id']);
        $dbman->add_key($table, $key);

        $index = new xmldb_index('one_rating', XMLDB_INDEX_UNIQUE, ['peerassessment', 'groupid', 'ratedby', 'userid', 'criterion']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_mod_savepoint(true, 2026120500, 'peerassessment');
    }
    return $result;
}
