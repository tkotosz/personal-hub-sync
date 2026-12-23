-- The coded source `teletal`: the weekly menus of Teletál, a meal delivery, off until the owner switches it on, looked
-- at once a day. Its first fetch announces nothing.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-00000000000d', 'teletal', 'teletal', false, 86400, 200, NULL, 'link', false, now());

-- The menu of each week (2027-W01) not over yet: its lines, and the version of the file they were read from.
CREATE TABLE teletal_menus (
    week text PRIMARY KEY,
    version text NOT NULL,
    dishes jsonb NOT NULL
);

-- The details of the dishes somebody looked at: asked of Teletál once, kept until the week is over or its menu changes.
CREATE TABLE teletal_details (
    week text NOT NULL,
    day integer NOT NULL,
    code text NOT NULL,
    courses jsonb NOT NULL,
    PRIMARY KEY (week, day, code)
);
