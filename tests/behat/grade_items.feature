@mod @mod_peerassessment
Feature: Each criterion has its own grade item
  In order to weight or combine criteria myself
  As a teacher
  I need the gradebook to have an item per criterion as well as the overall result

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

  Scenario: An activity with several criteria has an item per criterion
    Given the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria                    |
      | peerassessment | PA 1 | Peer assessment | pa1      | 1         | C1     | 5           | Contribution, Communication |
    When I am on the "Course 1" "grades > Gradebook setup" page logged in as "teacher"
    Then I should see "PA 1"
    And I should see "PA 1: Contribution"
    And I should see "PA 1: Communication"

  Scenario: An activity with one criterion has only the overall item
    Given the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria |
      | peerassessment | PA 1 | Peer assessment | pa1      | 1         | C1     | 5           | Teamwork |
    When I am on the "Course 1" "grades > Gradebook setup" page logged in as "teacher"
    Then I should see "PA 1"
    And I should not see "PA 1: Teamwork"

  @javascript
  Scenario: Criterion results appear in the grader report
    Given the following "activities" exist:
      | activity       | name | intro           | idnumber | groupmode | course | ratingscale | criteria                    |
      | peerassessment | PA 1 | Peer assessment | pa1      | 1         | C1     | 5           | Contribution, Communication |
    And I am on the "pa1" "Activity" page logged in as "student1"
    And I click on "Contribution: student1, student: 2/5" "radio"
    And I click on "Contribution: student2, student: 2/5" "radio"
    And I click on "Communication: student1, student: 4/5" "radio"
    And I click on "Communication: student2, student: 4/5" "radio"
    And I set the field "comment" to "Done."
    And I press "Submit Ratings"
    And I log out
    When I am on the "Course 1" "grades > Grader report > View" page logged in as "teacher"
    Then I should see "PA 1: Contribution"
    And I should see "PA 1: Communication"
    # Overall 3.00 (mean of Contribution 2 and Communication 4).
    And I should see "3.00" in the "student student2" "table_row"
    And I should see "2.00" in the "student student2" "table_row"
    And I should see "4.00" in the "student student2" "table_row"
