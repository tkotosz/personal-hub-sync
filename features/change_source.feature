Feature: Change a source
  In order to follow a source the way I want
  As the owner
  I want to switch a source on or off, or change how it is fetched and kept

  Rules:
    - A setting left out stays as it is.
    - The values are checked as when a feed is added; a value refused changes nothing.
    - A feed's new URL starts quiet again: the next fetch that works only fills the store.

  Background:
    Given the owner added the feed "telex" at "https://telex.hu/rss"

  Scenario: A source is switched off
    When the owner switches the source "telex" off
    Then the source "telex" is off

  Scenario: How often and how much is changed
    When the owner sets the source "telex" to be fetched every 3600 seconds, keeping 50 items
    Then the source "telex" is fetched every 3600 seconds, keeping 50 items
    And the source "telex" is on

  Scenario: A value refused changes nothing
    When the owner sets the source "telex" to be fetched every 60 seconds, keeping 50 items
    Then the change is refused: the interval is invalid
    And the source "telex" is fetched every 1800 seconds, keeping 200 items

  Scenario: A new URL starts quiet again
    Given the feed of "telex" lists "A"
    And the source "telex" was fetched
    When the owner moves the source "telex" to "https://telex.hu/rss/new"
    Then the source "telex" is not announcing
    Given the feed of "telex" lists "X, A"
    When the source "telex" is fetched
    Then nothing is announced
    And the source "telex" is announcing

  Scenario: What a feed writes about is said later
    When the owner says that the source "telex" writes about "hungary"
    Then the source "telex" writes about "hungary"

  Scenario: Only a feed writes about something
    When the owner says that the source "imdb" writes about "tech"
    Then it is refused: imdb is no feed

  Scenario: imdb takes no feed URL
    When the owner moves the source "imdb" to "https://example.org/feed"
    Then it is refused: imdb is no feed

  Scenario: A source not followed is not changed
    When the owner switches a source that is not followed off
    Then the source is not found
