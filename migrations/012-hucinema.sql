-- The coded source `hucinema`: the Hungarian film distributors' weekly schedule, off until the owner switches it on,
-- looked at twice a day. It announces from the start: its first fetch only fills the calendar, but may bring films
-- that open within a week.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-00000000000a', 'hucinema', 'hucinema', false, 43200, 200, NULL, 'link', true, now());

-- The Hungarian cinema calendar. A film the schedule lists no more stays for a while (listed = false), so that it is
-- not taken for a new one when it is listed again.
CREATE TABLE cinema_films (
    key text PRIMARY KEY,
    day date NOT NULL,
    original_title text NOT NULL,
    hungarian_title text,
    genres jsonb NOT NULL,
    distributor text NOT NULL,
    age_rating text,
    imdb_id text,
    listed boolean NOT NULL,
    opening_told date
);

-- TMDB knows hardly any Hungarian opening: its calendar is for the US only from now on.
DELETE FROM cinema_calendars WHERE region = 'HU';
