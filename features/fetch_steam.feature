Feature: Fetch the owner's Steam games
  In order to have the owner's games and playtime in the hub the day after they change on Steam
  As the schedule
  I want the games played since the last fetch, and the new ones, announced

  Rules:
    - Each fetch reads every game the owner has with its minutes played.
    - A game new to the hub, or played since the last fetch, is a new item, announced
      (sync.item.received); a game not played since is not.
    - The first fetch that works only fills the store, as for any source.

  Background:
    Given on Steam the owner has "Harbor Lights" played 120 minutes
    And on Steam the owner has "Night Crossing" played 0 minutes

  Scenario: The first fetch reads every game and announces nothing
    When steam is fetched
    Then the items of "steam" are "Harbor Lights, Night Crossing"
    And nothing is announced

  Scenario: A game played since is announced
    Given steam was fetched
    And on Steam the owner has "Night Crossing" played 45 minutes
    When steam is fetched
    Then "Night Crossing" are announced

  Scenario: A game bought since is announced
    Given steam was fetched
    And on Steam the owner has "Paper Kites" played 0 minutes
    When steam is fetched
    Then "Paper Kites" are announced

  Scenario: Nothing played, nothing announced
    Given steam was fetched
    When steam is fetched
    Then nothing is announced
