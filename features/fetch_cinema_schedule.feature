Feature: Fetch the Hungarian cinema schedule
  In order to hear of the films I want to see in a Hungarian cinema
  As the schedule
  I want the distributors' weekly schedule kept as the calendar, and what changed in it announced

  Rules:
    - NEW: the film was not in the calendar. MOVED: it opens on another day. The first edition only fills the calendar.
    - OPENS: it opens within 7 days, looked at in every fetch, told once for a film and its day.
    - A film stays the same one when its title is corrected or its IMDb id comes later.
    - An edition with no film to come, or less than half of the last one's, is refused: the calendar stays.
    - A film no longer in the schedule leaves the calendar without a word. A film that was in it less than 60 days
      before its day and comes back is no new one.
    - No new edition for 21 days is a problem.

  # The day is Wednesday, 2026-12-16
  Background:
    Given the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-01-14 | tt9000001 |
      | Paper Boat | 2027-02-04 | tt9000002 |

  Scenario: The first edition fills the calendar, and only what opens soon is told
    Given the cinema schedule lists
      | title      | opens      | imdb      |
      | Last Train | 2026-12-15 | tt9000003 |
      | Snow Owl   | 2026-12-23 | tt9000004 |
      | Night Bus  | 2026-12-24 | tt9000005 |
    When the cinema schedule is fetched
    Then the Hungarian calendar is "Last Train 2026-12-15, Snow Owl 2026-12-23, Night Bus 2026-12-24"
    And of the cinema calendar "OPENS Snow Owl 2026-12-23" is told

  Scenario: A new film
    Given the cinema schedule was fetched
    And the cinema schedule lists
      | title       | opens      | imdb      |
      | Moon Rider  | 2027-01-14 | tt9000001 |
      | Green Comet | 2027-01-21 | tt9000006 |
      | Paper Boat  | 2027-02-04 | tt9000002 |
    When the cinema schedule is fetched
    Then of the cinema calendar "NEW Green Comet 2027-01-21" is told

  Scenario: A film moves to another day
    Given the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-03-11 | tt9000001 |
      | Paper Boat | 2027-02-04 | tt9000002 |
    When the cinema schedule is fetched
    Then of the cinema calendar "MOVED Moon Rider 2027-03-11 (was 2027-01-14)" is told
    And the Hungarian calendar is "Paper Boat 2027-02-04, Moon Rider 2027-03-11"

  Scenario: A film moves there and back again
    Given the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-03-11 | tt9000001 |
    And the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-01-14 | tt9000001 |
    And the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-03-11 | tt9000001 |
    When the cinema schedule is fetched
    Then of the cinema calendar "MOVED Moon Rider 2027-03-11 (was 2027-01-14)" is told

  Scenario: The same edition again tells nothing
    Given the cinema schedule was fetched
    When the cinema schedule is fetched
    Then nothing is told of the cinema calendar

  Scenario: A film opens within 7 days, told once
    Given the cinema schedule was fetched
    And 22 days passed
    When the cinema schedule is fetched
    Then of the cinema calendar "OPENS Moon Rider 2027-01-14" is told
    When the cinema schedule is fetched the next day
    Then nothing more is told of the cinema calendar

  Scenario: A film about to open is told also when the schedule can't be fetched
    Given the cinema schedule was fetched
    And the site of the cinema schedule is down
    And 22 days passed
    When the cinema schedule is fetched
    Then of the cinema calendar "OPENS Moon Rider 2027-01-14" is told
    And the cinema schedule has the problem "filmforgalmazok.hu did not answer"

  Scenario: A corrected title is no new film
    Given the cinema schedule was fetched
    And the cinema schedule lists
      | title          | opens      | imdb      |
      | The Moon Rider | 2027-01-14 | tt9000001 |
      | Paper Boat     | 2027-02-04 | tt9000002 |
    When the cinema schedule is fetched
    Then nothing is told of the cinema calendar
    And the Hungarian calendar is "The Moon Rider 2027-01-14, Paper Boat 2027-02-04"

  Scenario: An IMDb id that comes later makes no new film
    Given the cinema schedule lists
      | title      | opens      | imdb |
      | Moon Rider | 2027-01-14 |      |
    And the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-01-14 | tt9000001 |
    When the cinema schedule is fetched
    Then nothing is told of the cinema calendar

  Scenario: Two films with one IMDb id, a mistake in the schedule, stay two films
    Given the cinema schedule lists
      | title         | opens      | imdb      |
      | Moon Rider    | 2026-12-17 | tt9000001 |
      | Moon Rider II | 2027-02-11 | tt9000001 |
    And the cinema schedule was fetched
    And 7 days passed
    And the cinema schedule lists
      | title         | opens      | imdb      |
      | Moon Rider II | 2027-02-11 | tt9000001 |
    When the cinema schedule is fetched
    Then nothing is told of the cinema calendar
    And the Hungarian calendar is "Moon Rider II 2027-02-11"

  Scenario: A film leaves the schedule and comes back
    Given the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Paper Boat | 2027-02-04 | tt9000002 |
    When the cinema schedule is fetched
    Then nothing is told of the cinema calendar
    And the Hungarian calendar is "Paper Boat 2027-02-04"
    Given the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-01-14 | tt9000001 |
      | Paper Boat | 2027-02-04 | tt9000002 |
    When the cinema schedule is fetched
    Then nothing more is told of the cinema calendar

  Scenario: A film shown again long after is a new one
    Given the cinema schedule was fetched
    And 90 days passed
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Paper Boat | 2027-04-15 | tt9000002 |
    And the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Paper Boat | 2027-04-15 | tt9000002 |
      | Moon Rider | 2027-05-13 | tt9000001 |
    When the cinema schedule is fetched
    Then of the cinema calendar "NEW Moon Rider 2027-05-13" is told

  Scenario: An edition with most films missing is refused
    Given the cinema schedule lists
      | title       | opens      | imdb      |
      | Moon Rider  | 2027-01-14 | tt9000001 |
      | Paper Boat  | 2027-02-04 | tt9000002 |
      | Green Comet | 2027-02-11 | tt9000006 |
    And the cinema schedule was fetched
    And the cinema schedule lists
      | title      | opens      | imdb      |
      | Moon Rider | 2027-03-11 | tt9000001 |
    When the cinema schedule is fetched
    Then nothing is told of the cinema calendar
    And the Hungarian calendar is "Moon Rider 2027-01-14, Paper Boat 2027-02-04, Green Comet 2027-02-11"
    And the cinema schedule has the problem "The cinema schedule has only 1 films to come (the last one had 3)"

  Scenario: No new edition for three weeks
    Given the cinema schedule was fetched
    And 20 days passed
    When the cinema schedule is fetched
    Then the cinema schedule has no problem
    When the cinema schedule is fetched the next day
    Then the cinema schedule has the problem "No new cinema schedule came for 21 days"
