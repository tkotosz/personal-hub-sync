Feature: List the anime that start soon
  In order to look forward to the planned ones and to find new ones
  As the owner
  I want to see which anime start, and when

  Rules:
    - The first ones come first. One known to the month only comes after that month's days.
    - One whose month is not known either is not listed.
    - Music videos and advertisements are not listed, unless planned.
    - The anime are those of the last, this and the next season, and those on the owner's list.
    - When MyAnimeList can't be read, those known before stay.

  Background:
    Given it is "2026-12-23T12:00:00Z"
    And MyAnimeList knows the anime
      | id | title           | english       | format | starts     | list    | watched |
      | 1  | Hoshi no Minato | Harbor Stars  | tv     | 2027-01-03 | planned | 0       |
      | 2  | Suishou no Hana | Crystal Bloom | tv     | 2026-12-26 |         | 0       |
      | 3  | Kumo no Fune    |               | movie  | 2027-01    | planned | 0       |
      | 4  | Umi no Uta      |               | music  | 2026-12-25 |         | 0       |
      | 5  | Tetsu no Niwa   |               | tv     | 2027       | planned | 0       |
      | 6  | Yuki Machi      |               | tv     | 2026-12-20 |         | 0       |

  Scenario: Everything that starts
    Then the anime from "2026-12-23" to "2027-01-22" are "Crystal Bloom, Harbor Stars, Kumo no Fune"

  Scenario: Only the planned ones
    Then the planned anime from "2026-12-23" to "2027-01-22" are "Harbor Stars, Kumo no Fune"

  Scenario: Within a week
    Then the anime from "2026-12-23" to "2026-12-30" are "Crystal Bloom"

  Scenario: MyAnimeList can't be read
    Given MyAnimeList does not give its seasons
    Then the anime from "2026-12-23" to "2026-12-30" are "Crystal Bloom"
    And the source "myanimelist" has the problem "MyAnimeList did not answer"
