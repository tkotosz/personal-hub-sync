Feature: List the anime the hub can't find among the uploads
  In order not to miss an anime that is uploaded under another name
  As the owner
  I want to see which ones are not found, and the names to choose from

  Rules:
    - Listed is an anime being watched that has been running for 10 days, with no episode found in the last 10.
    - The names to choose from are those uploaded in the last 30 days that belong to no anime known.
    - Nothing is listed until the uploads have been looked at for 10 days.

  Background:
    Given it is "2026-12-01T12:00:00Z"
    And MyAnimeList knows the anime
      | id | title           | english      | format | starts     | list     | watched |
      | 1  | Hoshi no Minato | Harbor Stars | tv     | 2026-10-04 | watching | 0       |
      | 2  | Suishou no Hana |              | tv     | 2026-10-05 | watching | 0       |
      | 3  | Kumo no Fune    |              | tv     | 2026-10-06 | planned  | 0       |
      | 4  | Tetsu no Niwa   |              | tv     | 2026-12-10 | watching | 0       |
    And the anime were looked for

  Scenario: One is found, one is not
    Given 12 days pass
    And "[SubsPlease] Suishou no Hana - 10 (1080p) [A1B2C3D4].mkv" was uploaded
    And "[SubsPlease] Starport - 10 (1080p) [A1B2C3D4].mkv" was uploaded
    Then the anime not found are "Harbor Stars", with the names "Starport"

  Scenario: Too early to tell
    Given 5 days pass
    Then the anime not found are "", with the names ""
