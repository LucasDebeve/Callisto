<?php

declare(strict_types=1);

namespace App\Quiz\Entity;

use App\Quiz\Repository\AttemptEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Événement du journal d'une tentative : affichage d'une question, réponse, changement d'onglet,
 * sortie du plein écran, collage, changement d'adresse IP ou de navigateur...
 *
 * Les événements « serveur » sont datés par le serveur ; ceux envoyés par le navigateur portent aussi
 * l'heure annoncée par celui-ci (clientAt), plausible mais non garantie.
 *
 * Les instants sont stockés en millisecondes depuis l'époque Unix : l'analyse des temps de réponse a
 * besoin d'une précision inférieure à la seconde, que les colonnes TIMESTAMP de Doctrine ne gardent pas.
 */
#[ORM\Entity(repositoryClass: AttemptEventRepository::class, readOnly: true)]
#[ORM\Table(name: 'quiz_attempt_event')]
#[ORM\Index(columns: ['attempt_id', 'occurred_ms'])]
class AttemptEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::BIGINT)]
    private int|string $occurredMs;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private int|string|null $clientMs;

    /**
     * @param array<string, scalar|null> $details
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Attempt::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Attempt $attempt,
        #[ORM\Column(length: 32)]
        private string $type,
        #[ORM\Column(nullable: true)]
        private ?int $questionIndex,
        \DateTimeImmutable $occurredAt,
        ?\DateTimeImmutable $clientAt = null,
        #[ORM\Column]
        private bool $fromClient = false,
        #[ORM\Column(type: Types::JSON)]
        private array $details = [],
    ) {
        $this->occurredMs = self::toMs($occurredAt);
        $this->clientMs = null === $clientAt ? null : self::toMs($clientAt);
    }

    public static function toMs(\DateTimeImmutable $at): int
    {
        return (int) $at->format('Uv');
    }

    private static function fromMs(int $ms): \DateTimeImmutable
    {
        $at = \DateTimeImmutable::createFromFormat('U.v', \sprintf('%d.%03d', intdiv($ms, 1000), $ms % 1000));
        \assert(false !== $at);

        return $at->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAttempt(): Attempt
    {
        return $this->attempt;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getQuestionIndex(): ?int
    {
        return $this->questionIndex;
    }

    public function getOccurredMs(): int
    {
        return (int) $this->occurredMs;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return self::fromMs($this->getOccurredMs());
    }

    public function getClientAt(): ?\DateTimeImmutable
    {
        return null === $this->clientMs ? null : self::fromMs((int) $this->clientMs);
    }

    /** Heure la plus parlante pour l'affichage : celle du navigateur si elle est connue. */
    public function getDisplayAt(): \DateTimeImmutable
    {
        return $this->getClientAt() ?? $this->getOccurredAt();
    }

    public function isFromClient(): bool
    {
        return $this->fromClient;
    }

    /** @return array<string, scalar|null> */
    public function getDetails(): array
    {
        return $this->details;
    }
}
