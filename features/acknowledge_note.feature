Feature: Acknowledge a note
  In order to show an event going out and coming back in
  As the service's own event consumer
  I want to mark a note acknowledged when its "created" event arrives

  Rules:
    - A note is acknowledged once: a repeat of the event keeps the first time.

  Scenario: The event acknowledges the note
    Given the owner wrote "Buy bread"
    When its created event arrives
    Then the note "Buy bread" is acknowledged

  Scenario: A repeat of the event changes nothing
    Given the owner wrote "Buy bread"
    And its created event arrived
    When its created event arrives
    Then the event changed nothing
