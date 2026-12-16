Feature: Fetch the owner's MyAnimeList lists
  In order to have the owner's anime and manga in the hub the day after they change on MyAnimeList
  As the schedule
  I want the entries changed since the last fetch, each change announced

  Rules:
    - Each fetch reads the anime and the manga list from the newest change the last fetch saw (the
      whole lists the first time).
    - An entry changed on MyAnimeList is a new item, announced (sync.item.received); an entry
      seen before unchanged is not.
    - The first fetch that works only fills the store, as for any source.

  Background:
    Given on MyAnimeList the anime "Quiet Harbor" is watching, scored 8, at episode 10, changed at "2026-12-10T10:00:00+00:00"
    And on MyAnimeList the manga "Iron Garden" is reading, scored 0, at chapter 40, changed at "2026-12-09T08:00:00+00:00"

  Scenario: The first fetch reads both lists and announces nothing
    When myanimelist is fetched
    Then the items of "myanimelist" are "Quiet Harbor, Iron Garden"
    And nothing is announced
    And MyAnimeList was asked for "anime since ever, manga since ever"

  Scenario: A changed entry is announced
    Given myanimelist was fetched
    And on MyAnimeList the anime "Quiet Harbor" is completed, scored 9, at episode 12, changed at "2026-12-16T09:00:00+00:00"
    When myanimelist is fetched
    Then "Quiet Harbor" are announced
    And MyAnimeList was asked for "anime since 2026-12-10T10:00:00+00:00, manga since 2026-12-09T08:00:00+00:00"

  Scenario: Nothing changed, nothing announced
    Given myanimelist was fetched
    When myanimelist is fetched
    Then nothing is announced
