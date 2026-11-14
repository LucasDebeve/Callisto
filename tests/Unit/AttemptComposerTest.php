<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Content\Markdown\MarkdownRenderer;
use App\Quiz\Domain\QuestionType;
use App\Quiz\Entity\Question;
use App\Quiz\Service\AttemptComposer;
use App\Quiz\Template\QuestionInstantiator;
use App\Quiz\Template\TemplateEngine;
use PHPUnit\Framework\TestCase;

final class AttemptComposerTest extends TestCase
{
    private function composer(): AttemptComposer
    {
        return new AttemptComposer(new QuestionInstantiator(new TemplateEngine(), new MarkdownRenderer()));
    }

    /** @return list<Question> */
    private function pool(): array
    {
        $pool = [];
        foreach (range(1, 6) as $i) {
            $q = new Question('q'.$i, 'savoir', QuestionType::Single);
            $q->update('savoir', QuestionType::Single, '<p>Question '.$i.'</p>', null, [
                ['key' => 'a', 'html' => 'A', 'correct' => true],
                ['key' => 'b', 'html' => 'B', 'correct' => false],
                ['key' => 'c', 'html' => 'C', 'correct' => false],
            ], [], null);
            $pool[] = $q;
        }
        $param = new Question('q0-param', 'savoir', QuestionType::Single);
        $param->update('savoir', QuestionType::Single, 'exemple', null, [], [], null, [
            'parameters' => ['n' => ['entier' => [128, 255]]],
            'computations' => ['b' => 'base(n, 2)'],
            'prompt' => 'Que vaut `{{ b }}` en base 10 ?',
            'code' => 'print({{ n }})',
            'language' => 'python',
            'choices' => [['texte' => '{{ n }}', 'juste' => true], ['texte' => '{{ n + 1 }}', 'juste' => false]],
            'accepted' => [],
            'explanation' => '{{ b }} vaut {{ n }}.',
        ]);
        $pool[] = $param;

        return $pool;
    }

    public function testSameSeedRebuildsExactlyWhatTheStudentSaw(): void
    {
        $composer = $this->composer();
        $first = $composer->compose(123456789, $this->pool(), 7);
        // L'ordre de la banque renvoyé par la base ne compte pas.
        $second = $composer->compose(123456789, array_reverse($this->pool()), 7);

        self::assertSame($first, $second);
        self::assertSame(['q0-param', 'q1', 'q2', 'q3', 'q4', 'q5', 'q6'], $first['poolCodes']);
    }

    public function testSeedsChangeQuestionOrderChoiceOrderAndValues(): void
    {
        $composer = $this->composer();
        $orders = [];
        $choiceOrders = [];
        $values = [];
        for ($seed = 1; $seed <= 30; ++$seed) {
            $questions = $composer->compose($seed, $this->pool(), 7)['questions'];
            $orders[implode(',', array_column($questions, 'code'))] = true;
            foreach ($questions as $q) {
                if ('q1' === $q['code']) {
                    $choiceOrders[implode('', array_column($q['choices'], 'key'))] = true;
                }
                if ('q0-param' === $q['code']) {
                    $params = $q['params'] ?? null;
                    self::assertNotNull($params);
                    $n = (int) $params['n'];
                    $values[$n] = true;
                    // La bonne réponse suit la valeur tirée, quel que soit l'ordre d'affichage.
                    $correct = array_values(array_filter($q['choices'], static fn (array $c) => $c['correct']));
                    self::assertStringContainsString((string) $n, $correct[0]['html']);
                    self::assertStringContainsString(decbin($n), $q['promptHtml']);
                    self::assertStringContainsString((string) $n, (string) $q['codeHtml']);
                }
            }
        }

        self::assertGreaterThan(20, \count($orders));
        self::assertGreaterThan(3, \count($choiceOrders));
        self::assertGreaterThan(15, \count($values));
    }

    public function testDrawsAtMostTheBank(): void
    {
        self::assertCount(3, $this->composer()->compose(1, $this->pool(), 3)['questions']);
        self::assertCount(7, $this->composer()->compose(1, $this->pool(), 50)['questions']);
    }
}
