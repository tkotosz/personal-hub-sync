Feature: Delete a feed
  In order to stop following a site
  As the owner
  I want to delete its feed

  Rules:
    - A feed deleted is no longer followed, and every item kept from it goes with it.
    - A coded source (imdb) is not deleted: it is switched off instead.

  Scenario: A feed is deleted with its items
    Given the owner added the feed "telex" at "https://telex.hu/rss"
    And the owner added the feed "hvg" at "https://hvg.hu/rss"
    And the feed of "telex" lists "B, A"
    And the source "telex" was fetched
    When the owner deletes the feed "telex"
    Then the feeds followed are "hvg"
    And no item of "telex" is kept

  Scenario: imdb is no feed, and is not deleted
    When the owner deletes the feed "imdb"
    Then it is refused: imdb is no feed

  Scenario: A feed not followed is not deleted
    When the owner deletes a feed that is not followed
    Then the source is not found
