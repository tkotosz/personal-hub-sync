-- The coded source `movies`: the movies on the owner's IMDb watchlist, found in the cinema calendar and among what
-- `ncore` brought in. Off until the owner switches it on, looked at hourly and whenever a rule asks for it. Its first
-- fetch announces nothing.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-00000000000c', 'movies', 'movies', false, 3600, 200, NULL, 'link', false, now());

-- The movies on the watchlist, read with IMDb's export, and what was found out about each: its titles (`names`:
-- [{"title", "shared"}]), the day it opens in Hungary (2027-01-07) and the first upload found.
CREATE TABLE waited_movies (
    imdb_id text PRIMARY KEY,
    title text NOT NULL,
    original_title text NOT NULL,
    year integer,
    hungarian_title text,
    names jsonb NOT NULL,
    titles_at timestamptz,
    opens_on text,
    cinema_title text,
    release text,
    release_url text
);

-- 200 uploads last less than a day, and the watchlist is read once a day: a movie put on it is looked for in days.
UPDATE sources SET keep = 1000 WHERE name = 'ncore' AND keep = 200;

-- The watchlist is exported once more, which fills the table.
UPDATE sources SET state = state - 'watchlistModifiedAt' WHERE name = 'imdb';
