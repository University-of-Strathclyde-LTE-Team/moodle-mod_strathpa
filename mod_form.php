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

require_once($CFG->dirroot . '/course/moodleform_mod.php');

MoodleQuickForm::registerElementType(
    'pagrade',
    $CFG->dirroot . '/mod/peerassessment/classes/output/pagrade.php',
    '\mod_peerassessment\output\pagrade');

use mod_peerassessment\criteria;

class mod_peerassessment_mod_form extends moodleform_mod {
    public function definition() {
        global $CFG, $COURSE;
        $mform =& $this->_form;
        // -------------------------------------------------------------------------------
        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name'), ['size' => '48']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');

        $this->standard_intro_elements(get_string('introduction', 'peerassessment'));

        $mform->addElement('header','pagradetypeheader',
            get_string('pagradetypeheader',
            'mod_peerassessment')
        );
        $mform->setExpanded('pagradetypeheader');
        $mform->addHelpButton('pagradetypeheader', 'ratingscale', 'peerassessment');
        $ratingscaleoptions = [];

        $mform->addElement('pagrade', 'ratingscale', get_string('ratingscale', 'peerassessment'), $ratingscaleoptions);

        $mform->addElement('selectyesno', 'selfratingcounts', get_string('selfratingcounts', 'peerassessment'));
        $mform->setDefault('selfratingcounts', 1);
        $mform->addHelpButton('selfratingcounts', 'selfratingcounts', 'peerassessment');
        // $mform->disabledIf('ratingscale', 'assessed', 'eq', 0);
        // $mform->setDefault('ratingscale', $CFG->gradepointdefault);

        $this->add_criteria_elements();

        $mform->addElement('header', 'availability', get_string('availability', 'assign'));
        $mform->setExpanded('availability', true);

        $name = get_string('allowsubmissionsfromdate', 'assign');
        $options = ['optional' => true];
        $mform->addElement('date_time_selector', 'timeavailable', $name, $options);
        $mform->addHelpButton('timeavailable', 'allowsubmissionsfromdate', 'peerassessment');

        $name = get_string('duedate', 'assign');
        $mform->addElement('date_time_selector', 'timedue', $name, ['optional' => true]);
        $mform->addHelpButton('timedue', 'duedate', 'peerassessment');

        $mform->addElement('header', 'advancedsettings', 'Advanced');
        $mform->addElement('selectyesno', 'canedit', get_string('canedit', 'peerassessment'));
        $mform->disabledIf('canedit', 'timedue[enabled]', 'notchecked');
        $mform->addHelpButton('canedit', 'canedit', 'peerassessment');
        /*
        // Removing inline with STRATHPA-50.
        $options=array();
        $options[0]  = get_string('frequencyonce', 'peerassessment');

        $options[1]  = get_string('frequencyweekly', 'peerassessment');

        $mform->addElement('select', 'frequency', get_string('frequency', 'peerassessment'), $options);
        */
        // TODO Decide if we're keeping upper/lower bound highlighting.
        $mform->addElement('text', 'lowerbound', get_string('lowerbound', 'peerassessment'), ['value' => '2.5']);
        $mform->setType('lowerbound', PARAM_RAW);
        $mform->addHelpButton('lowerbound', 'lowerbound', 'peerassessment');
        $mform->addElement('text', 'upperbound', get_string('upperbound', 'peerassessment'), ['value' => '3.5']);
        $mform->setType('upperbound', PARAM_RAW);

        $mform->addHelpButton('upperbound', 'upperbound', 'peerassessment');

        $mform->addRule('lowerbound', 'Must be numeric', 'numeric', null, 'client');
        $mform->addRule('upperbound', 'Must be numeric', 'numeric', null, 'client');
        $mform->disabledIf('lowerbound', 'ratingscale[pagrade_type]', 'neq', 'point');
        $mform->disabledIf('upperbound', 'ratingscale[pagrade_type]', 'neq', 'point');
        // Decide if we're making this a gradable activity!
        $this->standard_grading_coursemodule_elements();
        if ($mform->elementExists('grade')) {
            $mform->removeElement('grade');
        }
        // $mform->setDefault('grade', null);
        /*
        $mform->addHelpButton('grade', 'grade', 'peerassessment');
        // Insert a note about no grade by default
        $nogradeinfo = $mform->createElement('static', 'nogradeinfo', get_string('nogradeinfo', 'peerassessment'), markdown_to_html(get_string('nogradeinfo_text', 'peerassessment')));

        $mform->insertElementBefore($nogradeinfo, 'grade');
        $mform->addHelpButton('nogradeinfo', 'nogradeinfo', 'peerassessment');
        */
        $this->standard_coursemodule_elements();

        $mform->setExpanded('modstandardelshdr');// Forces common module settings open so we can see the group modes!
        $mform->setDefault('groupmode', 1); // AKA SEPARATEGROUPS
        $this->apply_admin_defaults();
        $this->add_action_buttons();
    }

    /**
     * Add the repeating Criteria section (GitHub #5).
     *
     * @return void
     */
    protected function add_criteria_elements(): void {
        $mform = $this->_form;

        $mform->addElement('header', 'criteriaheader', get_string('criteria', 'peerassessment'));
        $mform->setExpanded('criteriaheader');
        $mform->addHelpButton('criteriaheader', 'criteria', 'peerassessment');

        // Rows to start with: the existing Criteria, or one empty row for a new activity.
        $existing = 1;
        if (!empty($this->_instance)) {
            $existing = max(1, count(criteria::get_for_activity($this->_instance)));
        }
        // Position choices must cover every row shown, including one being added in this request
        // (repeat_elements() works out the same count itself).
        $rows = optional_param(criteria::FIELD_REPEATS, $existing, PARAM_INT);
        if (optional_param(criteria::FIELD_ADD, '', PARAM_TEXT) !== '') {
            $rows++;
        }
        $rows = max(1, $rows);
        $positions = array_combine(range(1, $rows), range(1, $rows));

        $namelabel = get_string('criterionname', 'peerassessment');
        $descriptionlabel = get_string('criteriondescription', 'peerassessment');
        $positionlabel = get_string('criterionposition', 'peerassessment');
        $deletelabel = get_string('criteriondelete', 'peerassessment');
        $nameattributes = ['size' => 48, 'maxlength' => criteria::MAX_NAME_LENGTH];
        $elements = [
            $mform->createElement('hidden', criteria::FIELD_ID, 0),
            $mform->createElement('text', criteria::FIELD_NAME, $namelabel, $nameattributes),
            $mform->createElement('editor', criteria::FIELD_DESCRIPTION, $descriptionlabel, ['rows' => 4], ['maxfiles' => 0]),
            $mform->createElement('select', criteria::FIELD_POSITION, $positionlabel, $positions),
            $mform->createElement('submit', criteria::FIELD_DELETE, $deletelabel, [], false),
        ];
        $options = [
            criteria::FIELD_ID => ['type' => PARAM_INT],
            criteria::FIELD_NAME => ['type' => PARAM_TEXT],
            criteria::FIELD_DESCRIPTION => ['type' => PARAM_RAW],
            criteria::FIELD_POSITION => ['type' => PARAM_INT, 'default' => '{no}'],
        ];
        $this->repeat_elements(
            $elements,
            $existing,
            $options,
            criteria::FIELD_REPEATS,
            criteria::FIELD_ADD,
            1,
            get_string('addcriterion', 'peerassessment'),
            true,
            criteria::FIELD_DELETE
        );
    }

    /**
     * Load the activity's Criteria into the form.
     *
     * @param array $defaultvalues
     * @return void
     */
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        if (!empty($this->_instance)) {
            $criteria = criteria::get_for_activity($this->_instance);
            $defaultvalues = array_merge($defaultvalues, criteria::to_form_data($criteria));
        }
    }

    /**
     * Validate the settings, including the Criteria.
     *
     * @param array $data
     * @param array $files
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $errors = array_merge($errors, criteria::validate(criteria::from_form_data((object) $data)));
        return $errors;
    }

    function add_completion_rules() {
        $mform = & $this->_form;

        $group = [];
        $group[] = & $mform->createElement(
                'checkbox',
                $this->get_suffixed_name('completionratingenabled'),
                ' ',
                get_string('completionrating', 'peerassessment')
        );
        $completionoptions = [
                1 => get_string('ratedallgroups', 'peerassessment'),
                '2' => get_string('ratedanygroup', 'peerassessment')
        ];
        $group[] = & $mform->createElement('select', $this->get_suffixed_name('completionrating'), ' ', $completionoptions);
        $mform->setType($this->get_suffixed_name('completionrating'), PARAM_INT);
        $mform->addGroup(
                $group,
                $this->get_suffixed_name('completionratinggroup'),
                get_string('completionratinggroup', 'peerassessment'),
                [' '],
                false
        );

        $mform->disabledIf($this->get_suffixed_name('completionrating'), $this->get_suffixed_name('completionratingenabled'), 'notchecked');
        return [$this->get_suffixed_name('completionratinggroup')];
    }

    function completion_rule_enabled($data) {
        return (
                !empty($data[$this->get_suffixed_name('completionratingenabled')])
                &&
                $data[$this->get_suffixed_name('completionrating')] != 0
        );
    }

    /**
     *
     * Again why do I have to reproduce this boilerplate guff?!
     * @param $data
     * @return void
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        if (!empty($data->completionunlocked)) {
            if (empty($data->{$this->get_suffixed_name('completionsubmit')})) {
                $data->{$this->get_suffixed_name('completionsubmit')} = 0 ;
            }
        }
    }

    /**
     * Adds suffix to fieldname.
     *
     * The fact I have to implement this function *every* time offends me, why isn't this in the base class?
     * @param string $fieldname
     * @return string
     */
    protected function get_suffixed_name(string $fieldname): string {
        return $fieldname . $this->get_suffix();
    }
}
