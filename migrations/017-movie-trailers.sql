-- The trailers of each movie waited for, as last looked up on TMDB: [{"video", "name", "language", "at", "dub"}], and
-- when that was. A movie never looked up has none told: its first look only fills this.
ALTER TABLE waited_movies ADD COLUMN trailers jsonb NOT NULL DEFAULT '[]', ADD COLUMN trailers_at timestamptz;
