<?php

declare(strict_types=1);

namespace App\Quiz\Service;

use App\Quiz\Entity\Question;
use App\Quiz\Template\QuestionInstantiator;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Composition déterministe d'une tentative à partir d'une graine (EQ2) :
 * tirage et ordre des questions, valeurs des questions paramétrées, ordre des propositions.
 *
 * Tout l'aléa provient d'un unique générateur Xoshiro256** initialisé par la graine et consommé dans un
 * ordre fixe : la même graine et la même banque redonnent exactement le même instantané.
 *
 * @phpstan-import-type Snapshot from \App\Quiz\Entity\Attempt
 */
final readonly class AttemptComposer
{
    public function __construct(private QuestionInstantiator $instantiator)
    {
    }

    public static function newSeed(): int
    {
        return random_int(1, \PHP_INT_MAX);
    }

    /**
     * @param list<Question> $pool questions actives du savoir
     *
     * @return array{questions: list<Snapshot>, poolCodes: list<string>}
     */
    public function compose(int $seed, array $pool, int $count): array
    {
        // L'ordre de la banque ne doit pas dépendre de la base : on trie par code.
        usort($pool, static fn (Question $a, Question $b): int => strcmp($a->getCode(), $b->getCode()));
        $random = new Randomizer(new Xoshiro256StarStar($seed));

        $drawn = [] === $pool || $count <= 0 ? [] : \array_slice($random->shuffleArray($pool), 0, min($count, \count($pool)));

        $questions = [];
        foreach ($drawn as $question) {
            $questions[] = $this->snapshot($question, $random);
        }

        return [
            'questions' => $questions,
            'poolCodes' => array_map(static fn (Question $q): string => $q->getCode(), $pool),
        ];
    }

    /**
     * @return Snapshot
     */
    private function snapshot(Question $question, Randomizer $random): array
    {
        $template = $question->getTemplate();
        if (null === $template) {
            return [
                'code' => $question->getCode(),
                'type' => $question->getType()->value,
                'promptHtml' => $question->getPromptHtml(),
                'codeHtml' => $question->getCodeHtml(),
                'choices' => $random->shuffleArray($question->getChoices()),
                'acceptedAnswers' => $question->getAcceptedAnswers(),
                'explanationHtml' => $question->getExplanationHtml(),
                'params' => null,
            ];
        }

        $instance = $this->instantiator->instantiate($template, $random);
        $choices = array_map(static fn (array $c): array => ['key' => $c['key'], 'html' => $c['html'], 'correct' => $c['correct']], $instance['choices']);

        return [
            'code' => $question->getCode(),
            'type' => $question->getType()->value,
            'promptHtml' => $instance['promptHtml'],
            'codeHtml' => $instance['codeHtml'],
            'choices' => $random->shuffleArray($choices),
            'acceptedAnswers' => $instance['accepted'],
            'explanationHtml' => $instance['explanationHtml'],
            'params' => $instance['values'],
        ];
    }
}
