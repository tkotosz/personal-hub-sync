Feature: Show a dish on Teletál's menu
  In order to choose my lunch by its photo, calories and ingredients
  As the owner
  I want the details of a dish when I look at it, without asking Teletál more than needed

  Rules:
    - Teletál is asked for a dish the first time somebody looks at it. The answer is kept until the week is over or
      its menu changes.
    - A problem is not kept: the next look asks again.
    - Teletál is asked only for a dish on a menu kept.

  # The day is Wednesday, 2026-12-16: week 51. Each menu here has one dish: L1 on Monday.
  Background:
    Given Teletál has published the menu of "2026-W52" with "Corn soup"
    And Teletál's menus were fetched

  Scenario: A dish looked at twice is asked for once
    When somebody looks at the dish "L1" of day 1 in "2026-W52"
    Then its details are shown
    When somebody looks at the dish "L1" of day 1 in "2026-W52"
    Then its details are shown
    And Teletál was asked for "2026-W52 1:L1"

  Scenario: Teletál is down for a while
    Given Teletál is down
    When somebody looks at the dish "L1" of day 1 in "2026-W52"
    Then the problem "Teletál did not answer" is shown
    Given Teletál is up again
    When somebody looks at the dish "L1" of day 1 in "2026-W52"
    Then its details are shown

  Scenario: The menu changed since
    When somebody looks at the dish "L1" of day 1 in "2026-W52"
    Given Teletál has published the menu of "2026-W52" with "Tomato soup"
    And Teletál's menus were fetched
    When somebody looks at the dish "L1" of day 1 in "2026-W52"
    Then Teletál was asked for "2026-W52 1:L1, 2026-W52 1:L1"

  Scenario Outline: Not on a menu
    When somebody looks at the dish "<code>" of day <day> in "<week>"
    Then there is no such dish
    And Teletál was asked for ""

    Examples:
      | code | day | week     |
      | L2   | 1   | 2026-W52 |
      | L1   | 2   | 2026-W52 |
      | L1   | 1   | 2026-W53 |
      | L1   | 1   | tomorrow |
