Feature: Make the morning edition
  In order to know what happened since yesterday morning in a few minutes
  As the owner
  I want the most important stories of the day picked for me at 8:00

  Rules:
    - An edition has what came between 8:00 in Budapest the day before and 8:00 on its day.
    - The more papers wrote about a story, the higher it stands. It is in the edition once, with the other papers named.
    - Each section has its share: 6 stories from Hungary, 5 from the world, 4 of tech, 3 of the owner's interests, 6
      videos and 3 films. What a section does not fill stays empty.
    - Articles somebody paid for are left out, and so are the articles of a feed without a topic.
    - The sections are mixed, so that the edition does not start with six stories of one kind.
    - It is made once. The owner is told that it is out, unless it is more than two hours late.
    - When the articles can't be compared, it is made ten minutes later without that.

  Background:
    Given it is "2026-12-20T09:00:00Z"
    And the owner follows the papers
      | name  | topic     |
      | north | hungary   |
      | south | hungary   |
      | globe | world     |
      | bytes | tech      |
      | wheel | interests |
      | shop  | none      |

  Scenario: A story in several papers comes first, once
    Given at "2026-12-20T18:00:00Z" the papers wrote
      | paper | title                        |
      | north | The bridge is closed         |
      | north | A bakery opens               |
      | south | Traffic stops at the bridge  |
      | south | Snow is coming               |
      | globe | Bridge trouble in a far city |
      | globe | An island votes              |
      | shop  | A lamp on sale               |
    When the morning edition is made at "2026-12-21T07:01:00Z"
    Then the edition of "2026-12-21" has the stories
      | section | title                       | also in      |
      | hungary | Traffic stops at the bridge | north, globe |
      | hungary | Snow is coming              |              |
      | world   | An island votes             |              |
      | hungary | A bakery opens              |              |
    And the owner is told of the edition of "2026-12-21"

  Scenario: What came before or after its time is in another edition
    Given at "2026-12-20T06:59:00Z" the papers wrote
      | paper | title       |
      | north | Yesterday's |
    And at "2026-12-21T06:59:00Z" the papers wrote
      | paper | title   |
      | north | Today's |
    And at "2026-12-21T07:00:00Z" the papers wrote
      | paper | title      |
      | north | Tomorrow's |
    When the morning edition is made at "2026-12-21T07:01:00Z"
    Then the edition of "2026-12-21" has the stories
      | section | title   | also in |
      | hungary | Today's |         |

  Scenario: Each section has its share, and what was left out is counted
    Given at "2026-12-20T18:00:00Z" the papers wrote 9 articles in "north" and 2 in "globe"
    When the morning edition is made at "2026-12-21T07:01:00Z"
    Then the edition of "2026-12-21" shows 6 of 9 stories from "hungary"
    And the edition of "2026-12-21" shows 2 of 2 stories from "world"

  Scenario: An article somebody paid for is left out
    Given at "2026-12-20T18:00:00Z" the papers wrote
      | paper | title            | category |
      | north | Buy this now     | PR-cikk  |
      | north | A holiday to win | (x)      |
      | north | Snow is coming   | Weather  |
    When the morning edition is made at "2026-12-21T07:01:00Z"
    Then the edition of "2026-12-21" has the stories
      | section | title          | also in |
      | hungary | Snow is coming |         |

  Scenario: Videos and films that open on the day
    Given at "2026-12-20T18:00:00Z" the channels uploaded
      | channel      | title       |
      | Example Ride | First ride  |
      | Example Ride | Second ride |
      | Example Talk | A long talk |
    And the cinema calendar has
      | imdb      | title       | hungarian | opens      |
      | tt9000001 | Paper Kites |           | 2026-12-21 |
      |           | River Song  |           | 2026-12-21 |
      | tt9000005 | Day Train   |           | 2026-12-28 |
    When the morning edition is made at "2026-12-21T07:01:00Z"
    Then the edition of "2026-12-21" has the stories
      | section | title       | also in |
      | videos  | A long talk |         |
      | cinema  | Paper Kites |         |
      | videos  | Second ride |         |
      | cinema  | River Song  |         |
      | videos  | First ride  |         |

  Scenario: The articles can't be compared
    Given at "2026-12-20T18:00:00Z" the papers wrote
      | paper | title                       |
      | north | The bridge is closed        |
      | south | Traffic stops at the bridge |
      | south | Snow is coming              |
    And the articles can't be compared
    When the morning edition is made at "2026-12-21T07:01:00Z"
    Then there is no edition of "2026-12-21"
    When the morning edition is made at "2026-12-21T07:10:00Z"
    Then the edition of "2026-12-21" shows 3 of 3 stories from "hungary"

  Scenario: It is made once
    Given at "2026-12-20T18:00:00Z" the papers wrote
      | paper | title          |
      | north | Snow is coming |
    And the morning edition was made at "2026-12-21T07:01:00Z"
    When the morning edition is made at "2026-12-21T07:02:00Z"
    Then no edition is due
    And the owner was told of one edition

  Scenario: A late edition is made without telling
    Given at "2026-12-20T18:00:00Z" the papers wrote
      | paper | title          |
      | north | Snow is coming |
    When the morning edition is made at "2026-12-21T09:00:00Z"
    Then the edition of "2026-12-21" shows 1 of 1 stories from "hungary"
    And the owner was told of no edition

  Scenario: Many articles are compared a few at a time
    Given at "2026-12-20T18:00:00Z" the papers wrote 40 articles in "north" and 0 in "globe"
    When the articles are compared once
    Then 32 articles were compared, and more are to come
    When the articles are compared once
    Then 8 articles were compared, and no more are to come
