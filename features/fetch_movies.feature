Feature: Tell of the movies the owner waits for
  In order to see a movie in the cinema or download it, without a rule for each one
  As the owner
  I want to be told when a movie on my IMDb watchlist opens in Hungary, when it can be downloaded, and of its trailers

  Rules:
    - A movie is told 7 days before it opens in Hungary, and on the day, from 8:00.
    - One put on the watchlist later than that is told at once. One that opened already is not told.
    - When the day moves, the new day is told.
    - The first upload to nCore in Hungarian HD is told, once a movie.
    - An upload is found by the movie's exact title, accents, capitals and punctuation aside, with its year one off at
      most. Without a year, only when no other movie has that title.
    - A new official trailer in English or the movie's own language is told, until the movie is in cinemas in Hungary or
      on nCore. Hungarian dubs are not. The trailers a movie has when it is first looked up are not told either.
    - One uploaded within a day of a known one is the same trailer again. One uploaded over 14 days ago is an old one.
    - Trailers are looked up every 3 hours. Of several new ones the latest is told.
    - The first fetch that works tells nothing.

  Background:
    Given it is "2026-12-20T12:00:00Z"
    And the IMDb watchlist has
      | imdb      | title       | type      | year | hungarian     |
      | tt9000001 | Paper Kites | Movie     | 2026 | Papírsárkányok |
      | tt9000002 | River Song  | Movie     | 2027 |               |
      | tt9000003 | Wind Rose   | TV Series | 2026 | Szélrózsa     |
      | tt9000004 | Blue Sky    | Movie     |      | Kék ég        |
    And another movie is called "Kék ég" too
    And the movies were looked for

  Scenario: Seven days before it opens, and on the day
    Given the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2026-12-30 |
    When the movies are looked for at "2026-12-22T12:00:00Z"
    Then nothing is told of the movies
    When the movies are looked for at "2026-12-23T12:00:00Z"
    Then of the movies "Papírsárkányok: opens 2026-12-30" is told
    When the movies are looked for at "2026-12-24T12:00:00Z"
    Then nothing is told of the movies
    When the movies are looked for at "2026-12-30T12:00:00Z"
    Then of the movies "Papírsárkányok: in cinemas" is told
    When the movies are looked for at "2026-12-31T12:00:00Z"
    Then nothing is told of the movies

  Scenario: Not at night
    Given the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2026-12-30 |
    When the movies are looked for at "2026-12-23T06:59:00Z"
    Then nothing is told of the movies
    When the movies are looked for at "2026-12-23T07:00:00Z"
    Then of the movies "Papírsárkányok: opens 2026-12-30" is told

  Scenario: The day moves
    Given the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2026-12-23 |
    And the movies were looked for
    When the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2027-01-07 |
    And the movies are looked for at "2026-12-23T12:00:00Z"
    Then nothing is told of the movies
    When the movies are looked for at "2026-12-31T12:00:00Z"
    Then of the movies "Papírsárkányok: opens 2027-01-07" is told

  Scenario: Put on the watchlist when it opens in 3 days, or has opened
    Given the cinema calendar has
      | imdb      | title         | hungarian | opens      |
      | tt9000005 | The Day Train | Vonat     | 2026-12-23 |
      | tt9000006 | Glass Orchard |           | 2026-12-17 |
    When the IMDb watchlist has
      | imdb      | title         | type  | year | hungarian |
      | tt9000005 | The Day Train | Movie | 2026 |           |
      | tt9000006 | Glass Orchard | Movie | 2026 |           |
    And the movies are looked for
    Then of the movies "Vonat: opens 2026-12-23" is told

  Scenario: A film the calendar has no IMDb number of is found by its title and year
    Given the cinema calendar has
      | imdb | title       | hungarian | opens      |
      |      | River Song! |           | 2026-12-26 |
      |      | Kék ég      |           | 2026-12-24 |
    When the movies are looked for
    Then of the movies "River Song: opens 2026-12-26" is told

  Scenario Outline: The first upload in Hungarian HD, however its title is written
    When "<upload>" is uploaded to nCore as "Film (HUN HD)"
    Then of the movies "<movie>: on nCore" is told
    When "<upload>" is uploaded to nCore as "Film (HUN HD)"
    Then nothing is told of the movies

    Examples:
      | upload                                                      | movie          |
      | Papírsárkányok 1080p [Film (HUN HD)]                        | Papírsárkányok |
      | papirsarkanyok (2026) 2160p UHD BluRay REMUX [Film (HUN HD)] | Papírsárkányok |
      | Paper.Kites.2026.720p.WEB-DL.H.264.HuN-GROUP [Film (HUN HD)] | Papírsárkányok |
      | River.Song.2026.EXTENDED.1080p.BluRay.HuN-GROUP             | River Song     |

  Scenario Outline: Uploads that do not count
    When "<upload>" is uploaded to nCore as "<category>"
    Then nothing is told of the movies

    Examples:
      | upload                                  | category          |
      | Papírsárkányok [Film (HUN SD)]          | Film (HUN SD)     |
      | Paper.Kites.2026.1080p.WEB-DL.H.264-GRP | Film (ENG HD)     |
      | Paper.Kites.1998.1080p.BluRay.HuN-GRP   | Film (HUN HD)     |
      | Paper.Kites.2.2026.1080p.WEB-DL.HuN-GRP | Film (HUN HD)     |
      | Kék ég 1080p                            | Film (HUN HD)     |
      | Szélrózsa 1080p                         | Film (HUN HD)     |

  Scenario: The title it had in the cinemas is remembered
    Given the cinema calendar has
      | imdb      | title      | hungarian   | opens      |
      | tt9000002 | River Song | A folyó dala | 2026-12-21 |
    And the movies were looked for
    And the cinema calendar has no film
    When "A folyó dala 1080p" is uploaded to nCore as "Film (HUN HD)"
    Then of the movies "A folyó dala: on nCore" is told

  Scenario: Titles are asked for once a week, and at once for a new movie
    Then titles were asked for of "tt9000001, tt9000002, tt9000004"
    When the movies are looked for at "2026-12-26T12:00:00Z"
    Then titles were asked for of ""
    When the movies are looked for at "2026-12-27T12:05:00Z"
    Then titles were asked for of "tt9000001, tt9000002, tt9000004"

  Scenario: Without TMDB the cinemas are told all the same, and uploads with a year
    Given the IMDb watchlist has
      | imdb      | title         | type  | year | hungarian |
      | tt9000005 | The Day Train | Movie | 2026 |           |
    And TMDB does not answer
    And the cinema calendar has
      | imdb      | title         | hungarian | opens      |
      | tt9000005 | The Day Train |           | 2026-12-23 |
    When "The.Day.Train.2026.1080p.WEB-DL.HuN-GROUP" is uploaded to nCore as "Film (HUN HD)"
    Then of the movies "The Day Train: opens 2026-12-23, The Day Train: on nCore" is told
    And the source "movies" has the problem "TMDB did not answer"

  Scenario: A new trailer
    Given TMDB has the trailers
      | imdb      | video       | name             | uploaded             | dub |
      | tt9000001 | made-up-001 | Official Trailer | 2026-12-20T14:00:00Z |     |
    When the movies are looked for at "2026-12-20T14:50:00Z"
    Then nothing is told of the movies
    When the movies are looked for at "2026-12-20T15:05:00Z"
    Then of the movies "Papírsárkányok: Official Trailer" is told
    When the movies are looked for at "2026-12-20T19:00:00Z"
    Then nothing is told of the movies

  Scenario: The trailers a movie has already are not told
    Given TMDB has the trailers
      | imdb      | video       | name             | uploaded             | dub |
      | tt9000005 | made-up-001 | Official Trailer | 2026-12-19T14:00:00Z |     |
    When the IMDb watchlist has
      | imdb      | title         | type  | year | hungarian |
      | tt9000005 | The Day Train | Movie | 2026 |           |
    And the movies are looked for
    Then nothing is told of the movies

  Scenario: The same trailer again, a dub, and an old one listed late
    Given TMDB has the trailers
      | imdb      | video       | name             | uploaded             | dub |
      | tt9000001 | made-up-001 | Official Trailer | 2026-12-20T14:00:00Z |     |
    And the movies are looked for at "2026-12-20T16:00:00Z"
    When TMDB has the trailers
      | imdb      | video       | name             | uploaded             | dub |
      | tt9000001 | made-up-001 | Official Trailer | 2026-12-20T14:00:00Z |     |
      | tt9000001 | made-up-002 | IMAX Trailer     | 2026-12-21T13:00:00Z |     |
      | tt9000001 | made-up-003 | Előzetes         | 2026-12-22T14:00:00Z | yes |
      | tt9000001 | made-up-004 | Teaser Trailer   | 2026-12-01T14:00:00Z |     |
    And the movies are looked for at "2026-12-22T16:00:00Z"
    Then nothing is told of the movies

  Scenario: Of several new trailers the latest is told
    Given TMDB has the trailers
      | imdb      | video       | name            | uploaded             | dub |
      | tt9000001 | made-up-002 | Final Trailer   | 2026-12-21T14:00:00Z |     |
      | tt9000001 | made-up-001 | Special Trailer | 2026-12-20T14:00:00Z |     |
    When the movies are looked for at "2026-12-21T16:00:00Z"
    Then of the movies "Papírsárkányok: Final Trailer" is told

  Scenario: No trailer of a movie that can be seen
    Given the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2026-12-21 |
    And "River Song 1080p" was uploaded to nCore
    And TMDB has the trailers
      | imdb      | video       | name             | uploaded             | dub |
      | tt9000001 | made-up-001 | Official Trailer | 2026-12-22T14:00:00Z |     |
      | tt9000002 | made-up-002 | Official Trailer | 2026-12-22T14:00:00Z |     |
    When the movies are looked for at "2026-12-22T16:00:00Z"
    Then nothing is told of the movies
    And trailers were asked for of "tt9000004"
