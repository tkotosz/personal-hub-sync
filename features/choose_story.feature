Feature: Go through the morning edition
  In order to be done with the news in a few minutes
  As the owner
  I want to pass a story, save it for later or open it, on any of my devices

  Rules:
    - What was done with a story is kept with it, and can be taken back.
    - A saved story stays on the list until it is read, whichever edition it is from.

  Background:
    Given it is "2026-12-20T09:00:00Z"
    And the owner follows the papers
      | name  | topic   |
      | north | hungary |
    And at "2026-12-20T18:00:00Z" the papers wrote
      | paper | title          |
      | north | A bakery opens |
      | north | Snow is coming |
    And the morning edition was made at "2026-12-21T07:01:00Z"
    And at "2026-12-21T18:00:00Z" the papers wrote
      | paper | title        |
      | north | Snow is here |
    And the morning edition was made at "2026-12-22T07:01:00Z"

  Scenario: The latest edition is shown, and the ones before can be
    Then the latest edition is of "2026-12-22"
    And there are editions of "2026-12-22, 2026-12-21"
    And there is no edition of "2026-12-20"

  Scenario: Stories saved for later, of every edition
    When the owner has "saved" the story "A bakery opens"
    And the owner has "saved" the story "Snow is here"
    And the owner has "passed" the story "Snow is coming"
    Then the saved stories are "Snow is here, A bakery opens"

  Scenario: A saved story is read
    Given the owner has "saved" the story "A bakery opens"
    When the owner has "read" the story "A bakery opens"
    Then there are no saved stories

  Scenario: It is taken back
    Given the owner has "saved" the story "A bakery opens"
    When the owner takes back what was done with the story "A bakery opens"
    Then there are no saved stories

  Scenario: A story that is in no edition
    When the owner saves a story that is in no edition
    Then the story is not found
