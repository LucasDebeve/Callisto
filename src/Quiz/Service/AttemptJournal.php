<?php

declare(strict_types=1);

namespace App\Quiz\Service;

use App\Quiz\Entity\Attempt;
use App\Quiz\Entity\AttemptEvent;
use App\Quiz\Repository\AttemptEventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Journal d'événements d'une tentative. Les données reçues du navigateur sont filtrées : types connus,
 * détails numériques bornés, nombre total limité. Ce journal fournit des indices à l'enseignant, jamais une
 * preuve, et n'influe pas sur la correction.
 */
final readonly class AttemptJournal
{
    /** Événements que le navigateur peut signaler, avec les détails numériques acceptés. */
    public const CLIENT_TYPES = [
        'onglet_masque' => [],
        'onglet_visible' => ['duree_ms'],
        'focus_perdu' => [],
        'focus_retrouve' => ['duree_ms'],
        'plein_ecran_entree' => [],
        'plein_ecran_sortie' => [],
        'collage' => ['longueur'],
        'copie_bloquee' => [],
        'menu_bloque' => [],
    ];

    public const MAX_CLIENT_EVENTS = 400;
    public const MAX_BATCH = 50;

    public function __construct(
        private EntityManagerInterface $em,
        private AttemptEventRepository $events,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, scalar|null> $details
     */
    public function record(Attempt $attempt, string $type, ?int $questionIndex = null, array $details = []): void
    {
        $this->em->persist(new AttemptEvent($attempt, $type, $questionIndex, $this->clock->now(), null, false, $details));
    }

    /**
     * Compare l'adresse IP et le navigateur de la requête au dernier contexte connu (changement en cours de test).
     */
    public function observe(Attempt $attempt, Request $request): void
    {
        foreach ($attempt->observeContext($request->getClientIp(), $request->headers->get('User-Agent')) as $change) {
            $this->record($attempt, $change['type'], null, ['avant' => $change['avant'], 'apres' => $change['apres']]);
        }
    }

    /**
     * Enregistre un lot d'événements envoyés par le navigateur. Renvoie le nombre d'événements retenus.
     *
     * @param array<mixed> $batch
     */
    public function recordFromClient(Attempt $attempt, array $batch): int
    {
        $now = $this->clock->now();
        $room = self::MAX_CLIENT_EVENTS - $this->events->countFromClient($attempt);
        $kept = 0;
        foreach (\array_slice($batch, 0, self::MAX_BATCH) as $raw) {
            if ($kept >= $room) {
                break;
            }
            if (!\is_array($raw) || !\is_string($raw['type'] ?? null) || !\array_key_exists($raw['type'], self::CLIENT_TYPES)) {
                continue;
            }
            $type = $raw['type'];
            $index = \is_int($raw['question'] ?? null) && $raw['question'] >= 0 && $raw['question'] < $attempt->getTotal() ? $raw['question'] : null;

            $details = [];
            foreach (self::CLIENT_TYPES[$type] as $key) {
                if (\is_int($raw[$key] ?? null) || \is_float($raw[$key] ?? null)) {
                    $details[$key] = max(0, min(86_400_000, (int) $raw[$key]));
                }
            }

            // L'heure du navigateur n'est gardée que si elle est plausible (pendant la tentative).
            $clientAt = null;
            if (\is_int($raw['at'] ?? null) || \is_float($raw['at'] ?? null)) {
                $candidate = \DateTimeImmutable::createFromFormat('U.u', \sprintf('%.3F', $raw['at'] / 1000));
                if (false !== $candidate && $candidate >= $attempt->getStartedAt()->modify('-1 minute') && $candidate <= $now->modify('+1 minute')) {
                    $clientAt = $candidate->setTimezone($now->getTimezone());
                }
            }

            $this->em->persist(new AttemptEvent($attempt, $type, $index, $now, $clientAt, true, $details));
            ++$kept;
        }

        return $kept;
    }
}
