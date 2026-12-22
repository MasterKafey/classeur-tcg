<?php

declare(strict_types=1);

namespace App\Catalog\Application\Command;

use App\Catalog\Application\Exception\CorrectionNotFound;
use App\Catalog\Application\Identifiers;
use App\Catalog\Domain\Exception\CorrectionAlreadyDecided;
use App\Catalog\Domain\Port\NameCorrectionRepository;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;

/**
 * A copy read before another administrator's decision passes the domain check but its save is refused by the
 * repository (CorrectionAlreadyDecided): one decision only wins.
 */
final readonly class RejectNameCorrectionHandler implements CommandHandler
{
    public function __construct(
        private NameCorrectionRepository $corrections,
        private Clock $clock,
    ) {
    }

    /**
     * @throws CorrectionNotFound
     * @throws CorrectionAlreadyDecided
     */
    public function __invoke(RejectNameCorrection $command): void
    {
        $correction = $this->corrections->find(Identifiers::correctionId($command->correctionId)) ?? throw new CorrectionNotFound();

        $correction->reject($command->adminId, $this->clock->now());
        $this->corrections->save($correction);
    }
}
