<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\Data\Read;
use App\Domain\Announcements;
use App\Domain\Exports;
use App\Domain\FetchProblem;
use App\Domain\Files;
use App\Domain\IncomingExports;
use App\Domain\Items;
use App\Domain\Notices;
use App\Domain\Problem;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\Sources;
use Psr\Clock\ClockInterface;

/**
 * What came kept and the source's status saved. Items: the new ones kept (announced when the
 * source is announcing). Exports: each written to the service's folder in files
 * (`sync/<source>/exports/<time>-<which>.csv`), unless it is there already, and recorded
 * (announced likewise), and what the adapter saw remembered. A problem: kept in the status, and
 * the owner told once a failing streak
 * when it calls for it (`SourceStatus::needsNotice()`). The start of a failing streak and its end are
 * announced to the hub. The store or files can be down: that throws.
 */
final readonly class KeepWhatCame
{
    public function __construct(
        private Sources $sources,
        private Items $items,
        private Exports $exports,
        private Files $files,
        private Notices $notices,
        private Announcements $announcements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Read $read): Fetched
    {
        $now = $this->clock->now();
        $outcome = $read->outcome;
        if ($outcome instanceof FetchProblem) {
            return $this->failed(
                $read->source,
                new Problem($now, $outcome->message, $outcome->whatToDo, $outcome->ownerMustAct),
            );
        }
        if ($outcome instanceof IncomingExports) {
            $kept = [];
            $changed = false;
            foreach ($outcome->exports as $export) {
                $changed = $changed || $export->changed;
                $file = $export->file ?? $this->files->save(
                    sprintf(
                        'sync/%s/exports/%s-%s.csv',
                        $read->source->name->asString(),
                        $outcome->state['job'] ?? $now->format('Y-m-d-His'),
                        $export->name,
                    ),
                    $export->content,
                    'text/csv',
                );
                $kept[] = $this->exports->keep($read->source, $export, $file, $now);
            }
            $source = $read->source->fetched($now)->remembering($outcome->state);
            $this->worked($read->source, $source);

            return new Fetched($source, [], $read->source->announcing && $changed, null, $kept);
        }
        if ($read->source->kind === SourceKind::Tmdb) {
            $source = $read->source->fetched($now);
            $this->worked($read->source, $source);

            return new Fetched($source, [], false);
        }
        $new = $this->items->keepNew($read->source, $outcome, $now);
        if ($outcome->partial !== null) {
            $issue = $outcome->partial;
            $updated = $read->source->remembering($outcome->state ?? $read->source->state);
            if ($updated->kind === SourceKind::YouTube && $issue->ownerMustAct) {
                $updated = $updated->withSettings(false, $updated->interval, $updated->keep, null, $updated->itemLink);
            }
            return $this->failed($updated, new Problem($now, $issue->message, $issue->whatToDo, $issue->ownerMustAct));
        }
        $source = $outcome->state === null
            ? $read->source->fetched($now)
            : $read->source->fetched($now)->remembering($outcome->state);
        $this->worked($read->source, $source);

        return new Fetched($source, $new, $read->source->announcing);
    }

    /** The status after a fetch that worked saved; the end of a failing streak announced. */
    private function worked(Source $before, Source $after): void
    {
        if ($before->status->failingSince !== null) {
            $this->announcements->recovered($after);
        }
        $this->sources->save($after);
    }

    private function failed(Source $source, Problem $problem): Fetched
    {
        $failed = $source->failed($problem);
        if ($source->status->failingSince === null) {
            $this->announcements->failed($failed, $problem);
        }
        if ($failed->status->needsNotice()) {
            $this->notices->tell($failed, $problem);
            $failed = $failed->noticeSent($problem->at);
        }
        $this->sources->save($failed);

        return new Fetched($failed, [], false, $problem);
    }
}
