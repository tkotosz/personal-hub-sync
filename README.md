# sync

The [personal-hub](https://github.com/tkotosz/personal-hub) service that follows outside sources:
it brings their new items into the hub, keeps the latest of them, and announces each new one. What
an item means is decided elsewhere: automations rules connect `sync.item.received` to the services
that use the data. Built with the [Turnout](https://turnout.readthedocs.io/) framework; it meets
the platform's service contract (personal-hub `docs/architecture.md`, section 7).

## Sources

A source is read by an adapter of its kind. These adapters are available.

- **Feed:** any RSS 2.0, RSS 1.0 or Atom feed (news sites, blogs, a YouTube channel's feed, a
  torrent site's uploads), added as data (`addSyncFeed`, the `sync_add_feed` tool), no code and no
  deploy. A feed's `itemLink` says which field of its items is their page: `LINK` (most feeds) or
  `GUID` (nyaa.si, whose link is the `.torrent` file; a guid that is no web address falls back to
  the link).

- **IMDb** (`imdb`, coded: it is there once deployed, off until the owner switches it on): the
  owner's ratings and watchlist. It needs the IMDb connection (the imdb.com cookie, pasted on the
  Connections screen and granted to sync; `public/connections.yaml`). Each fetch (daily) runs
  IMDb's change check in one request: the ratings' count, the newest 50 ratings (title, score,
  date; kept only as a digest) and the watchlist's last change. Only what changed is exported, and
  the ratings at least weekly; IMDb prepares an export for minutes (the ratings: about 3), the
  CSV is downloaded at once and written to `sync/imdb/exports/<time>-<ratings|watchlist>.csv` in
  the hub's files, recorded (the last `keep`) and announced as `sync.export.received`. Rules take
  it to media. The movies on the watchlist are kept too, for the source `movies`. How IMDb's website API
  answers: `plans/imdb-spike-findings.md` in the project.

- **MyAnimeList** (`myanimelist`, coded, off until switched on): the owner's public anime and
  manga lists through MyAnimeList's API v2 with the owner's app's client id (`X-MAL-CLIENT-ID`; the
  MyAnimeList connection: client id and username). Each fetch (hourly) reads both lists sorted by
  their last change, newest first, until an entry changed before the newest change the last fetch
  saw. Each changed entry is an item whose source id is the entry and its version
  (`anime:52991@2026-12-16T09:00:00+00:00`), so a change is announced and an unchanged entry is
  not; its fields are the entry now (`kind`, `malId`, `title`, `englishTitle`, `mediaType`,
  `status`, `score`, `progress`, `total`, `startDate`, `finishDate`, `timesAgain`, `updatedAt`).
  A rule applies each to media. Each fetch also keeps the anime being watched and planned, and those of
  the last, this and the next season, for the upcoming anime and the source `anime`, and the manga being read, for
  the source `manga`.

- **Steam** (`steam`, coded, off until switched on): the owner's games through Steam's Web API
  (`IPlayerService/GetOwnedGames`) with the owner's key and SteamID64 (the Steam connection; the
  profile's game details public). Each fetch (daily) reads every game with its minutes played; a
  game is an item whose source id carries its playtime (`app:570@120`), so a game played since, or
  new, is announced and an unplayed one is not; its fields: `appId`, `name`, `playtimeMinutes`,
  `lastPlayed`. A rule applies each to media.

- **nCore** (`ncore`, coded): in Connections, add the nCore RSS passkey alone and grant it
  to sync. In Sources, switch on ncore. Every 15 minutes by default it checks the latest
  uploads and keeps movies and series (`Film` and `Sorozat`, with `category`). The first fetch
  is quiet. The details page identifies each release. The reader ignores download links
  because they contain the passkey. Never paste the RSS URL into Add a feed.
  With Automations available, **Add movie alert** takes a title and optional year or quality.
  It creates a rule that notifies once and switches itself off. Open the notification to see
  the matching item and its details link. Manage the rule in Automations.

- **Google Takeout** (`takeout`, coded, off until switched on): the exports Google delivers into the
  owner's Google Drive, for the photos service. It needs the Google Drive connection, the one files
  uses, granted to sync too. Each fetch (daily) looks into the folder `Takeout` of My Drive. An
  export is whole when nothing came for 6 hours and no part number is missing. Its files, one ZIP or
  many, are moved into a new folder of the hub, `photos/imports/<day>/`, and the export is announced
  as `sync.export.received` (`takeout` / `photos`): `path` is the folder, `fileId` its id in Google
  Drive, `rows` how many files it has. Nothing is opened, copied or deleted. A move that was
  interrupted goes on at the next fetch. **Everything** in `Takeout` is taken for an export of Google
  Photos: export other Google data to somewhere else. When no export came for 70 days the owner is
  told: Google's schedule ends after a year. The rule [Takeout to photos](examples/takeout-to-photos.json)
  has files look at Drive, and starts the import.

- **Hungarian cinema** (`hucinema`, coded, off until switched on, no connection): what opens in Hungarian
  cinemas, from the film distributors' weekly schedule. See "Hungarian cinema calendar" below.

- **Anime** (`anime`, coded, off until switched on, no connection): the owner's anime found among what the
  source `nyaa` brought in. See "Anime" below.

- **Movies** (`movies`, coded, off until switched on): the movies on the owner's IMDb watchlist, found in the
  Hungarian cinema calendar and among nCore's uploads, and their new trailers. It needs the TMDB connection for
  their Hungarian titles and the trailers.
  See "Movies" below.

- **Manga** (`manga`, coded, off until switched on, no connection): new chapters of the manga the owner is reading,
  from MangaUpdates. See "Manga" below.

Each source has a name (lowercase letters and digits, starting with a letter: `telex`, `hu444`;
rules pick its items by it), is on or off, is fetched every `fetchEverySeconds` (5 minutes to 7
days; 30 minutes by default), and keeps its newest `keep` items (1 to 1000; 200 by default) and
every item its feed still lists (one dropped while still listed would come back as new).

- **New items:** an item is new when the source's id for it (a feed's guid, an Atom id, else the
  link) was not seen from that source before. New items get the hub's id (a UUIDv7) and their
  first-seen time.
- **Announcing:** the first fetch that works after a source was added, or its URL changed, only
  fills the store, so a new source does not announce everything its feed holds. From then on each
  new item is announced, the oldest first.
- **Schedule:** the worker looks once a minute and fetches the sources due (on, and their interval
  passed since the last fetch, whether it worked or not), one after another, each in a Turnout run
  of its own. `fetchSyncSource` fetches one now, on or off.
- **Telling the owner:** a source failing for a day, or one whose login only the owner can renew
  (IMDb's cookie), is told once a failing streak: `sync.notification.requested` (a push).
- **Fetch now** on an export source is asked for, not made while the request waits: the schedule
  makes it within a minute (`fetchAsked`).
- **Problems:** a fetch that fails out there (the site does not answer in 20 seconds, the feed is
  gone, the answer is no feed or larger than 5 MB) keeps nothing; the source's status keeps the
  problem with what to do about it, and `failingSince` until a fetch works again. It is logged as a
  warning, and `sync_sources_failing` counts the sources on whose fetches fail. A run that breaks
  (the database down) is a failed run, as anywhere.

## The morning edition

Every morning at 8:00 in Budapest the main worker makes an edition of what came since 8:00 the day before, and keeps it
for good (`syncEdition`, `syncEditionDays`; the page Daybreak in the admin app shows it):

- **News:** a feed's `topic` says which section its articles are for: `HUNGARY`, `WORLD`, `TECH` or `INTERESTS`. With
  `NONE`, a new feed's, they are in no edition. Articles that tell the same story are one story, and the more papers
  wrote about it, the higher it stands. Articles filed as paid for are left out.
- **Videos:** the new ones of the YouTube channels, one a channel at first, those that rarely upload before the others.
- **Cinema:** the films that open in Hungary on the day.

A section shows at most 6 stories from Hungary, 5 of the world, 4 of tech, 3 of interests, 6 videos and 3 films;
`sections` says how many there were. The owner is told through the notifier, unless the edition is over two hours late.

Which articles tell the same story is found by comparing their meanings, which the platform's embedder gives
(personal-hub `contract/embedder.md`, the setting `EMBEDDER_URL`). They are asked for as the articles come, 32 a minute.
When the embedder does not answer, the edition is made ten minutes later, each article a story of its own.

What the owner does with a story (`chooseSyncStory`: passed, saved, read) is kept with it, so it is the same on every
device. Saved ones stay in `syncSavedStories` until they are read.

## Events

`sync.item.received`, one per new item, the subject the item's id:

```json
{
  "id": "01a27fed-…",
  "source": "telex",
  "sourceItemId": "https://telex.hu/…",
  "title": "…",
  "url": "https://telex.hu/…",
  "publishedAt": "2026-12-16T17:35:20.000Z",
  "fields": { "author": ["…"], "category": ["…"], "summary": ["…"] }
}
```

`sync.export.received`, one per export, the subject the export's id: `{ "id", "source": "imdb",
"export": "ratings" | "watchlist", "fileId", "path", "rows", "receivedAt" }`. A rule moves the
file on (`files_move`) and runs media's import on it.

`sync.source.failed` when a source starts to fail, the subject the source's id: `{ "id", "source",
"problem", "ownerMustAct" }`; `sync.source.recovered` when a fetch works again: `{ "id", "source" }`.
The failed fetches between the two are not announced.

`sync.notification.requested` asks the notifier to tell the owner (personal-hub `contract/notifications.md`): that a
source fails, and that the morning edition is out.

`fields` are the source's own, each a list of texts; a feed's are `author`, `category` and
`summary` (text without markup, at most 500 characters), each present only when the feed gives
it. A rule picks a source's items with `source equals telex`. The service consumes no events.

## API and tools

Admin GraphQL (`schema/admin.graphql`): `syncSources`, `syncSource(id)`, `syncItems(source, since)`,
`syncItem(id)`, `syncExports(source)`, `syncEdition(day)`, `syncEditionDays`, `syncSavedStories`;
`addSyncFeed`, `updateSyncSource`, `deleteSyncFeed` (the items go with it; feeds only), `fetchSyncSource`,
`chooseSyncStory`. Tools for Claude (`mcp-tools/admin.graphql`): `sync_sources`, `sync_items`, `sync_get`,
`sync_exports`, `sync_fetch_now`, `sync_update_source`, `sync_add_feed`, `sync_delete_feed`, `sync_edition`.

Besides: `GET /health`, `GET /metrics` (Prometheus text, `sync_…`), `GET /mcp-tools/admin.graphql`;
logs as JSON lines, traces through OpenTelemetry, failed runs kept to replay (below); migrations
(`migrations/*.sql`) in the `-migrate` container.

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
```

They need only Docker. To run a checkout on a local personal-hub: `make dev service=sync` there; its
`make contract-verify` checks the service with the others.

## The image

`tkotosz/personal-hub-sync:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/mcp-tools/admin.graphql`, `/connections.yaml`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `SERVICE_TOKEN` | Its identity towards connections and files |
| `CONNECTIONS_URL` | The hub's connections, `http://connections:8080` |
| `FILES_URL` | The hub's files, `http://files:8080` |
| `EMBEDDER_URL` | The platform's embedder, `http://brain-embedder:8090`; optional, without it no two articles are one story |
| `DISCOVERY_WORKER`, `TMDB_WORKER`, `YOUTUBE_WORKER` | `1` makes a worker do only that kind of source |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: sends the events, fetches the sources due; besides, once with each of the three settings above |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `sync-traces` on the hub.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver or the worker's
schedule) is kept as a file in `var/traces/`, on the volume `sync-traces` (it lasts across versions). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch sync <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/`,
`src/Infrastructure/` (PostgreSQL, in memory), and the ways in: `src/Presentation/Http/`,
and `src/Presentation/Cli/` (`db:migrate`, `worker:run` with the schedule in `Fetches`); the feed
reader in `src/Infrastructure/Feeds/`. The five kinds of tests: `features/` (Behat), `tests/Unit/`, `tests/Ports/`,
`tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`; the layers and the conventions
in `tests/Architecture/`.

## IMDb Discovery

Information courtesy of IMDb (https://www.imdb.com). Used with permission.

For individual personal, non-commercial use only. Keep the data private. See the
[dataset documentation](https://data.imdb.com/non-commercial-datasets/) and
[conditions](https://help.imdb.com/article/imdb/general-information/can-i-use-imdb-data-in-my-software/G5JTRESSHJBBHTGX).
The daily subset has no date added. A discovery means first seen by this Hub, possibly an older film.

In Sources switch on IMDb Discovery (off by default, daily). It needs no account. The separate
sync-discovery worker queues no events on its first successful scan. It streams title.basics.tsv.gz
into a transaction-local PostgreSQL table, compares non-adult movies by IMDb ID, then commits the
index, status, recent items and outbox together. Normal feeds and outbox delivery stay on sync-worker.
Fetch now also queues a scan when off. Pausing keeps the index. The ratings and watchlist source
is independent.

The first appearance after baseline and subsequent changes of year or genre produce
sync.item.received. Title corrections update the durable detail silently. Example event data
(abbreviated, fictional movie)

    {"source":"imdbdiscovery","sourceItemId":"tt9000001:2","title":"Paper Kites",
     "url":"https://www.imdb.com/title/tt9000001/",
     "fields":{"imdbId":["tt9000001"],"originalTitle":["Paper Kites"],"year":["2026"],
               "genres":["Drama","Sci-Fi"],"displayTitle":["Paper Kites (2026)"],
               "genreText":["Drama, Sci-Fi"],"firstSeen":["2026-12-17 10:00:00+00"]}}

Use sync_get with the IMDb ID for current details after recent items expire. The Sources page and
sync_sources show the last successful counts and duration. At least 500,000 eligible movies and
90% of the previous count are required. Over 2,000 announcements stops the entire comparison.
Inspect the source problem, compare the daily file's header and counts with the last successful
scan, and check worker logs and database space before retrying Fetch now. For a genuine backlog
above the cap, review the delta privately and adjust the guard deliberately before retrying.
Never clear the index to recover. Budget space for staging, temporary joins and WAL as well as the index.

## Hungarian cinema calendar

The coded source `hucinema` reads the schedule that the association of the Hungarian film distributors
(filmforgalmazok.hu) publishes every Thursday as a spreadsheet: every film planned, more than a year
ahead. It is looked at twice a day. The file is downloaded only when its post is another one or was
changed. The main worker fetches it, Fetch now too, in one transaction: the calendar, the items, their
events and the source's status change together. `syncReleases(region: HU)` gives the calendar.

Each change is an item, announced as `sync.item.received`. The field `change` says what it is:

| `change` | When |
|---|---|
| `NEW` | The film was not in the calendar before |
| `MOVED` | It opens on another day; `previousDay` is the old one |
| `OPENS` | It opens within 7 days; looked at in every fetch, told once for a film and its day |

    {"source":"hucinema","title":"Papírsárkányok","url":"https://www.imdb.com/title/tt9000001/",
     "fields":{"change":["MOVED"],"key":["tt9000001"],"day":["2027-02-11"],"previousDay":["2027-01-28"],
               "originalTitle":["Paper Kites"],"hungarianTitle":["Papírsárkányok"],
               "imdbId":["tt9000001"],"genres":["Drama","Sci-Fi"],"genreText":["Drama, Sci-Fi"],
               "distributor":["Example Film"],"ageRating":["12"]}}

`title` is the Hungarian title, or the original one. `previousDay`, `hungarianTitle`, `imdbId`, `ageRating`
and the link are there only when known. `key` stays the same for a film whatever changes about it: use it
for `oncePer` in a rule. The first fetch fills the calendar and tells only what opens within 7 days.

A film is known by its title, and by its IMDb id when the title was corrected. One that leaves the schedule
leaves the calendar silently, and is remembered until 60 days after its day. The schedule goes back two years: the
films that opened before this week are kept too, only for `movies`, and are not in the calendar. The age rating and a start on
another day than the row's stand in the title ("(16)", "09.02-től!") and are taken out of it.

A schedule is refused, and the last good calendar stays, when the sheet, a heading or a day is not as
expected, or it has less than half of the films to come of the last one. The source shows the problem, and
also when no new schedule came for 21 days. Films about to open are told even then.

## TMDB cinema calendar

The coded source `tmdb` starts off. In Connections create a TMDB fields connection with the
application API Read Access Token, grant it to sync, then use Sources → tmdb → Fetch now
for a manual refresh or Switch on for daily refreshes. The server sends a Bearer header
only to api.themoviedb.org. No credential belongs in this repository or the app environment.

The sync-tmdb worker locks the source while fetching, independently of feeds and IMDb Discovery.
It reads Discover Movie pages for the US from Budapest Monday through day 30 inclusive,
then requests movie details with release_dates and external_ids once per distinct ID. Only
regional cinema dates count. The earliest regular opening wins over limited dates. The
worker runs one request at a time, at most 600 per pass, 15 seconds per request and five
minutes overall. A Retry-After cooldown also applies to manual fetches.

Each complete region replaces its current snapshot, including a confirmed empty list.
A failed region retains its previous snapshot. Old weeks disappear from reads on Monday,
and the worker clears film data older than 31 days even with scheduling off. No items,
exports, catalogue imports or release events are created. The admin query syncReleases
gives it for the region US: it accepts region, inclusive from and through dates (YYYY-MM-DD), first and after. Results
sort by day, title and numeric TMDB ID. Compare missingIds with totalCount to check mapping
coverage. If refreshes fail, check Sources for the problem and each country's freshness.

### Goodreads library

The coded source starts disabled. In Connections create a Goodreads login with the full
Cookie request header value from a signed-in www.goodreads.com Import/Export request and
grant it to Sync. Treat it as a password. Never put it in a rule, an environment variable
or a support message. Replace it in Connections after a login failure and use Fetch now.

When enabled the first successful export in each Europe/Budapest calendar month satisfies
the schedule. Fetch now also works while disabled and replaces the previous Goodreads
download. No shelf scans are enabled. The interval field is unused for this calendar source.
A source lock serializes generation. A separate job record survives worker restarts. A
pending download must have returned 404 before it can be accepted. If generation is
ambiguous, check Goodreads before requesting another export.

The first CSV goes quietly to private Files under `sync/goodreads/exports/`. To reconcile
it once, move it to `media/imports/goodreads/` and run `media_follow_goodreads` with that
path. Review the results before enabling the [Goodreads to Media rule](examples/goodreads-to-media.json).
Later exports are saved even when unchanged. Only changes by Book Id to membership, exclusive
shelf, stars, date read or read count emit `sync.export.received` for `goodreads` / `library`.
The rule moves by file id and uses the returned path. Private notes can be present in Files.
Keep these files private. Sync history retention does not delete the underlying files.

## YouTube subscriptions

The single coded source `youtube` starts off. In Connections create a separate YouTube
credential with the existing Google web client, authorize only YouTube read access and
grant it to sync. Use the callback shown by Connections. Never revoke the Google project
grant or change the Drive or Gmail credentials. In Sources use Fetch now while off to
verify the channel identity and subscription count. Switch on to follow all subscriptions.
Switching off clears the local uploads and channel state. A changed identity or lost grant
also clears them and requires verification again.

The dedicated sync-youtube worker asks Connections for a current token and verifies the
identity before reading. It reconciles complete subscription pages daily and on demand.
A failed or unexpectedly empty response preserves existing membership. It checks up to
eight channels sequentially per round, normally every two hours per channel. Larger
accounts spread out to roughly 4,000 channel checks per day. The worker limits API list
calls to 8,800 per Pacific day in its source state and backs off on quota errors.
These are estimates to check against actual quota after authorization.

The Atom feed supplies candidates. The uploads playlist supplies the initial window,
daily cross-checks and catch-up to the previous video after a gap. Each video is verified
against the channel with videos.list. Public uploads include Shorts regardless of length
or title. When YouTube refuses the feeds (429 or 503), they are left alone for an hour or
as long as it asks, and the playlists stand in for them, at three API calls a channel
instead of one: no problem is shown while that works. Upcoming and active broadcasts wait for publication. Incomplete checks leave
the last good channel checkpoint intact. New subscriptions seed quietly. Metadata edits
retain the original first-seen time and never produce another event.

YouTube items expire after 28 days independently of the generic keep count.
`syncYouTubeUploads` and `sync_youtube_uploads` page by publication time with a stable id
tie-break, optionally by channel. The default window is seven days. Passing `since`
selects arrivals by first-seen instant within retention and excludes quiet baselines.
Group by fields.channelId, display fields.channel and publishedAt, deduplicate by
sourceItemId. A report should take its cutoff before reading, handle Budapest calendar
boundaries as instants, and only save the cutoff after all pages succeed and Sources
shows no failed or pending checks.

## Anime

The coded source `anime` asks nothing outside. It compares what the source `nyaa` keeps with the anime the
source `myanimelist` keeps, and each release of one of the owner's anime is an item, announced as
`sync.item.received`:

- **Watching:** every episode past those watched already.
- **Plan to watch:** the first upload only.
- **Uploads that count:** SubsPlease's and Erai-raws' in 1080p; no batches. SubsPlease may shorten a name, Erai-raws
  writes the full title. An episode is one item (`63367:12`), so a corrected upload (`v2`) or the other group's is not
  told again.

    {"source":"anime","title":"Harbor Stars, episode 10","url":"https://nyaa.si/view/1",
     "fields":{"malId":["7"],"anime":["Harbor Stars"],"originalTitle":["Hoshi no Minato"],"format":["tv"],
               "list":["watching"],"episode":["10"],
               "release":["[SubsPlease] Hoshi no Minato - 10 (1080p) [A1B2C3D4].mkv"]}}

`list` is `watching` or `planned`. A movie has no `episode`.

An anime is found by any of its titles, however they are punctuated, when it is out around that day. Failing
that, by its title without season or subtitle, when only one series fits. Otherwise nothing is told.
`syncUnmatchedAnime` lists the running anime that were not found for 10 days, with the names uploaded that belong
to no anime known. `chooseSyncReleaseName` says which one is meant.

It looks once an hour. To look as soon as something came in, a rule on `sync.item.received` from `nyaa` or
`myanimelist` calls `sync_fetch_now` for it. The fetch is queued, so many asks at once make one. The worker makes it
in one transaction: the items, their events and what is remembered change together.

`syncUpcomingAnime(from, through, list)` gives the anime that start, from the same data. An anime known to the
month only comes after that month's days.

## Manga

The coded source `manga` looks up the manga the owner is reading (kept by the source `myanimelist`) on
[MangaUpdates](https://www.mangaupdates.com/), where readers note which chapters came out in English. A new chapter is
an item, announced as `sync.item.received`:

    {"source":"manga","title":"Iron Garden, chapter 51","url":"https://www.mangaupdates.com/series/abc/iron-garden",
     "fields":{"malId":["7"],"manga":["Iron Garden"],"originalTitle":["Tetsu no Niwa"],"chapter":["51"],
               "release":["51a"],"group":["Example Scans"],"read":["40"]}}

- **New** is a whole chapter with a higher number than any known before. The same chapter from another group is not told
  again, nor is the second part of one. Several at once are one item, with the last as `chapter`.
- What is out when a manga is first looked at is not told.
- `read` is what MyAnimeList says. It decides nothing: the two sites may count the chapters differently.

A manga is found by its titles, accents, capitals and punctuation aside; of two with the same title it is the one that
started in the same year. Otherwise nothing is told of it, and it is searched for again after a week. `syncManga` lists
the manga being read, with the latest release known, and what to choose from for one that was not found;
`chooseSyncMangaSeries` says which one it is.

It looks once an hour, one request a manga with a second before each, as
[MangaUpdates' terms](https://api.mangaupdates.com/) ask for at most two searches a second. They also ask for a user agent
that names the app and an address: it is this repository's. The worker makes the fetch in one transaction, as for
`anime`.

## Movies

The coded source `movies` compares the movies on the owner's IMDb watchlist (kept by the source `imdb`) with what
other sources keep, and looks up their trailers. Four things are items, announced as `sync.item.received`; the field `change` says which:

- **`opens`:** it opens in Hungary within 7 days (`hucinema`), or fewer when it was put on the watchlist later.
- **`cinema`:** it opens today. Both are told from 8:00 in Budapest. When the day moves, the new one is told again.
- **`download`:** its first upload in the category `Film (HUN HD)` (`ncore`): 720p, 1080p or 4K. Later ones are not
  told.
- **`trailer`:** a new official trailer on YouTube, in English or the movie's own language.

    {"source":"movies","title":"Papírsárkányok: opens 2027-01-07","url":"https://www.imdb.com/title/tt9000001/",
     "fields":{"change":["opens"],"imdbId":["tt9000001"],"movie":["Papírsárkányok"],
               "originalTitle":["Paper Kites"],"year":["2026"],"day":["2027-01-07"],"days":["7"]}}

A `cinema` has no `days`. A `download` has `release`, the upload's title, and its page as `url`. A `trailer` has
`trailer`, its name, `video`, YouTube's id of it, and its page on YouTube as `url`.

**In the calendar** a movie is found by its IMDb number, or by title and year for a film without one; when it is not
in it, among the films of the last two years, so that its opening day is known. Nothing is told of those. **On nCore** it
is found by its exact title, accents, capitals and punctuation aside. The titles come from TMDB, for a new movie
at once and then weekly, and from the cinema calendar. A year in the upload's title has to fit, one off at most.
Without a year, the title has to be of this movie only: TMDB is asked whether another one that is out has it. A wrong
message is worse than none. `syncWaitedMovies` lists the movies with the titles looked for, the opening day and the
upload found.

**Trailers** come from TMDB's videos of the type `Trailer`, asked for every 3 hours until the movie is in cinemas in
Hungary or on nCore, two requests a movie. Not told are:

- those a movie has when it is first looked up: when it is put on the watchlist, or on the first fetch with trailers;
- Hungarian ones of a movie in another language;
- one uploaded within a day of a known one: studios upload the same trailer again for another country or for IMAX;
- one uploaded more than 14 days ago, which TMDB got late;
- all but the latest, when several are new at once.

`syncWaitedMovies` lists them all, the Hungarian ones too, official or not.

It looks once an hour. To look as soon as something came in, a rule on `sync.item.received` from `ncore` or `hucinema`
and on `sync.export.received` from `imdb` calls `sync_fetch_now` for it. The fetch is queued and made in one
transaction, as for `anime`.
