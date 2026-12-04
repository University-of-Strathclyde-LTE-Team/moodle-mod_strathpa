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
        // Shows the Criteria lock state; filled in by definition_after_data() (GitHub #8).
        $mform->addElement('static', 'criterialockstatus', get_string('criteria_lockstatus', 'peerassessment'), '');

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

        // Deliberate Unlock, modelled on core's "Unlock completion options" (GitHub #8).
        $mform->addElement('submit', criteria::FIELD_UNLOCK, get_string('unlockcriteria', 'peerassessment'));
        $mform->registerNoSubmitButton(criteria::FIELD_UNLOCK);
        $mform->addElement('hidden', criteria::FIELD_UNLOCKED, 0);
        $mform->setType(criteria::FIELD_UNLOCKED, PARAM_INT);
        $reasonlabel = get_string('criteriaunlockreason', 'peerassessment');
        $mform->addElement('textarea', criteria::FIELD_UNLOCK_REASON, $reasonlabel, ['rows' => 3, 'cols' => 60]);
        $mform->setType(criteria::FIELD_UNLOCK_REASON, PARAM_TEXT);
        $confirmlabel = get_string('criteriaconfirmremoval', 'peerassessment');
        $mform->addElement('advcheckbox', criteria::FIELD_CONFIRM_REMOVAL, '', $confirmlabel);
    }

    /**
     * Apply the Criteria lock to the form (GitHub #8).
     *
     * With no Ratings, the lock controls are removed. With Ratings, the Criteria and Rating scale are
     * frozen unless the user unlocks them, which needs a capability and a reason. The scale stays frozen
     * even when unlocked. The server re-checks all of this in peerassessment_update_instance().
     *
     * @return void
     */
    public function definition_after_data() {
        parent::definition_after_data();
        $mform = $this->_form;

        $counts = empty($this->_instance) ? [] : criteria::count_ratings($this->_instance);
        if (empty($counts)) {
            $lockelements = [
                'criterialockstatus',
                criteria::FIELD_UNLOCK,
                criteria::FIELD_UNLOCK_REASON,
                criteria::FIELD_CONFIRM_REMOVAL,
            ];
            foreach ($lockelements as $element) {
                $mform->removeElement($element);
            }
            return;
        }

        $context = \core\context\module::instance($this->_cm->id);
        $canunlock = has_capability(criteria::CAPABILITY_UNLOCK, $context);
        $unlocked = $canunlock && ($mform->exportValue(criteria::FIELD_UNLOCK) || $mform->exportValue(criteria::FIELD_UNLOCKED));

        // The Rating scale never changes once students have rated.
        if ($mform->elementExists('ratingscale')) {
            $mform->hardFreeze('ratingscale');
        }

        if ($unlocked) {
            // Editing a rated Criterion keeps its Ratings, so warn that they will show against the new wording.
            $status = get_string('criteria_unlocked', 'peerassessment') .
                \html_writer::div(get_string('criteria_editwarning', 'peerassessment'), 'alert alert-warning mt-2');
            $mform->getElement('criterialockstatus')->setText($status);
            $mform->removeElement(criteria::FIELD_UNLOCK);
            $mform->setConstant(criteria::FIELD_UNLOCKED, 1);
            return;
        }

        $mform->getElement('criterialockstatus')->setText(get_string('criteria_locked', 'peerassessment', array_sum($counts)));
        $mform->removeElement(criteria::FIELD_UNLOCK_REASON);
        $mform->removeElement(criteria::FIELD_CONFIRM_REMOVAL);
        if (!$canunlock) {
            $mform->removeElement(criteria::FIELD_UNLOCK);
        }
        $rows = (int) $mform->getElementValue(criteria::FIELD_REPEATS);
        for ($i = 0; $i < $rows; $i++) {
            foreach ([criteria::FIELD_NAME, criteria::FIELD_DESCRIPTION, criteria::FIELD_POSITION] as $field) {
                if ($mform->elementExists("{$field}[{$i}]")) {
                    $mform->hardFreeze("{$field}[{$i}]");
                }
            }
            if ($mform->elementExists(criteria::FIELD_DELETE . "[{$i}]")) {
                $mform->removeElement(criteria::FIELD_DELETE . "[{$i}]");
            }
        }
        if ($mform->elementExists(criteria::FIELD_ADD)) {
            $mform->removeElement(criteria::FIELD_ADD);
        }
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
        global $DB;
        $errors = parent::validation($data, $files);

        if (!empty($this->_instance) && criteria::is_locked($this->_instance)) {
            $current = (int) $DB->get_field('peerassessment', 'ratingscale', ['id' => $this->_instance]);
            $errors = array_merge($errors, criteria::validate_locked_changes($this->_instance, $current, $data));
            if (empty($data[criteria::FIELD_UNLOCKED])) {
                // Locked: submitted Criteria are ignored when saving, so there is nothing more to check.
                return $errors;
            }
        }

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
