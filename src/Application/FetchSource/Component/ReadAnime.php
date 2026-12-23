<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeStore;
use App\Domain\AnimeTitles;
use App\Domain\AnimeUpload;
use App\Domain\AnimeUploads;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ReleaseName;
use App\Domain\Source;
use Psr\Clock\ClockInterface;

/**
 * The owner's anime found among the uploads other sources brought in: every episode of one being watched (past those
 * watched already), and the first upload of one planned. Nothing outside is asked. An episode is one item, however
 * often it is uploaded. What is remembered: the planned anime told of, with the episode (`told:63367`).
 */
final readonly class ReadAnime
{
    private const int REMEMBERED_DAYS = 30;

    public function __construct(
        private AnimeStore $store,
        private AnimeUploads $uploads,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Source $source): IncomingItems|FetchProblem
    {
        $anime = $this->store->all();
        if ($anime === []) {
            return new FetchProblem(
                'The anime on your MyAnimeList are not known yet',
                'Switch the source myanimelist on and fetch it.',
            );
        }
        $titles = new AnimeTitles($anime, $this->store->names());
        $told = self::stillPlanned($source->state, $anime);
        $names = [];
        $items = [];
        foreach ($this->uploads->kept() as $upload) {
            $found = $titles->find($upload->name, $upload->at);
            $names[$upload->name] = new ReleaseName($upload->name, $found?->id, $upload->at);
            if ($found === null || !self::isWanted($found, $upload, $told)) {
                continue;
            }
            if ($found->list === AnimeListStatus::Planned) {
                $told["told:{$found->id}"] = $upload->episode ?? 'movie';
            }
            $items[] = self::item($found, $upload);
        }
        $this->store->see(
            array_values($names),
            $this->clock->now()->modify('-' . self::REMEMBERED_DAYS . ' days'),
        );

        return new IncomingItems(array_reverse($items), $told);
    }

    /** @param array<string, string|int> $told */
    private static function isWanted(Anime $anime, AnimeUpload $upload, array $told): bool
    {
        return match ($anime->list) {
            AnimeListStatus::Watching => $upload->episode === null || (float) $upload->episode > $anime->watched,
            AnimeListStatus::Planned => !isset($told["told:{$anime->id}"]),
            null => false,
        };
    }

    /**
     * What was told of planned anime, without those that are not planned any more.
     *
     * @param array<string, string|int> $state
     * @param list<Anime> $anime
     * @return array<string, string|int>
     */
    private static function stillPlanned(array $state, array $anime): array
    {
        $planned = [];
        foreach ($anime as $one) {
            if ($one->list === AnimeListStatus::Planned) {
                $planned["told:{$one->id}"] = true;
            }
        }

        return array_intersect_key($state, $planned);
    }

    private static function item(Anime $anime, AnimeUpload $upload): IncomingItem
    {
        return new IncomingItem(
            "{$anime->id}:" . ($upload->episode ?? 'movie'),
            $anime->shownTitle() . ($upload->episode === null ? '' : ", episode {$upload->episode}"),
            $upload->url,
            $upload->at,
            [
                'malId' => [(string) $anime->id],
                'anime' => [$anime->shownTitle()],
                'originalTitle' => [$anime->title],
                'format' => [$anime->format],
                'list' => [$anime->list === AnimeListStatus::Planned ? 'planned' : 'watching'],
                'release' => [$upload->title],
                ...($upload->episode === null ? [] : ['episode' => [$upload->episode]]),
            ],
        );
    }
}
