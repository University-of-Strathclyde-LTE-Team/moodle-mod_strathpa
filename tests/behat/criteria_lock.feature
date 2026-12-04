@mod @mod_peerassessment
Feature: Criteria are locked once students have rated
  In order that ratings keep meaning what students meant
  As a teacher
  I can only change criteria after students have rated by deliberately unlocking them and giving a reason

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                          |
      | teacher  | Teacher   | Teacher  | teacher@localhost.localdomain  |
      | student1 | student   | student1 | student1@localhost.localdomain |
      | student2 | student   | student2 | student2@localhost.localdomain |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher  | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | g1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | g1    |
      | student2 | g1    |
    And the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria                    |
      | peerassessment | PA 1 | Peer assessment | pa1      | 1         | C1     | 5           | Contribution, Communication |
    And I am on the "pa1" "Activity" page logged in as "student1"
    And I click on "Contribution: student1, student: 3/5" "radio"
    And I click on "Contribution: student2, student: 4/5" "radio"
    And I click on "Communication: student1, student: 2/5" "radio"
    And I click on "Communication: student2, student: 5/5" "radio"
    And I set the field "comment" to "Done."
    And I press "Submit Ratings"
    And I log out

  @javascript
  Scenario: Criteria are locked after students rate
    When I am on the "pa1" "Activity editing" page logged in as "teacher"
    Then I should see "Students have made 4 rating(s) against these criteria"
    And "Add another criterion" "button" should not exist
    And "Delete criterion 1" "button" should not exist
    And "Unlock criteria" "button" should exist

  @javascript
  Scenario: Teacher unlocks the criteria and renames one, giving a reason
    Given I am on the "pa1" "Activity editing" page logged in as "teacher"
    When I press "Unlock criteria"
    Then I should see "Criteria unlocked"
    And I should see "does not change or remove the ratings students have already given"
    And I set the field "Criterion 1 name" to "Effort"
    And I press "Save and return to course"
    And I should see "Give a reason for changing the criteria."
    And I set the field "Reason for changing the criteria" to "Clearer wording"
    And I press "Save and return to course"
    And I am on the "pa1" "Activity editing" page
    And the field "Criterion 1 name" matches value "Effort"
    And the field "Criterion 2 name" matches value "Communication"
    And "Unlock criteria" "button" should exist

  @javascript
  Scenario: Removing a rated criterion must be confirmed
    Given I am on the "pa1" "Activity editing" page logged in as "teacher"
    And I press "Unlock criteria"
    When I press "Delete criterion 2"
    And I set the field "Reason for changing the criteria" to "Added by mistake"
    And I press "Save and return to course"
    Then I should see "Removing Communication deletes 2 rating(s)"
    And I set the field "I understand that removing criteria deletes the ratings given for them" to "1"
    And I press "Save and return to course"
    And I am on the "pa1" "Activity editing" page
    And I should see "Students have made 2 rating(s) against these criteria"
    And the field "Criterion 1 name" matches value "Contribution"
    And "Criterion 2 name" "field" should not exist
