-- The films of the cinema schedule that opened before this week: it lists two years. The calendar has none of them; a
-- movie the owner waits for has its opening day from here. The schedule may list one twice, so there is no key.
CREATE TABLE cinema_past_films (
    day date NOT NULL,
    original_title text NOT NULL,
    hungarian_title text,
    genres jsonb NOT NULL,
    distributor text NOT NULL,
    age_rating text,
    imdb_id text
);

-- The schedule taken in last is read once more, which fills the table.
UPDATE sources SET state = state - 'edition' WHERE name = 'hucinema';
