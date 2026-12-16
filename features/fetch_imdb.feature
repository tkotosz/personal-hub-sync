Feature: Fetch the owner's IMDb account
  In order to have the owner's ratings and watchlist in the hub the day after they change on IMDb
  As the schedule
  I want IMDb checked for changes, and exports made of what changed

  Rules:
    - Each fetch runs IMDb's change check: how many ratings there are, the newest ratings (title,
      score, date), and when the watchlist last changed. Only what changed since the last fetch is
      exported: no change, no export.
    - The ratings are exported at least once a week, whatever the check says (a score changed on
      an older title does not show in the newest ratings).
    - Each export is written to the service's folder in the hub's files and recorded; it is
      announced (sync.export.received), except on the first fetch that works, which announces
      nothing, as a feed's.
    - A login IMDb refuses can only be fixed by the owner: the owner is told at once, once for the
      whole failing streak.

  Background:
    Given IMDb shows 1452 ratings with "A" newest, and the watchlist changed at "2026-12-01T10:00:00Z"

  Scenario: The first fetch exports both and announces nothing
    When imdb is fetched
    Then the ratings and the watchlist are exported
    And they are written to sync/imdb/exports/ in the hub's files
    And no export is announced
    And the source "imdb" is announcing

  Scenario: A day without change exports nothing
    Given imdb was fetched
    When imdb is fetched
    Then nothing is exported

  Scenario: A new rating exports the ratings, announced
    Given imdb was fetched
    And IMDb shows 1453 ratings with "B" newest, and the watchlist changed at "2026-12-01T10:00:00Z"
    When imdb is fetched
    Then only the ratings are exported
    And the ratings export is announced

  Scenario: A changed watchlist exports the watchlist
    Given imdb was fetched
    And IMDb shows 1452 ratings with "A" newest, and the watchlist changed at "2026-12-16T09:00:00Z"
    When imdb is fetched
    Then only the watchlist is exported

  Scenario: The ratings are exported once a week anyway
    Given imdb was fetched
    And 7 days passed
    When imdb is fetched
    Then only the ratings are exported

  Scenario: A refused login tells the owner at once, once
    Given IMDb refuses the login
    When imdb is fetched
    Then nothing is exported
    And the owner is told "imdb: IMDb refused the login: the cookie has expired or was logged out"
    When imdb is fetched
    Then the owner was told only once
