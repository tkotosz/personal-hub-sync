Feature: List the movies the owner waits for
  In order to see why a movie was told or not
  As the owner
  I want to see each movie of my watchlist, with when it opens and whether it was found on nCore

  Rules:
    - Listed are the movies on the IMDb watchlist, not its series, by the title shown: the Hungarian one if there is one.
    - A movie taken off the watchlist is not listed any more. What was found out about the others stays.
    - A movie keeps the day it opened. A day to come that is not in the calendar any more is gone.
    - Each has its trailers, the Hungarian dubs too, also when it can be seen already.
    - One that opened before it was put on the watchlist has its day too, for as long as the schedule goes back: two
      years. Nothing is told of it.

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

  Scenario: Movies that opened before they were put on the watchlist
    Given it is "2026-12-20T12:00:00Z"
    And the cinema schedule lists
      | title         | opens      | imdb      |
      | Paper Kites   | 2026-11-26 | tt9000001 |
      | River Song    | 2026-12-03 |           |
      | The Day Train | 2026-12-23 | tt9000005 |
    And the cinema schedule was fetched
    And the movies were looked for
    When the IMDb watchlist has
      | imdb      | title         | type  | year | hungarian      |
      | tt9000001 | Paper Kites   | Movie | 2026 | Papírsárkányok |
      | tt9000002 | River Song    | Movie | 2025 |                |
      | tt9000005 | The Day Train | Movie | 2026 |                |
      | tt9000006 | Glass Orchard | Movie | 2026 |                |
    And the movies are looked for
    Then the movies waited for are
      | title          | opens      | upload |
      | Glass Orchard  |            |        |
      | Papírsárkányok | 2026-11-26 |        |
      | River Song     | 2026-12-03 |        |
      | The Day Train  | 2026-12-23 |        |
    And the Hungarian calendar is "The Day Train 2026-12-23"
    And of the movies "The Day Train: opens 2026-12-23" is told

  Scenario: The trailers of a movie, one that opened too
    Given it is "2026-12-20T12:00:00Z"
    And the IMDb watchlist has
      | imdb      | title       | type  | year | hungarian |
      | tt9000001 | Paper Kites | Movie | 2026 |           |
    And the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2026-12-17 |
    And TMDB has the trailers
      | imdb      | video       | name             | uploaded             | dub |
      | tt9000001 | made-up-002 | Előzetes         | 2026-11-02T14:00:00Z | yes |
      | tt9000001 | made-up-001 | Official Trailer | 2026-11-01T14:00:00Z |     |
    When the movies are looked for
    Then the trailers of "Paper Kites" are "Official Trailer, Előzetes"
