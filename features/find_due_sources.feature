Feature: Find the sources due
  In order to fetch each source as often as it asks
  As the schedule
  I want the sources whose time has come

  Rules:
    - A source that is on is due when it was never fetched, or its interval has passed since its
      last fetch, whether that fetch worked or not.
    - A source that is off is never due, unless the owner asked to fetch it (an export source's
      "Fetch now": IMDb prepares an export for minutes, so the schedule makes it).

  Background:
    Given the owner added the feed "telex" at "https://telex.hu/rss"

  Scenario: A new source is due at once
    Then the sources due are "telex"

  Scenario: A source is due again once its interval has passed
    Given the source "telex" was fetched
    When 1799 seconds pass
    Then no source is due
    When 1 second passes
    Then the sources due are "telex"

  Scenario: A fetch that failed counts as a fetch
    Given the feed of "telex" is gone
    And the source "telex" was fetched
    Then no source is due

  Scenario: A fetch asked for is due at once, even when the source is off
    Given the source "telex" was fetched
    When the owner asks to fetch "imdb"
    Then the sources due are "imdb"
    When the source "imdb" is fetched
    Then no source is due

  Scenario: A source that is off is never due
    Given the owner switched the source "telex" off
    Then no source is due
