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
        // $mform->disabledIf('ratingscale', 'assessed', 'eq', 0);
        // $mform->setDefault('ratingscale', $CFG->gradepointdefault);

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
