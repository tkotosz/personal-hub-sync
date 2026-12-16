# sync

The [personal-hub](https://github.com/tkotosz/personal-hub) service that follows outside sources:
it brings their new items into the hub, keeps the latest of them, and announces each new one. What
an item means is decided elsewhere: automations rules connect `sync.item.received` to the services
that use the data. Built with the [Turnout](https://turnout.readthedocs.io/) framework; it meets
the platform's service contract (personal-hub `docs/architecture.md`, section 7).

## Sources

A source is read by an adapter of its kind. One kind so far:

- **Feed:** any RSS 2.0, RSS 1.0 or Atom feed (news sites, blogs, a YouTube channel's feed, a
  torrent site's uploads), added as data (`addSyncFeed`, the `sync_add_feed` tool), no code and no
  deploy. A feed's `itemLink` says which field of its items is their page: `LINK` (most feeds) or
  `GUID` (nyaa.si, whose link is the `.torrent` file; a guid that is no web address falls back to
  the link).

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
- **Problems:** a fetch that fails out there (the site does not answer in 20 seconds, the feed is
  gone, the answer is no feed or larger than 5 MB) keeps nothing; the source's status keeps the
  problem with what to do about it, and `failingSince` until a fetch works again. It is logged as a
  warning, and `sync_sources_failing` counts the sources on whose fetches fail. A run that breaks
  (the database down) is a failed run, as anywhere.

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

`fields` are the source's own, each a list of texts; a feed's are `author`, `category` and
`summary` (text without markup, at most 500 characters), each present only when the feed gives
it. A rule picks a source's items with `source equals telex`. The service consumes no events.

## API and tools

Admin GraphQL (`schema/admin.graphql`): `syncSources`, `syncSource(id)`, `syncItems(source, since)`,
`syncItem(id)`; `addSyncFeed`, `updateSyncSource`, `deleteSyncFeed` (the items go with it),
`fetchSyncSource`. Tools for Claude (`mcp-tools/admin.graphql`): `sync_sources`, `sync_items`,
`sync_get`, `sync_fetch_now`, `sync_update_source`, `sync_add_feed`, `sync_delete_feed`.

Besides: `GET /health`, `GET /metrics` (Prometheus text, `sync_…`), `GET /mcp-tools/admin.graphql`;
logs as JSON lines, traces through OpenTelemetry, failed runs kept to replay (below); migrations
(`migrations/*.sql`) in the `-migrate` container.

## Running it

personal-hub runs beside it (`../personal-hub`, `make up` there):

```sh
make up        # .env.docker with its database and broker user (bin/add-service), build, start, compose the schemas
make test      # Behat and PHPUnit in a container (the contract tests on the service's own database)
make lint      # PHPStan (level max, the layers) and PHPCS
make down
```

In personal-hub, `make contract-verify` checks it with the other services.

## Deploying

Every push to main builds its image on Docker Hub (`tkotosz/personal-hub-sync:<commit>`,
`.github/workflows/image.yml`, needs the repository secret `DOCKERHUB_TOKEN`). `make deploy` puts
main's latest commit on the server (`bin/deploy`): it waits for that image, gives the service its
database, broker user and service token on the first deploy, checks the schema against the live
APIs, then starts it in `/opt/services/sync` and composes the gateways' schemas. The feeds are
added afterwards, on the Sources screen or with `sync_add_feed`.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver or the worker's
schedule) is kept as a file in `var/traces/`, on the volume `sync-traces` (`compose.yaml`;
it lasts across deploys, in `/opt/services/<service>` on the server too). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch <service> <run id>` copies them into its `var/runs/<service>/`), then, here, on
the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/<service>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/<service>   # as text
```

Locally (`make up`) the runs stay in the local volume: `docker compose --env-file .env.docker exec
sync vendor/bin/turnout runs --failed`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/`,
`src/Infrastructure/` (PostgreSQL, in memory), and the ways in: `src/Presentation/Http/`,
and `src/Presentation/Cli/` (`db:migrate`, `worker:run` with the schedule in `Fetches`); the feed
reader in `src/Infrastructure/Feeds/`. The five kinds of tests: `features/` (Behat), `tests/Unit/`, `tests/Ports/`,
`tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`; the layers and the conventions
in `tests/Architecture/`.
