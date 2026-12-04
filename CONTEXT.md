# Peer Assessment

Students in a group rate each other's contribution to their group work. The ratings feed into the course gradebook.

## Language

### Rating

**Rating**:
The value one Rater gives one Ratee on one Criterion, within one Group.
_Avoid_: Score, mark, review

**Rater**:
The Moodle user (a student) who gives a Rating.
_Avoid_: Assessor, reviewer, rated-by

**Ratee**:
The Moodle user (a student) who receives a Rating.
_Avoid_: Assessee, reviewee, user

**Self-rating**:
A Rating where the Rater and the Ratee are the same Moodle user. Self-ratings are always collected. Whether they count towards grades is an activity setting.

**Submission**:
The complete set of Ratings one Rater gives in their Group: every Ratee (including themselves) on every Criterion, sent all at once. There are no partial or draft Submissions.
_Avoid_: Rating set, response, attempt

**Comment**:
One free-text remark a Rater makes about their Group's work as part of each Submission. It is not tied to a Ratee or a Criterion.
_Avoid_: Justification, feedback

### Criteria

**Criterion**:
One aspect of a student's contribution that the teacher defines and students rate, e.g. "Contribution" or "Communication". Every Criterion has a Name and may have a Description. An activity has one or more Criteria. Plural: Criteria.
_Avoid_: Review criteria, assessment criteria, question

**Criterion Name**:
A short plain-text label for a Criterion. It is required and unique within the activity, and identifies the Criterion wherever it appears.
_Avoid_: Title, label

**Criterion Description**:
Optional guidance telling Raters what to consider when rating a Criterion.
_Avoid_: Help text, rubric

**Rating scale**:
The Moodle scale or points range used for every Rating in an activity. There is one per activity, shared by all its Criteria.
_Avoid_: Criterion scale, grade type

**Criteria lock**:
The state of an activity's Criteria and Rating scale once any Rating exists: they can't be changed. Deleting every Submission lifts the lock.
_Avoid_: Freeze, read-only

**Unlock**:
A deliberate, logged action by an authorised teacher, with a stated reason, that allows one round of changes to Criteria despite the Criteria lock. It never allows changing the Rating scale.
_Avoid_: Override, edit mode

### Results

**Criterion result**:
A Ratee's mean Rating on one Criterion, using Ratings from current members of their Group. Self-ratings are included unless the activity setting excludes them.
_Avoid_: Criterion score, criterion grade

**Overall result**:
The mean of a Ratee's Criterion results. With a single Criterion, it is that Criterion's result.
_Avoid_: Final score, combined score, total

### Groups and setup

**Group**:
A Moodle group whose members rate one another. Groups come from the activity's grouping, or from all groups in the course if no grouping is set. A student belongs to at most one Group in an activity.
_Avoid_: Team

**Setup issue**:
A configuration problem that blocks the whole activity until the teacher fixes it. While it exists, no student can rate or complete the activity. Ratings, completions and grades from before it appeared are kept. Examples: no group mode, no rating scale, a student in more than one Group.
_Avoid_: Problem, misconfiguration, health check
