Feature: List the movies the owner waits for
  In order to see why a movie was told or not
  As the owner
  I want to see each movie of my watchlist, with when it opens and whether it was found on nCore

  Rules:
    - Listed are the movies on the IMDb watchlist, not its series, by the title shown: the Hungarian one if there is one.
    - A movie taken off the watchlist is not listed any more. What was found out about the others stays.
    - A movie keeps the day it opened. A day to come that is not in the calendar any more is gone.

  Scenario: What is known of each
    Given it is "2026-12-20T12:00:00Z"
    And the IMDb watchlist has
      | imdb      | title         | type      | year | hungarian      |
      | tt9000001 | Paper Kites   | Movie     | 2026 | Papírsárkányok |
      | tt9000002 | River Song    | Movie     | 2027 |                |
      | tt9000003 | Wind Rose     | TV Series | 2026 |                |
      | tt9000005 | The Day Train | Movie     | 2026 |                |
    And the cinema calendar has
      | imdb      | title         | hungarian | opens      |
      | tt9000001 | Paper Kites   |           | 2026-12-17 |
      | tt9000005 | The Day Train |           | 2026-12-23 |
    And "Paper.Kites.2026.1080p.HuN-GROUP" was uploaded to nCore
    When the cinema calendar has no film
    And the IMDb watchlist has
      | imdb      | title         | type  | year | hungarian      |
      | tt9000001 | Paper Kites   | Movie | 2026 | Papírsárkányok |
      | tt9000005 | The Day Train | Movie | 2026 |                |
    And the movies are looked for
    Then the movies waited for are
      | title          | opens      | upload                           |
      | Papírsárkányok | 2026-12-17 | Paper.Kites.2026.1080p.HuN-GROUP |
      | The Day Train  |            |                                  |
