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

$string['addcriterion'] = 'Add another criterion';
$string['criteria'] = 'Criteria';
$string['criteria_editwarning'] = 'Changing a criterion\'s name or description does not change or remove the ratings students have already given for it. Those ratings will be shown against the new wording. Removing a criterion deletes its ratings.';
$string['criteria_error_confirmremoval'] = 'Removing {$a->names} deletes {$a->count} rating(s) that students have already given. Tick the box to confirm.';
$string['criteria_error_itemnumbers'] = 'This activity has used up the grade items available for criteria.';
$string['criteria_error_nameduplicate'] = 'Each criterion needs a different name.';
$string['criteria_error_namerequired'] = 'Every criterion needs a name.';
$string['criteria_error_none'] = 'Add at least one criterion.';
$string['criteria_error_reasonrequired'] = 'Give a reason for changing the criteria.';
$string['criteria_error_scalelocked'] = 'The scale can\'t be changed because students have already rated. To change it, delete all ratings first.';
$string['criteria_error_toomany'] = 'An activity can have at most {$a} criteria.';
$string['criteria_help'] = 'Criteria are the aspects of each student\'s contribution that group members rate, for example "Contribution" or "Communication". Every criterion has a name and may have a description that tells students what to consider. All criteria use the same scale or points, chosen under "Grading Scale/Points".';
$string['criteria_locked'] = 'Students have made {$a} rating(s) against these criteria, so the criteria and the scale are locked.';
$string['criteria_lockstatus'] = 'Criteria lock';
$string['criteria_unlocked'] = 'Criteria unlocked. The changes you save will be logged with your reason. The scale stays locked.';
$string['criteriaconfirmremoval'] = 'I understand that removing criteria deletes the ratings given for them';
$string['criteriaunlockreason'] = 'Reason for changing the criteria';
$string['criteriondelete'] = 'Delete criterion {no}';
$string['criteriondescription'] = 'Criterion {no} description';
$string['criteriongradeitemname'] = '{$a->activity}: {$a->criterion}';
$string['criterionname'] = 'Criterion {no} name';
$string['criterionposition'] = 'Criterion {no} position';
$string['eventcriteriaunlocked'] = 'Criteria unlocked';
$string['eventcriterioncreated'] = 'Criterion added';
$string['eventcriteriondeleted'] = 'Criterion removed';
$string['eventcriterionupdated'] = 'Criterion changed';
$string['incompletesubmission'] = 'Rate every group member, including yourself, on every criterion before submitting.';
$string['invalidcriterion'] = 'That criterion does not belong to this activity.';
$string['invalidratingvalue'] = 'That rating is not on this activity\'s scale.';
$string['modulename'] = 'Group Peer Assessment';
$string['modulenameplural'] = 'Group Peer Assessments';

$string['modulename_help'] = 'The Group Peer Assessment activity allows members of groups to rate their peers against a scale. 

It may be used to solicit feedback on:

* Group dynamic
* Contribution to group work

Or any scenario where a value judgement is being made on peers.';

$string['peerassessment:unlockcriteria'] = 'Unlock criteria after students have rated';
$string['pluginname'] = 'Peer Assessment';
$string['pluginadministration'] = 'Peer Assessment';
$string['allowsubmissionsfromdate'] = 'Allow submissions from';
$string['allowsubmissionsfromdate_help'] = 'Students will only be able to submit their ratings after this date.';
$string['alreadyrated'] = 'You have rated your peers.';
$string['backtocourse'] = 'Back to class';
$string['canedit']  = 'Allow student to change their responses.';
$string['canedit_help']     = 'Students may change their responses up to the Due Date. After the due date changes are not permitted.

A Due Date *must* be set to enable this option.';
$string['cantrate'] = 'You are not able to rate your peers. Please check with your lecturer that you are in a group.';
$string['chooseexportfields'] = 'Choose fields to export';
$string['chooseexportformat'] = 'Choose export format';
$string['chooseexportgroups'] = 'Choose groups to export';
$string['comment'] = 'Comment';
$string['completionratinggroup'] = 'Require peer rating';
$string['completionrating'] = 'Students must have rated their peers.';
$string['confirmdelete'] = 'Are you sure you want to delete this user\'s ratings';
$string['csvwithseleteddelimiter'] = 'CSV with Selected Delimiter';
$string['defaultdownloadname'] = 'peerassessment';
$string['duedate'] = 'Due date';
$string['duedate_help'] = 'Ratings *must* be completed by this date.

If a due date is set you may allow student to change their responses up to the due date.';
$string['export'] = 'Export';
$string['eventreportviewed'] = 'Report viewed';
$string['eventratingcreated'] = 'Rating Created';
$string['eventratingdeleted'] = 'Rating Deleted';
$string['eventratingupdated'] = 'Rating Updated';

$string['fixcourse'] = 'Go to course settings';
$string['fixactivity'] = 'Go to activity settings';
$string['frequency'] = 'Frequency';
$string['frequency_help'] = 'How often can users complete this activity';
$string['frequencyonce'] = 'Once';
$string['frequencyweekly'] = 'Weekly';
$string['introduction'] = 'Introduction';
$string['issue_activitygroupmode'] = 'Peer assessment needs groups. Set this activity\'s group mode to "Separate groups" or "Visible groups". {$a}';
$string['issue_coursegroupmodeforced'] = 'Peer assessment needs groups, but this course forces all activities to use "No groups". {$a}';
$string['issue_nogroupmode'] = 'Peer assessment needs groups, but neither this course nor this activity uses them. Set the group mode to "Separate groups" or "Visible groups". {$a}';
$string['issue_noratingscale'] = 'No rating scale is selected, so students have nothing to rate their peers with. Choose a scale or points in the activity settings.';
$string['issues_staff'] = 'Students can\'t use this activity yet. Please fix the following:';
$string['issues_student'] = 'This activity isn\'t ready yet. Please check back later or ask your lecturer to check this activity.';
$string['heading_viewcomment'] = '{$a->activity} - {$a->groupname} - {$a->username}';
$string['lowerbound'] = 'Lower bound';
$string['lowerbound_help'] = 'Highlight average ratings equal or less than this value.

Only available if rating scale is "point".';
$string['privacy:metadata:peerassessment_ratings:criterion'] = 'The ID of the criterion the rating was given for.';
$string['selfratingcounts'] = 'Self-ratings count towards grades';
$string['selfratingcounts_help'] = 'Students always rate themselves as well as the other members of their group. If set to "Yes", those self-ratings are included when working out each student\'s grade. If set to "No", they are still collected and shown in the report, but left out of grades. Changing this setting recalculates all grades.';
$string['unlockcriteria'] = 'Unlock criteria';
$string['upperbound'] = 'Upper bound';
$string['upperbound_help'] = 'Highlight average ratings equal or greater than this value.

Only available if rating scale is "point".';
$string['scaledisplayformat'] = '{$a->text} ({$a->value})';
$string['norating'] = '-';
$string['grade'] = 'Grade';
$string['nocomment'] = 'No comment entered';
$string['nogradeinfo'] = 'Grading Peer Assessments';
$string['nogradeinfo_text'] = '**Grading is disabled by default.** (See the help icon for further information).

There is **no** grading interface within the Peer Assessment activity, you must enter grades via the grade book.';
$string['nogradeinfo_help'] = 'As it is not possible to determine if you would be wanting to give the grade
to a student on the basis of the ratings they\'ve given or on the basis of the ratings they have recieved grading is disabled by default.

If you wish to be able to give a grade to a user (for what ever reason you choose) you may enable grading. This will create a grade item in the 
gradebook for this activity.
        
It is then up to you to decide what the grade represents to the student.
';
$string['grade_help'] = 'Select the type of grading used for this activity. If "scale" is chosen, you can then choose the scale from the "scale" dropdown. If using "point" grading, you can then enter the maximum grade available for this activity.';
$string['notamemberofgroup'] = 'You do not belong to a group. Please contact your lecturer / tutor.';
$string['notamemberofgroup_warning'] = '{$a->affecteduserid} is not a member of the group {$a->groupid}';
$string['multiplecommentsfounderror'] = 'Multiple comments were found against this rating. This should not happen, please contact help@strath.ac.uk with the following information:

# Comments; {$a->count}, Userid: {$a->userid}, Instanceid: {$a->instanceid}
';
$string['pagradetypeheader'] = 'Grading Scale/Points';
$string['points'] = 'Points';
$string['ratedallgroups'] = 'Rated all groups';
$string['ratedanygroup'] = 'Rated any group';
$string['ratingscale'] = 'Scale to rate peers against';
$string['ratingscale_help'] = 'You can select either a scale or a number of points to rate each member against.

If you select **Scale**, each scale item will be given a value from 1 to the number of items in the scale.

If you select **Point**, then there will be a single option for each integer value from 1 to the maximum grade.';
$string['resetpeerassessmentall'] = 'Delete All Peer Ratings';
$string['switchgroups'] = 'Switch Group';
$string['toolate'] = 'You are too late to complete this activity.';
$string['viewcomment'] = 'View Comment';
$string['viewreport'] = 'View Report';
$string['unknownformat'] = 'Unknown export format';
/* Strings from pagrade form element */

$string['pagradeerrorbadpoint'] = 'Invalid Grade Value. This must be an integer between 1 and {$a}';
$string['pagradeerrorbadscale'] = 'Invalid scale selected. Please make sure you select a scale from the selections below.';
$string['pagrade'] = 'Grade';
$string['pagrade_help'] = 'Select the type of grading used for this activity. If "scale" is chosen, you can then choose the scale from the "scale" dropdown. If using "point" grading, you can then enter the maximum grade available for this activity.';
$string['pagrademaxgrade'] = 'Maximum points';
$string['pagradetype'] = 'Type';
$string['pagradetypenone'] = 'None';
$string['pagradetypepoint'] = 'Point';
$string['pagradetypescale'] = 'Scale';

/* Errors */
$string['unabletoloadgroups'] = 'Unable to load groups';
$string['raternotingroup'] = 'Rater {$a->rater} is not in the group {$a->groupname}.';
$string['rateenotingroup'] = 'Ratee {$a->ratee} is not in the group {$a->groupname}.';
$string['targetsnotingroup'] = 'Neither rater {$a->rater} or ratee {$a->ratee} are in the group {$a->groupname}';

/* Capability strings */
$string['peerassessment:addinstance'] = 'Add a new Peer Assessment';
$string['peerassessment:deleteratings'] = 'Delete Peer Assessment Ratings';
$string['peerassessment:usepeerassessment'] = 'Use Peer Assessment';
$string['peerassessment:viewreport'] = 'View Report';
$string['peerassessment:recordrating'] = 'Record a peer assessment rating';

/* Privacy Strings */
$string['privacy:metadata:peerassessment_ratings'] = 'Information about the peer ratings assigned to a student by another student.';
$string['privacy:metadata:peerassessment_ratings:userid'] = 'The ID of the user being rated.';
$string['privacy:metadata:peerassessment_ratings:rating'] = 'The rating value that was recorded against the user';
$string['privacy:metadata:peerassessment_ratings:ratedby'] = 'The ID of the user that performed the rating.';
$string['privacy:metadata:peerassessment_comments:studentcomment'] = 'The text entered by a user about the ratings being recorded against other users.';
$string['privacy:metadata:peerassessment_ratings:peerassessment']  = 'The ID of the peer assessment activity';
$string['privacy:metadata:peerassessment_comments'] = 'Comments entered by the user about the peer asssessment report.';
$string['privacy:metadata:peerassessment_comments:userid'] = 'The ID of the user that made the comment.';

/* Shared / consistently defined attributes */
$string['privacy:metadata:peerassessment'] = 'The ID of the Peer Assessment activity.';
$string['privacy:metadata:timecreated'] = 'The time that the rating was created.';
$string['privacy:metadata:timemodified'] = 'The time that the rating was last changed.';
$string['privacy:metadata:groupid'] = 'The ID of the group within the activity associated with the rating value.';
