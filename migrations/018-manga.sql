-- The coded source `manga`: new chapters of the manga the owner is reading, from MangaUpdates, off until the owner
-- switches it on, looked at hourly. Its first fetch announces nothing.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-00000000000e', 'manga', 'manga', false, 3600, 200, NULL, 'link', false, now());

-- The manga on the owner's MyAnimeList that are being read, read with the lists, and what was found out about each on
-- MangaUpdates: its series, those to choose from when it is not sure, and the release with the highest chapter.
CREATE TABLE manga (
    id integer PRIMARY KEY,
    title text NOT NULL,
    english_title text,
    names jsonb NOT NULL,
    format text NOT NULL,
    year integer,
    chapters_read integer NOT NULL,
    series jsonb,
    candidates jsonb NOT NULL DEFAULT '[]',
    latest jsonb,
    searched_at timestamptz
);
