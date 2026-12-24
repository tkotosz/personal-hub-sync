-- What a feed writes about: which section of the morning edition its articles are for; 'none': not in it.
ALTER TABLE sources ADD COLUMN topic TEXT NOT NULL DEFAULT 'none';
UPDATE sources SET topic = 'hungary' WHERE kind = 'feed' AND name IN ('telex', 'hvg', 'hu444', 'hu24');

-- The meaning of an article, from the platform's embedder: what articles about the same story are found by.
CREATE TABLE item_meanings (
    item_id uuid PRIMARY KEY REFERENCES items (id) ON DELETE CASCADE,
    model TEXT NOT NULL,
    direction real[] NOT NULL
);

CREATE INDEX items_by_first_seen ON items (first_seen_at);

-- The morning editions, kept for good: a story is a copy, so it stays when its item goes. `found` is how many stories
-- there were to choose from, by section.
CREATE TABLE editions (
    day date PRIMARY KEY,
    made_at TIMESTAMPTZ NOT NULL,
    found JSONB NOT NULL
);

CREATE TABLE edition_stories (
    id uuid PRIMARY KEY,
    day date NOT NULL REFERENCES editions (day) ON DELETE CASCADE,
    place INTEGER NOT NULL,
    section TEXT NOT NULL,
    title TEXT NOT NULL,
    summary TEXT NOT NULL,
    source TEXT NOT NULL,
    url TEXT,
    published_at TIMESTAMPTZ,
    papers JSONB NOT NULL,
    choice TEXT,
    chosen_at TIMESTAMPTZ,
    UNIQUE (day, place)
);

CREATE INDEX edition_stories_saved ON edition_stories (chosen_at) WHERE choice = 'saved';
