<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Quiz\Template\TemplateEngine;
use App\Quiz\Template\TemplateException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class TemplateEngineTest extends TestCase
{
    private function random(int $seed): Randomizer
    {
        return new Randomizer(new Xoshiro256StarStar($seed));
    }

    public function testFunctionsAndRendering(): void
    {
        $engine = new TemplateEngine();
        $values = ['n' => 173, 'v' => 'total', 'ok' => true];

        self::assertSame('173 = 10101101 = AD', $engine->render('{{ n }} = {{ base(n, 2) }} = {{ base(n, 16) }}', $values));
        self::assertSame('00001101 | 173 | 43 | True | total_2', $engine->render('{{ pad(base(13, 2), 8) }} | {{ entier("10101101", 2) }} | {{ div(n, 4) }} | {{ ok }} | {{ v ~ "_2" }}', $values));
        self::assertSame('2.5 | 3', $engine->render('{{ 5 / 2 }} | {{ 6 / 2 }}', []));
        self::assertTrue(TemplateEngine::hasPlaceholder('x {{ n }}'));
        self::assertFalse(TemplateEngine::hasPlaceholder('aucun gabarit'));
    }

    public function testSameSeedGivesSameValuesAndConstraintsHold(): void
    {
        $engine = new TemplateEngine();
        $definitions = [
            'n' => ['entier' => [128, 255]],
            'p' => ['entier' => [0, 100], 'pas' => 10],
            'v' => ['nom' => ['total', 'acc']],
            'w' => ['nom' => ['total', 'acc'], 'different_de' => ['v']],
        ];
        $first = $engine->instantiate($definitions, ['b' => 'base(n, 2)'], $this->random(7));

        self::assertSame($first, $engine->instantiate($definitions, ['b' => 'base(n, 2)'], $this->random(7)));
        $seen = [];
        for ($seed = 1; $seed <= 60; ++$seed) {
            $values = $engine->instantiate($definitions, ['b' => 'base(n, 2)'], $this->random($seed));
            self::assertGreaterThanOrEqual(128, $values['n']);
            self::assertLessThanOrEqual(255, $values['n']);
            self::assertSame(0, (int) $values['p'] % 10);
            self::assertNotSame($values['v'], $values['w']);
            self::assertSame(decbin((int) $values['n']), $values['b']);
            $seen[(int) $values['n']] = true;
        }
        self::assertGreaterThan(20, \count($seen), 'Les valeurs varient d\'un élève à l\'autre.');
    }

    public function testUnknownFunctionIsReported(): void
    {
        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageMatches('/inconnue/');
        (new TemplateEngine())->render('{{ inconnue(1) }}', []);
    }

    public function testImpossibleConstraintIsReported(): void
    {
        $this->expectException(TemplateException::class);
        (new TemplateEngine())->instantiate(['a' => ['choix' => [1]], 'b' => ['choix' => [1], 'different_de' => ['a']]], [], $this->random(1));
    }

    public function testExpressionsCannotReachPhp(): void
    {
        $this->expectException(TemplateException::class);
        (new TemplateEngine())->render('{{ system("ls") }}', []);
    }
}
