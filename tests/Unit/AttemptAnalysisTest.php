<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Quiz\Domain\AttemptAnalysis;
use PHPUnit\Framework\TestCase;

final class AttemptAnalysisTest extends TestCase
{
    /**
     * Journal minimal : chaque question affichée puis répondue après la durée indiquée (en ms).
     *
     * @param list<int> $durations
     *
     * @return list<array{type: string, index: ?int, ms: int, details: array<string, scalar|null>}>
     */
    private function journal(array $durations, int $start = 1_000_000): array
    {
        $events = [['type' => 'debut', 'index' => null, 'ms' => $start, 'details' => []]];
        $t = $start;
        foreach ($durations as $index => $duration) {
            $events[] = ['type' => 'affichage', 'index' => $index, 'ms' => $t, 'details' => []];
            $t += $duration;
            $events[] = ['type' => 'reponse', 'index' => $index, 'ms' => $t, 'details' => ['modifiee' => true]];
            $t += 150;
        }
        $events[] = ['type' => 'envoi', 'index' => null, 'ms' => $t, 'details' => []];

        return $events;
    }

    public function testDurationsAreCumulatedPerQuestion(): void
    {
        $events = $this->journal([4000, 9000]);
        // L'élève revient sur la question 1 pendant 3 s.
        $events[] = ['type' => 'affichage', 'index' => 0, 'ms' => 2_000_000, 'details' => []];
        $events[] = ['type' => 'reponse', 'index' => 0, 'ms' => 2_003_000, 'details' => []];
        $analysis = AttemptAnalysis::analyze($events, [false, false], [false, false]);

        self::assertEqualsWithDelta(7.0, $analysis->durations[0], 0.001);
        self::assertEqualsWithDelta(9.0, $analysis->durations[1], 0.001);
        self::assertSame([], $analysis->signals);
    }

    public function testFastCorrectAnswerOnCodeQuestionIsSignalled(): void
    {
        $analysis = AttemptAnalysis::analyze($this->journal([1800, 1500, 30000]), [true, false, true], [true, false, false]);

        $fast = array_values(array_filter($analysis->signals, static fn (array $s) => 'reponse_eclair' === $s['code']));
        self::assertCount(1, $fast);
        self::assertSame([0], $fast[0]['questions'], 'Une réponse fausse rapide n\'est pas un indice.');
        self::assertStringContainsString('lecture de code', $fast[0]['detail']);
        self::assertTrue($analysis->hasAttention());
    }

    public function testSuspiciousRegularity(): void
    {
        $regular = AttemptAnalysis::analyze($this->journal([10000, 10400, 9800, 10100, 9900, 10200]), array_fill(0, 6, false), array_fill(0, 6, false));
        $natural = AttemptAnalysis::analyze($this->journal([6000, 21000, 9000, 35000, 12000, 8000]), array_fill(0, 6, false), array_fill(0, 6, false));

        self::assertContains('regularite', array_column($regular->signals, 'code'));
        self::assertNotContains('regularite', array_column($natural->signals, 'code'));
    }

    public function testClientEventsBecomeSignals(): void
    {
        $events = $this->journal([20000, 20000, 25000]);
        $at = 1_100_000;
        foreach ([
            ['focus_perdu', []], ['onglet_masque', []], ['onglet_visible', ['duree_ms' => 40000]], ['focus_retrouve', ['duree_ms' => 41000]],
            ['plein_ecran_entree', []], ['plein_ecran_sortie', []],
            ['collage', ['longueur' => 12]], ['copie_bloquee', []], ['changement_ip', ['avant' => '1.1.1.1', 'apres' => '2.2.2.2']],
        ] as [$type, $details]) {
            $events[] = ['type' => $type, 'index' => 1, 'ms' => $at += 100, 'details' => $details];
        }
        $analysis = AttemptAnalysis::analyze($events, [false, false, false], [false, false, false]);
        $byCode = array_column($analysis->signals, null, 'code');

        self::assertSame('attention', $byCode['sorties']['level'], '41 s hors de la page.');
        self::assertSame(41000, $analysis->awayMs);
        self::assertStringContainsString('12 caractères', $byCode['collage']['detail']);
        self::assertSame('info', $byCode['copie']['level']);
        self::assertArrayHasKey('plein_ecran', $byCode);
        self::assertArrayHasKey('changement_ip', $byCode);
    }

    public function testFormatting(): void
    {
        self::assertSame('1,4 s', AttemptAnalysis::seconds(1.42));
        self::assertSame('2 min 05 s', AttemptAnalysis::seconds(125));
    }
}
