@mod @mod_peerassessment
Feature: Users can rate members of their groups.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                          |
      | teacher  | Teacher   | Teacher  | teacher@localhost.localdomain  |
      | student1 | student   | student1 | student1@localhost.localdomain |
      | student2 | student   | student2 | student2@localhost.localdomain |
      | student3 | student   | student3 | student3@localhost.localdomain |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher  | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | g1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | g1    |
      | student2 | g1    |
      | student3 | g1    |
    And the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale |
      | peerassessment | PA 1 | Peer assessment | pa1      | 1         | C1     | 5           |

  @javascript
  Scenario: User rates their peers
    Given I am on the "pa1" "Activity" page logged in as "student1"
    Then I should see "PA 1 Group 1"
    And I should see "student1, student"
    And I should see "student2, student"
    And I should see "student3, student"
    When I click on "PA 1: student1, student: 3/5" "radio"
    And I click on "PA 1: student2, student: 4/5" "radio"
    And I click on "PA 1: student3, student: 5/5" "radio"
    And I set the field "comment" to "Everyone pulled their weight."
    And I press "Submit Ratings"
    Then I should see "You have rated your peers."
    And I should see "3" in the "student1, student" "table_row"
    And I should see "4" in the "student2, student" "table_row"
    And I should see "5" in the "student3, student" "table_row"
    And I should see "Everyone pulled their weight."
    And "Submit Ratings" "button" should not exist

  @javascript
  Scenario: User rates their peers on several criteria
    Given the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria                    |
      | peerassessment | PA 2 | Peer assessment | pa2      | 1         | C1     | 5           | Contribution, Communication |
    And I am on the "pa2" "Activity" page logged in as "student1"
    Then I should see "Contribution"
    And I should see "Communication"
    When I click on "Contribution: student1, student: 3/5" "radio"
    And I click on "Contribution: student2, student: 4/5" "radio"
    And I click on "Contribution: student3, student: 5/5" "radio"
    And I click on "Communication: student1, student: 1/5" "radio"
    And I click on "Communication: student2, student: 2/5" "radio"
    And I click on "Communication: student3, student: 2/5" "radio"
    And I set the field "comment" to "Good team."
    And I press "Submit Ratings"
    Then I should see "You have rated your peers."
    And I should see "3" in the "student1, student" "table_row"
    And I should see "1" in the "student1, student" "table_row"
    And I should see "4" in the "student2, student" "table_row"
    And I should see "2" in the "student2, student" "table_row"
    And I should see "5" in the "student3, student" "table_row"

  @javascript
  Scenario: A submission missing a criterion is not saved
    Given the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria                    |
      | peerassessment | PA 2 | Peer assessment | pa2      | 1         | C1     | 5           | Contribution, Communication |
    And I am on the "pa2" "Activity" page logged in as "student1"
    When I click on "Contribution: student1, student: 3/5" "radio"
    And I click on "Contribution: student2, student: 4/5" "radio"
    And I click on "Contribution: student3, student: 5/5" "radio"
    And I set the field "comment" to "Only half done."
    And I press "Submit Ratings"
    Then I should not see "You have rated your peers."
    And "Submit Ratings" "button" should exist

  @javascript
  Scenario: Criterion descriptions appear in the table of ratings given
    Given the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria                    |
      | peerassessment | PA 2 | Peer assessment | pa2      | 1         | C1     | 5           | Contribution, Communication |
    And I am on the "pa2" "Activity editing" page logged in as "teacher"
    And I set the field "Criterion 1 description" to "Did their share of the work"
    And I press "Save and return to course"
    And I log out
    And I am on the "pa2" "Activity" page logged in as "student1"
    When I click on "Contribution: student1, student: 3/5" "radio"
    And I click on "Contribution: student2, student: 4/5" "radio"
    And I click on "Contribution: student3, student: 5/5" "radio"
    And I click on "Communication: student1, student: 1/5" "radio"
    And I click on "Communication: student2, student: 2/5" "radio"
    And I click on "Communication: student3, student: 2/5" "radio"
    And I set the field "comment" to "Good team."
    And I press "Submit Ratings"
    Then I should see "You have rated your peers."
    And I should see "Did their share of the work" in the "Contribution" "table_row"
