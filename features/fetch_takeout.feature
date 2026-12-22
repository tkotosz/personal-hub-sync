Feature: Fetch the owner's Google Takeouts
  In order to have the photos of the last month in the hub without doing anything
  As the schedule
  I want each Takeout that Google delivers brought into the hub's files and announced

  Rules:
    - An export is whole when nothing came for 6 hours and no part number is missing.
    - Everything that waits goes into one new folder, photos/imports/<day>/, and is one export,
      announced (sync.export.received), the first one too.
    - A move that was interrupted goes on at the next fetch, into the same folder.
    - No export for 70 days is a problem the owner is told of.

  Scenario: The month's only file is brought in
    Given Google delivered "takeout-20270120T060000Z-1-001.zip"
    And 7 hours passed
    When the takeout is fetched
    Then the export of "takeout" at "photos/imports/2026-12-16" with 1 file is announced
    And that folder holds "takeout-20270120T060000Z-1-001.zip"
    And Takeout is empty

  Scenario: Nothing waits
    When the takeout is fetched
    Then no takeout is announced
    And the takeout source works

  Scenario: An export still arriving waits for the next look
    Given Google delivered "takeout-20270120T060000Z-1-001.zip"
    And 5 hours passed
    When the takeout is fetched
    Then no takeout is announced
    And "takeout-20270120T060000Z-1-001.zip" waits in Takeout

  Scenario: Many parts, a large video by itself, and Google's index are one export
    Given Google delivered "takeout-20270120T060000Z-1-001.zip, lake-002.mp4, takeout-20270120T060000Z-1-003.zip, takeout-20270120T055959Z-001.zip"
    And 7 hours passed
    When the takeout is fetched
    Then the export of "takeout" at "photos/imports/2026-12-16" with 4 files is announced

  Scenario: An export with missing parts is left where it is, and the owner is told
    Given Google delivered "takeout-20270120T060000Z-1-001.zip, takeout-20270120T060000Z-1-004.zip"
    And 7 hours passed
    When the takeout is fetched
    Then no takeout is announced
    And the owner is told "takeout: The Google Takeout in Drive is not whole: missing parts 2, 3"
    And "takeout-20270120T060000Z-1-001.zip, takeout-20270120T060000Z-1-004.zip" waits in Takeout

  Scenario: A move that was interrupted goes on
    Given Google delivered "takeout-20270120T060000Z-1-001.zip, takeout-20270120T060000Z-1-002.zip, takeout-20270120T060000Z-1-003.zip"
    And 7 hours passed
    And Drive stops answering after 1 move
    And the takeout was fetched
    When Drive answers again
    And the takeout is fetched the next day
    Then the export of "takeout" at "photos/imports/2026-12-16" with 3 files is announced

  Scenario: An export is announced once
    Given Google delivered "takeout-20270120T060000Z-1-001.zip"
    And 7 hours passed
    And the takeout was fetched
    When the takeout is fetched the next day
    Then no takeout is announced

  Scenario: The next month's export goes into a folder of its own
    Given Google delivered "takeout-20270120T060000Z-1-001.zip"
    And 7 hours passed
    And the takeout was fetched
    And 720 hours passed
    And Google delivered "takeout-20270220T060000Z-1-001.zip"
    And 7 hours passed
    When the takeout is fetched
    Then the export of "takeout" at "photos/imports/2027-01-15" with 1 file is announced

  Scenario: No export for 69 days is still in time
    Given Google delivered "takeout-20270120T060000Z-1-001.zip"
    And 7 hours passed
    And the takeout was fetched
    And 69 days passed
    When the takeout is fetched
    Then the owner is not told anything

  Scenario: No export for 70 days
    Given Google delivered "takeout-20270120T060000Z-1-001.zip"
    And 7 hours passed
    And the takeout was fetched
    And 70 days passed
    When the takeout is fetched
    Then the owner is told "takeout: No Google Takeout came for 70 days"

  Scenario: No export at all since the source is there
    Given 80 days passed
    When the takeout is fetched
    Then the owner is told "takeout: No Google Takeout came for 81 days"
