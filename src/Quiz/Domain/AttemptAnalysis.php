<?php

declare(strict_types=1);

namespace App\Quiz\Domain;

/**
 * Analyse d'une tentative à partir de son journal : temps passé sur chaque question et indices à
 * examiner. Ce sont des signaux à interpréter par l'enseignant, jamais une preuve de triche.
 *
 * Les temps sont calculés avec les seuls horodatages du serveur (affichage d'une question, enregistrement
 * de sa réponse) : le navigateur ne peut pas les falsifier. Une question revue plusieurs fois cumule ses durées.
 *
 * @phpstan-type JournalEvent array{type: string, index: ?int, ms: int, details: array<string, scalar|null>}
 * @phpstan-type Signal array{code: string, level: 'attention'|'info', label: string, detail: string, questions: list<int>}
 */
final readonly class AttemptAnalysis
{
    /** Réponse juste en moins de… (secondes) sur une question avec extrait de code. */
    public const FAST_CODE_SECONDS = 5.0;
    /** Réponse juste en moins de… (secondes) sur une autre question. */
    public const FAST_SECONDS = 2.0;
    /** Nombre minimal de questions pour juger de la régularité. */
    public const REGULARITY_MIN_QUESTIONS = 5;
    /** Écart relatif (écart type / moyenne) en dessous duquel la régularité est inhabituelle. */
    public const REGULARITY_MAX_CV = 0.15;

    /**
     * @param array<int, float|null> $durations index de question => secondes passées (null si jamais affichée)
     * @param list<Signal>           $signals
     * @param array<string, int>     $counters  nombre d'événements par type
     */
    private function __construct(
        public array $durations,
        public array $signals,
        public array $counters,
        public int $awayMs,
    ) {
    }

    /**
     * @param list<JournalEvent> $events  journal dans l'ordre du serveur
     * @param list<bool>         $results correction de chaque question (vide si non envoyée)
     * @param list<bool>         $hasCode présence d'un extrait de code pour chaque question
     */
    public static function analyze(array $events, array $results, array $hasCode): self
    {
        $durations = self::durations($events, \count($hasCode));
        $counters = [];
        $awayMs = 0;
        $pastedChars = 0;
        foreach ($events as $event) {
            $counters[$event['type']] = ($counters[$event['type']] ?? 0) + 1;
            if ('focus_retrouve' === $event['type']) {
                $awayMs += (int) ($event['details']['duree_ms'] ?? 0);
            }
            if ('collage' === $event['type']) {
                $pastedChars += (int) ($event['details']['longueur'] ?? 0);
            }
        }

        $signals = [];

        $fast = [];
        $fastDetails = [];
        foreach ($durations as $index => $seconds) {
            if (null === $seconds || true !== ($results[$index] ?? null)) {
                continue;
            }
            $limit = ($hasCode[$index] ?? false) ? self::FAST_CODE_SECONDS : self::FAST_SECONDS;
            if ($seconds < $limit) {
                $fast[] = $index;
                $fastDetails[] = \sprintf('question %d : %s%s', $index + 1, self::seconds($seconds), ($hasCode[$index] ?? false) ? ' (lecture de code)' : '');
            }
        }
        if ([] !== $fast) {
            $signals[] = self::signal('reponse_eclair', 'attention', \count($fast) > 1 ? 'Réponses justes très rapides' : 'Réponse juste très rapide', implode(' ; ', $fastDetails).'.', $fast);
        }

        $measured = array_values(array_filter($durations, static fn (?float $d): bool => null !== $d && $d > 0));
        if (\count($measured) >= self::REGULARITY_MIN_QUESTIONS) {
            $mean = array_sum($measured) / \count($measured);
            $variance = array_sum(array_map(static fn (float $d): float => ($d - $mean) ** 2, $measured)) / \count($measured);
            $cv = sqrt($variance) / $mean;
            if ($cv < self::REGULARITY_MAX_CV) {
                $signals[] = self::signal('regularite', 'attention', 'Temps de réponse d\'une régularité inhabituelle', \sprintf('écart relatif de %d %% sur %d questions (moyenne %s par question).', (int) round($cv * 100), \count($measured), self::seconds($mean)));
            }
        }

        $exits = $counters['focus_perdu'] ?? 0;
        $hidden = $counters['onglet_masque'] ?? 0;
        if ($exits > 0 || $hidden > 0) {
            $episodes = max($exits, $hidden);
            $level = $episodes >= 3 || $awayMs >= 30_000 ? 'attention' : 'info';
            $detail = \sprintf('%d sortie%s de la page', $episodes, $episodes > 1 ? 's' : '');
            if ($hidden > 0) {
                $detail .= \sprintf(', dont %d changement%s d\'onglet ou mise en veille', $hidden, $hidden > 1 ? 's' : '');
            }
            if ($awayMs > 0) {
                $detail .= ', '.self::seconds($awayMs / 1000).' hors de la page au total';
            }
            $signals[] = self::signal('sorties', $level, 'Sorties de la page du QCM', $detail.'.');
        }

        if (($counters['plein_ecran_sortie'] ?? 0) > 0) {
            $n = $counters['plein_ecran_sortie'];
            $signals[] = self::signal('plein_ecran', 'attention', 'Sortie du plein écran', \sprintf('%d fois après l\'avoir activé.', $n));
        }

        if (($counters['collage'] ?? 0) > 0) {
            $n = $counters['collage'];
            $signals[] = self::signal('collage', 'attention', 'Texte collé dans une réponse', \sprintf('%d collage%s, %d caractère%s au total.', $n, $n > 1 ? 's' : '', $pastedChars, $pastedChars > 1 ? 's' : ''));
        }

        $copies = ($counters['copie_bloquee'] ?? 0) + ($counters['menu_bloque'] ?? 0);
        if ($copies > 0) {
            $signals[] = self::signal('copie', 'info', 'Essais de copie de l\'énoncé', \sprintf('%d essai%s (copie ou clic droit).', $copies, $copies > 1 ? 's' : ''));
        }

        if (($counters['changement_ip'] ?? 0) > 0) {
            $signals[] = self::signal('changement_ip', 'attention', 'Adresse IP changée en cours de test', 'Peut aussi venir d\'un réseau mobile ou d\'un changement de wifi.');
        }
        if (($counters['changement_navigateur'] ?? 0) > 0) {
            $signals[] = self::signal('changement_navigateur', 'attention', 'Navigateur changé en cours de test', 'La tentative a été poursuivie depuis un autre navigateur ou appareil.');
        }

        return new self($durations, $signals, $counters, $awayMs);
    }

    public function hasAttention(): bool
    {
        return [] !== array_filter($this->signals, static fn (array $s): bool => 'attention' === $s['level']);
    }

    /**
     * Durée passée sur chaque question.
     *
     * @param list<JournalEvent> $events
     *
     * @return array<int, float|null>
     */
    private static function durations(array $events, int $total): array
    {
        /** @var array<int, int|null> $ms */
        $ms = array_fill(0, $total, null);
        /** @var int|null $current */
        $current = null;
        $since = 0;
        $close = static function (int $at) use (&$ms, &$current, &$since): void {
            if (null !== $current && $at >= $since) {
                $ms[$current] = ($ms[$current] ?? 0) + ($at - $since);
            }
            $current = null;
        };
        foreach ($events as $event) {
            switch ($event['type']) {
                case 'affichage':
                    $close($event['ms']);
                    if (null !== $event['index'] && $event['index'] >= 0 && $event['index'] < $total) {
                        $current = $event['index'];
                        $since = $event['ms'];
                    }
                    break;
                case 'reponse':
                    if ($current === $event['index']) {
                        $close($event['ms']);
                    }
                    break;
                case 'envoi':
                    $close($event['ms']);
                    break;
            }
        }

        return array_map(static fn (?int $d): ?float => null === $d ? null : $d / 1000, $ms);
    }

    /**
     * @param list<int> $questions
     *
     * @return Signal
     */
    private static function signal(string $code, string $level, string $label, string $detail, array $questions = []): array
    {
        \assert('attention' === $level || 'info' === $level);

        return ['code' => $code, 'level' => $level, 'label' => $label, 'detail' => $detail, 'questions' => $questions];
    }

    public static function seconds(float $seconds): string
    {
        if ($seconds < 60) {
            return str_replace('.', ',', \sprintf('%.1f s', $seconds));
        }
        $minutes = intdiv((int) round($seconds), 60);

        return \sprintf('%d min %02d s', $minutes, (int) round($seconds) % 60);
    }
}
