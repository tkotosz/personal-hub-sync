Feature: Write a note
  In order to keep a thought
  As the owner
  I want to write a note

  Rules:
    - A note's text is 1 to 500 characters, and not only spaces. Any other text is refused, and no
      note is kept.
    - A note written is announced (sync.note.created), so other services can react.

  Scenario: A note is kept and announced
    When the owner writes "Buy bread"
    Then the note "Buy bread" is kept
    And it is announced

  Scenario: An empty text is refused
    When the owner writes ""
    Then the note is refused
    And nothing is kept

  Scenario: A text of only spaces is refused
    When the owner writes "   "
    Then the note is refused
    And nothing is kept

  Scenario: A text of 500 characters is a note, one of 501 is not
    When the owner writes a text of 501 characters
    Then the note is refused
    And nothing is kept
    When the owner writes a text of 500 characters
    Then a note is kept
