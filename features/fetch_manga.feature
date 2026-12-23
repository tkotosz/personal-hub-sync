Feature: Tell of new chapters of the manga the owner is reading
  In order to read a new chapter soon after it is out, whichever app I read it in
  As the owner
  I want to be told when a manga I am reading on MyAnimeList has a new chapter in English

  Rules:
    - Told is a whole chapter with a higher number than any known before. The same chapter from another group is not
      told again, nor is the rest of a chapter that came in parts.
    - Several new chapters at once are told together.
    - What is out when a manga is first looked at is not told.
    - How far the owner is does not matter: MangaUpdates may count the chapters differently.
    - A manga is found on MangaUpdates by its titles, accents, capitals and punctuation aside. Of two with the same
      title it is the one that started in the same year. A novel is never taken for a comic.
    - One that is not found surely is never guessed: the owner chooses. It is searched for again after a week.
    - A manga not being read any more is not told of.

  Background:
    Given it is "2026-12-20T12:00:00Z"
    And the owner is reading
      | id | title           | english         | format | year | read |
      | 1  | Tetsu no Niwa   | Iron Garden     | manhwa | 2022 | 40   |
      | 2  | Kumo no Fune    |                 | manga  | 2020 | 12   |
    And MangaUpdates knows
      | id  | title                    | type   | year |
      | 101 | Iron Garden              | Manhwa | 2022 |
      | 102 | Iron Garden (Novel)      | Novel  | 2019 |
      | 103 | Kumo no Fune             | Manga  | 1998 |
      | 104 | Kumo no fune! (Team Oak) | Manga  | 2020 |
    And "Example Scans" released chapter "50" of 101
    And "Example Scans" released chapter "12" of 104
    And the manga were looked at

  Scenario: A new chapter, and the same one from another group
    When "Example Scans" released chapter "51" of 101
    And the manga are looked at
    Then of the manga "Iron Garden - chapter 51" is told
    When "Late Scans" released chapter "51" of 101
    And "Late Scans" released chapter "44" of 101
    And the manga are looked at
    Then nothing is told of the manga

  Scenario: Two with the same title
    When "Example Scans" released chapter "77" of 103
    And "Example Scans" released chapter "13" of 104
    And the manga are looked at
    Then of the manga "Kumo no Fune - chapter 13" is told

  Scenario: A chapter in parts
    When "Example Scans" released chapter "51a" of 101
    And the manga are looked at
    Then of the manga "Iron Garden - chapter 51" is told
    When "Example Scans" released chapter "51b" of 101
    And the manga are looked at
    Then nothing is told of the manga

  Scenario: Several at once
    When "Example Scans" released chapter "51" of 101
    And "Example Scans" released chapter "52-53" of 101
    And the manga are looked at
    Then of the manga "Iron Garden - chapters 51-53" is told

  Scenario: What has no chapter number is not told
    When "Example Scans" released chapter "Afterword" of 101
    And the manga are looked at
    Then nothing is told of the manga

  Scenario: A wrong number is corrected
    Given "Example Scans" released chapter "510" of 101
    And the manga were looked at
    When the last release of 101 is corrected to "51"
    And "Example Scans" released chapter "52" of 101
    And the manga are looked at
    Then of the manga "Iron Garden - chapter 52" is told

  Scenario: One not found surely is chosen by the owner
    Given the owner is reading
      | id | title      | english | format | year | read |
      | 3  | Hoshi Umi  |         | manga  | 2021 | 1    |
    And MangaUpdates knows
      | id  | title             | type  | year |
      | 105 | Hoshi to Umi      | Manga | 2021 |
      | 106 | Hoshi (Novel)     | Novel | 2021 |
    And "Example Scans" released chapter "5" of 105
    When the manga are looked at
    Then "Hoshi Umi" is not found, with "Hoshi to Umi" to choose from
    When the owner chooses 106 for "Hoshi Umi"
    Then the choice is refused
    When the owner chooses 105 for "Hoshi Umi"
    And the manga are looked at
    Then nothing is told of the manga
    And "Hoshi Umi" is "Hoshi to Umi" on MangaUpdates, at chapter "5"
    When "Example Scans" released chapter "6" of 105
    And the manga are looked at
    Then of the manga "Hoshi Umi - chapter 6" is told

  Scenario: One not found is searched for again after a week
    Given the owner is reading
      | id | title      | english | format | year | read |
      | 3  | Hoshi Umi  |         | manga  | 2021 | 1    |
    And the manga were looked at
    When the manga are looked at
    Then MangaUpdates was asked for ""
    When 7 days pass
    And the manga are looked at
    Then MangaUpdates was asked for "Hoshi Umi"

  Scenario: Not being read any more
    Given the owner is reading
      | id | title           | english         | format | year | read |
      | 2  | Kumo no Fune    |                 | manga  | 2020 | 12   |
    When "Example Scans" released chapter "51" of 101
    And the manga are looked at
    Then nothing is told of the manga

  Scenario: MangaUpdates does not answer
    Given "Example Scans" released chapter "51" of 101
    When MangaUpdates does not answer
    And the manga are looked at
    Then nothing is told of the manga
    When MangaUpdates answers again
    And the manga are looked at
    Then of the manga "Iron Garden - chapter 51" is told
