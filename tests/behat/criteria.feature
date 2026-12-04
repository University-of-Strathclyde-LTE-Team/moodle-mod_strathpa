@mod @mod_peerassessment
Feature: Teachers define the criteria students rate each other against
  In order to have students rate several aspects of group work
  As a teacher
  I need to add, name, describe, reorder and remove criteria in the activity settings

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                         |
      | teacher  | Teacher   | Teacher  | teacher@localhost.localdomain |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "activities" exist:
      | activity       | name             | intro           | idnumber | groupmode | course | ratingscale |
      | peerassessment | Group project PA | Peer assessment | pa1      | 1         | C1     | 5           |

  Scenario: A new activity starts with one criterion named after the activity
    When I am on the "pa1" "Activity editing" page logged in as "teacher"
    Then the field "Criterion 1 name" matches value "Group project PA"
    And "Criterion 2 name" "field" should not exist

  @javascript
  Scenario: Teacher adds and reorders criteria
    Given I am on the "pa1" "Activity editing" page logged in as "teacher"
    And I set the field "Criterion 1 name" to "Contribution"
    When I press "Add another criterion"
    And I set the field "Criterion 2 name" to "Communication"
    And I set the field "Criterion 2 description" to "Kept the group informed"
    And I set the field "Criterion 1 position" to "2"
    And I set the field "Criterion 2 position" to "1"
    And I press "Save and return to course"
    And I am on the "pa1" "Activity editing" page
    Then the field "Criterion 1 name" matches value "Communication"
    And the field "Criterion 1 description" matches value "Kept the group informed"
    And the field "Criterion 2 name" matches value "Contribution"

  @javascript
  Scenario: Teacher removes a criterion
    Given I am on the "pa1" "Activity editing" page logged in as "teacher"
    And I press "Add another criterion"
    And I set the field "Criterion 2 name" to "Communication"
    And I press "Save and return to course"
    And I am on the "pa1" "Activity editing" page
    When I press "Delete criterion 1"
    And I press "Save and return to course"
    And I am on the "pa1" "Activity editing" page
    Then the field "Criterion 1 name" matches value "Communication"
    And "Criterion 2 name" "field" should not exist

  @javascript
  Scenario: Criterion names must be filled in and different
    Given I am on the "pa1" "Activity editing" page logged in as "teacher"
    And I press "Add another criterion"
    When I set the field "Criterion 2 name" to "group project pa"
    And I press "Save and return to course"
    Then I should see "Each criterion needs a different name."
    And I set the field "Criterion 2 name" to ""
    And I press "Save and return to course"
    And I should see "Every criterion needs a name."
