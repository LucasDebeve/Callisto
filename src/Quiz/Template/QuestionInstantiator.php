<?php

declare(strict_types=1);

namespace App\Quiz\Template;

use App\Content\Markdown\MarkdownRenderer;
use Random\Randomizer;

/**
 * Produit une instance d'une question paramétrée : valeurs tirées, textes remplis puis rendus en HTML.
 * Utilisé par l'import (validation par échantillonnage) et par la composition des tentatives.
 *
 * @phpstan-import-type QuestionTemplate from \App\Quiz\Entity\Question
 *
 * @phpstan-type Instance array{values: array<string, scalar>, promptHtml: string, codeHtml: ?string, choices: list<array{key: string, html: string, correct: bool, text: string}>, accepted: list<string>, explanationHtml: ?string, errors: list<string>}
 */
final readonly class QuestionInstantiator
{
    public function __construct(
        private TemplateEngine $engine,
        private MarkdownRenderer $markdown,
    ) {
    }

    /**
     * @param QuestionTemplate $template
     *
     * @return Instance
     *
     * @throws TemplateException si une expression ne peut pas être évaluée
     */
    public function instantiate(array $template, Randomizer $random): array
    {
        $values = $this->engine->instantiate($template['parameters'], $template['computations'], $random);
        $errors = [];
        $markdown = function (string $text) use ($values, &$errors): string {
            // Pas de résolveur : les liens internes sont interdits dans une question paramétrée.
            $result = $this->markdown->render($this->engine->render($text, $values), null, 3);
            array_push($errors, ...$result->errors);

            return $result->html;
        };

        $choices = [];
        foreach ($template['choices'] as $index => $choice) {
            $text = $this->engine->render($choice['texte'], $values);
            $choices[] = ['key' => \chr(97 + $index), 'html' => $markdown($choice['texte']), 'correct' => $choice['juste'], 'text' => trim($text)];
        }

        return [
            'values' => $values,
            'promptHtml' => $markdown($template['prompt']),
            'codeHtml' => null === $template['code'] ? null : $this->markdown->renderCode($this->engine->render($template['code'], $values), $template['language']),
            'choices' => $choices,
            'accepted' => array_values(array_filter(array_map(fn (string $a): string => trim($this->engine->render($a, $values)), $template['accepted']), static fn (string $a): bool => '' !== $a)),
            'explanationHtml' => null === $template['explanation'] ? null : $markdown($template['explanation']),
            'errors' => array_values(array_unique($errors)),
        ];
    }
}
