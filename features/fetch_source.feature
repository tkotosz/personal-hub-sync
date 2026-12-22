Feature: Fetch a source
  In order to bring a source's new items into the hub
  As the schedule, or the owner asking
  I want a source read, its new items kept and announced

  Rules:
    - An item is new when the source's id for it was not seen from that source before.
    - The first fetch that works after a source was added only fills the store: it announces
      nothing. From then on each new item is announced (sync.item.received), the oldest first.
    - Only the newest items up to the source's keep count stay, and every item its feed still
      lists: one dropped while still listed would come back as new.
    - A fetch that fails keeps the problem in the source's status, with what to do about it, and
      keeps nothing. The next fetch that works ends the failing; the last problem stays readable.
    - A source that starts to fail is announced to the hub, and so is its working again; the failed
      fetches between are not.
    - A feed that keeps failing for a day is told to the owner (a push), once for the whole failing
      streak; a site down for an hour is not.

  Feeds list their items newest first, as feeds do.

  Background:
    Given the owner added the feed "telex" at "https://telex.hu/rss"

  Scenario: The first fetch only fills the store
    Given the feed of "telex" lists "B, A"
    When the source "telex" is fetched
    Then the items of "telex" are "B, A"
    And nothing is announced
    And the source "telex" is announcing

  Scenario: Later fetches announce the new items, the oldest first
    Given the feed of "telex" lists "B, A"
    And the source "telex" was fetched
    And the feed of "telex" lists "D, C, B, A"
    When the source "telex" is fetched
    Then "C, D" are announced
    And the items of "telex" are "D, C, B, A"

  Scenario: An item seen before is not new again
    Given the feed of "telex" lists "B, A"
    And the source "telex" was fetched
    When the source "telex" is fetched
    Then nothing is announced
    And the items of "telex" are "B, A"

  Scenario: Only the newest items up to the keep count stay
    Given the source "telex" keeps 2 items
    And the feed of "telex" lists "B, A"
    And the source "telex" was fetched
    And the feed of "telex" lists "D, C"
    When the source "telex" is fetched
    Then the items of "telex" are "D, C"

  Scenario: Items the feed still lists stay beyond the keep count
    Given the source "telex" keeps 2 items
    And the feed of "telex" lists "C, B, A"
    When the source "telex" is fetched
    Then the items of "telex" are "C, B, A"

  Scenario: A fetch that fails keeps the problem
    Given the feed of "telex" is gone
    When the source "telex" is fetched
    Then the source "telex" is failing since its last fetch
    And its last problem says "The feed is not at this address any more (HTTP 404)"
    And no item of "telex" is kept
    And the hub is told "telex failed"

  Scenario: A fetch that fails again is not announced again
    Given the feed of "telex" is gone
    And the source "telex" was fetched
    When the source "telex" is fetched
    Then the hub is told "telex failed"

  Scenario: A fetch that works ends the failing
    Given the feed of "telex" is gone
    And the source "telex" was fetched
    And the feed of "telex" lists "A"
    When the source "telex" is fetched
    Then the source "telex" is not failing
    And its last problem says "The feed is not at this address any more (HTTP 404)"
    And the hub is told "telex failed, telex recovered"

  Scenario: Fetches that work say nothing of the source
    Given the feed of "telex" lists "A"
    And the source "telex" was fetched
    When the source "telex" is fetched
    Then the hub is told ""

  Scenario: A feed failing for a day is told to the owner once
    Given the feed of "telex" is gone
    And the source "telex" was fetched
    And a day passed
    When the source "telex" is fetched
    Then the owner is told "telex: The feed is not at this address any more (HTTP 404)"
    When the source "telex" is fetched
    Then the owner was told only once

  Scenario: A feed failing for less than a day is not told
    Given the feed of "telex" is gone
    And the source "telex" was fetched
    When the source "telex" is fetched
    Then the owner was told nothing

  Scenario: A source not followed is not fetched
    When a source that is not followed is fetched
    Then the source is not found

  Scenario: Only later nCore uploads are announced
    Given nCore lists "Night.Crossing"
    When the source "ncore" is fetched
    Then the items of "ncore" are "Night.Crossing"
    And nothing is announced
    Given nCore lists "Paper.Kites"
    When the source "ncore" is fetched
    Then "Paper.Kites" are announced
