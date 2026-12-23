-- The coded source `anime`: the owner's anime found among what `nyaa` brought in, off until the owner switches it on,
-- looked at hourly and whenever a rule asks for it. Its first fetch announces nothing.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-00000000000b', 'anime', 'anime', false, 3600, 200, NULL, 'link', false, now());

-- The anime on the owner's MyAnimeList (watching, planned) and those of the seasons around now, read with the lists.
-- The dates are as exact as MyAnimeList has them: 2027-01-08, 2027-01 or 2027.
CREATE TABLE anime (
    id integer PRIMARY KEY,
    title text NOT NULL,
    english_title text,
    names jsonb NOT NULL,
    format text NOT NULL,
    starts_on text,
    ends_on text,
    finished boolean NOT NULL,
    list text,
    watched integer NOT NULL
);

-- The names anime are uploaded under, and which anime each is: found by its titles, chosen by the owner, or not known.
CREATE TABLE anime_release_names (
    name text PRIMARY KEY,
    anime_id integer,
    chosen boolean NOT NULL,
    seen_at timestamptz NOT NULL
);

-- The lists are read hourly instead of daily, so that an anime just added is looked for soon.
UPDATE sources SET fetch_every_seconds = 3600 WHERE name = 'myanimelist' AND fetch_every_seconds = 86400;
