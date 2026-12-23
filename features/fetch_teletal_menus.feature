Feature: Fetch Teletál's menus
  In order to plan my lunches without downloading anything
  As the schedule
  I want the menu of this week and the next four kept, and told when a new week's is out

  Rules:
    - Read are this week's menu and those of the next four weeks. A week not published yet is no problem.
    - A new week is told once, and nothing at the first fetch. A changed menu replaces the last one without a word.
    - When a menu can't be read, the last good one stays.
    - A week over is dropped, with its menu and details. A week is over when it is Monday in Budapest.
    - A changed menu drops the details of its dishes: a code may be another dish now.

  # The day is Wednesday, 2026-12-16: week 51
  Background:
    Given Teletál has published the menu of "2026-W51" with "Bean soup"
    And Teletál has published the menu of "2026-W52" with "Corn soup"

  Scenario: The first fetch fills the menus and tells nothing
    When Teletál's menus are fetched
    Then the menus are "2026-W51: Bean soup, 2026-W52: Corn soup"
    And no new menu is told

  Scenario: Five weeks are read
    Given Teletál has published the menu of "2026-W50" with "Old soup"
    And Teletál has published the menu of "2027-W02" with "Leek soup"
    And Teletál has published the menu of "2027-W03" with "Far soup"
    When Teletál's menus are fetched
    Then the menus are "2026-W51: Bean soup, 2026-W52: Corn soup, 2027-W02: Leek soup"

  Scenario: A new week is told once
    Given Teletál's menus were fetched
    And Teletál has published the menu of "2026-W53" with "Pea soup"
    When Teletál's menus are fetched
    Then the menu of "2026-W53" is told
    When Teletál's menus are fetched the next day
    Then no new menu is told

  Scenario: A changed menu
    Given Teletál's menus were fetched
    And Teletál has published the menu of "2026-W52" with "Tomato soup"
    When Teletál's menus are fetched
    Then the menus are "2026-W51: Bean soup, 2026-W52: Tomato soup"
    And no new menu is told

  Scenario: Teletál is down
    Given Teletál's menus were fetched
    And Teletál is down
    When Teletál's menus are fetched
    Then the menus are "2026-W51: Bean soup, 2026-W52: Corn soup"
    And the source teletal has the problem "Teletál did not answer"

  Scenario: A week is over
    Given Teletál's menus were fetched
    And 5 days passed
    Then the menus are "2026-W52: Corn soup"
    When Teletál's menus are fetched
    Then the menus are "2026-W52: Corn soup"
