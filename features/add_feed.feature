Feature: Add a feed
  In order to follow a news site
  As the owner
  I want to add its feed as a source

  Rules:
    - A source's name is lowercase letters and digits, starting with a letter, at most 30
      characters. Names are unique: rules pick a source's items by it.
    - A feed's URL is an http or https URL.
    - A source is fetched every 5 minutes to 7 days, and keeps 1 to 1000 items.
    - A new feed is on. It does not announce yet: its first fetch only fills the store, so it does
      not announce everything its feed holds.
    - A feed's items take their page from their link, unless the feed says to take it from their
      guid (a torrent site, whose link is the .torrent file).

  Scenario: A feed is added
    When the owner adds the feed "telex" at "https://telex.hu/rss"
    Then the source "telex" is followed
    And it is on, and not announcing yet

  Scenario: A torrent site's items take their page from their guid
    When the owner adds the feed "nyaa" at "https://nyaa.si/?page=rss&c=1_2&f=2", its items' page in their guid
    Then the source "nyaa" is followed
    And the feed of "nyaa" is read taking its items' page from their guid

  Scenario: A name that is taken is refused
    Given the owner added the feed "telex" at "https://telex.hu/rss"
    When the owner adds the feed "telex" at "https://telex.hu/other"
    Then the feed is refused: the name is taken
    And only one feed is followed

  Scenario Outline: Values that are not a feed's are refused
    When the owner adds the feed "<name>" at "<url>", fetched every <seconds> seconds, keeping <keep> items
    Then the feed is refused: <reason>
    And no feed is followed

    Examples:
      | name  | url                  | seconds | keep | reason                    |
      | Telex | https://telex.hu/rss | 1800    | 200  | the name is invalid       |
      | 444   | https://444.hu/feed  | 1800    | 200  | the name is invalid       |
      | telex | ftp://telex.hu/rss   | 1800    | 200  | the URL is invalid        |
      | telex | https://telex.hu/rss | 299     | 200  | the interval is invalid   |
      | telex | https://telex.hu/rss | 1800    | 0    | the keep count is invalid |
      | films | https://ncore.pro/rss.php?key=fake | 900 | 200 | the URL is invalid |
