Feature: Find the owner's anime among the uploads
  In order to know that an episode can be watched, without a rule for each anime
  As the owner
  I want to be told when an anime of my MyAnimeList comes out

  Rules:
    - Of an anime being watched, every new episode is told, past those watched already.
    - Of a planned anime, only the first upload is told.
    - An episode is told once, however often it is uploaded.
    - Uploads count when they are SubsPlease's or Erai-raws' in 1080p, and no batch of episodes.
    - An upload is found by any title of the anime, also without its season or subtitle when only one series fits.
      Otherwise nothing is told, unless the owner says which anime the name is.
    - The first fetch that works tells nothing.

  Background:
    Given it is "2026-12-20T12:00:00Z"
    And MyAnimeList knows the anime
      | id | title                    | english       | format | starts     | list     | watched |
      | 1  | Hoshi no Minato          | Harbor Stars  | tv     | 2026-10-04 | watching | 9       |
      | 2  | Suishou no Hana          | Crystal Bloom | tv     | 2026-12-26 | planned  | 0       |
      | 3  | Garasu Suisei 2nd Season |               | tv     | 2026-10-11 | watching | 0       |
      | 4  | Kumo no Fune             |               | tv     | 2026-10-02 |          | 0       |
      | 5  | Tetsu no Niwa            |               | tv     | 2027-04    | planned  | 0       |
      | 6  | Yuki Machi               | Snow Town     | movie  | 2026-05-01 | planned  | 0       |
    And the anime were looked for

  Scenario: A new episode of an anime being watched
    When "[SubsPlease] Hoshi no Minato - 10 (1080p) [A1B2C3D4].mkv" is uploaded
    Then of the anime "Harbor Stars, episode 10" is told

  Scenario: The English title is found too, however it is written
    When "[SubsPlease] Harbor-Stars! - 10 (1080p) [A1B2C3D4].mkv" is uploaded
    Then of the anime "Harbor Stars, episode 10" is told

  Scenario: An episode watched already is not told
    When "[SubsPlease] Hoshi no Minato - 09 (1080p) [A1B2C3D4].mkv" is uploaded
    Then nothing is told of the anime

  Scenario: A corrected upload of the same episode is not told again
    Given "[SubsPlease] Hoshi no Minato - 10 (1080p) [A1B2C3D4].mkv" was uploaded
    When "[SubsPlease] Hoshi no Minato - 10v2 (1080p) [B1B2C3D4].mkv" is uploaded
    Then nothing is told of the anime

  Scenario: A name one group shortened is found by the full title of the other
    Given "[SubsPlease] Suishou - 01 (1080p) [A1B2C3D4].mkv" was uploaded
    When "[Erai-raws] Suishou no Hana - 01 [1080p CR WEB-DL AVC AAC][MultiSub][A1B2C3D4]" is uploaded
    Then of the anime "Crystal Bloom, episode 1" is told

  Scenario: The same episode of the other group is not told again
    Given "[SubsPlease] Hoshi no Minato - 10 (1080p) [A1B2C3D4].mkv" was uploaded
    When "[Erai-raws] Hoshi no Minato - 10 [1080p CR WEB-DL AVC AAC][MultiSub][A1B2C3D4]" is uploaded
    Then nothing is told of the anime

  Scenario Outline: Uploads that do not count
    When "<upload>" is uploaded
    Then nothing is told of the anime

    Examples:
      | upload                                                 |
      | [SubsPlease] Hoshi no Minato - 10 (480p) [A1B2C3D4]    |
      | [OtherGroup] Hoshi no Minato - 10 (1080p) [A1B2C3D4]   |
      | [SubsPlease] Hoshi no Minato (01-12) (1080p) [Batch]   |
      | [SubsPlease] Kumo no Fune - 10 (1080p) [A1B2C3D4]      |

  Scenario: Only the first episode of a planned anime is told
    Given "[SubsPlease] Suishou no Hana - 01 (1080p) [A1B2C3D4].mkv" was uploaded
    When "[SubsPlease] Suishou no Hana - 02 (1080p) [A1B2C3D4].mkv" is uploaded
    Then nothing is told of the anime

  Scenario: A planned anime the owner starts to watch: the first episode is not told twice, the next one is
    Given "[SubsPlease] Suishou no Hana - 01 (1080p) [A1B2C3D4].mkv" was uploaded
    And the owner is now watching "Crystal Bloom"
    When "[SubsPlease] Suishou no Hana - 02 (1080p) [A1B2C3D4].mkv" is uploaded
    Then of the anime "Crystal Bloom, episode 2" is told

  Scenario: A planned movie
    When "[SubsPlease] Yuki Machi (1080p) [A1B2C3D4].mkv" is uploaded
    Then of the anime "Snow Town" is told

  Scenario: A season uploaded without its number, counted on from the first one
    When "[SubsPlease] Garasu Suisei - 23 (1080p) [A1B2C3D4].mkv" is uploaded
    Then of the anime "Garasu Suisei 2nd Season, episode 23" is told

  Scenario: An anime that starts in months is not the one uploaded now
    When "[SubsPlease] Tetsu no Niwa - 05 (1080p) [A1B2C3D4].mkv" is uploaded
    Then nothing is told of the anime

  Scenario: The owner says which anime a name is
    Given "[SubsPlease] Starport - 10 (1080p) [A1B2C3D4].mkv" was uploaded
    When the owner says that "Starport" is "Harbor Stars"
    And the anime are looked for
    Then of the anime "Harbor Stars, episode 10" is told

  Scenario: A name nothing was uploaded under can't be chosen
    When the owner says that "Nowhere" is "Harbor Stars"
    Then the name is refused

  Scenario: Without the anime of MyAnimeList there is nothing to look for
    Given MyAnimeList knows no anime
    When the anime are looked for
    Then the source "anime" has the problem "The anime on your MyAnimeList are not known yet"
