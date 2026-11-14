<?php

declare(strict_types=1);

namespace App\Quiz\Service;

use App\Quiz\Domain\AttemptAnalysis;
use App\Quiz\Entity\Attempt;
use App\Quiz\Entity\AttemptEvent;
use App\Quiz\Repository\AttemptEventRepository;
use App\Quiz\Repository\QuestionRepository;

/**
 * Lecture d'une tentative par l'enseignant : analyse du journal et reconstitution à partir de la graine.
 */
final readonly class AttemptReview
{
    public function __construct(
        private AttemptEventRepository $events,
        private QuestionRepository $questions,
        private AttemptComposer $composer,
    ) {
    }

    /**
     * @param list<AttemptEvent>|null $events journal déjà chargé (listes), sinon lu en base
     */
    public function analyze(Attempt $attempt, ?array $events = null): AttemptAnalysis
    {
        $events ??= $this->events->findForAttempt($attempt);
        $journal = array_map(static fn (AttemptEvent $e): array => [
            'type' => $e->getType(),
            'index' => $e->getQuestionIndex(),
            'ms' => $e->getOccurredMs(),
            'details' => $e->getDetails(),
        ], $events);
        $hasCode = array_map(static fn (int $i): bool => $attempt->hasCode($i), range(0, max(0, $attempt->getTotal() - 1)));

        return AttemptAnalysis::analyze($journal, $attempt->getResults(), $attempt->getTotal() > 0 ? $hasCode : []);
    }

    /**
     * Rejoue la composition avec la graine et la banque actuelle.
     * Renvoie vrai si l'on retrouve exactement ce que l'élève a vu, faux si la banque a changé depuis,
     * null si des questions ont disparu ou si la tentative est antérieure aux graines.
     */
    public function reconstructs(Attempt $attempt): ?bool
    {
        if (0 === $attempt->getSeed() || [] === $attempt->getPoolCodes()) {
            return null;
        }
        $pool = $this->questions->findBy(['code' => $attempt->getPoolCodes()]);
        if (\count($pool) !== \count($attempt->getPoolCodes())) {
            return null;
        }
        $rebuilt = $this->composer->compose($attempt->getSeed(), $pool, $attempt->getTotal());

        return $rebuilt['questions'] == $attempt->getSnapshot();
    }
}
