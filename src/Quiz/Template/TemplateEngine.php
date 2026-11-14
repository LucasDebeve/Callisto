<?php

declare(strict_types=1);

namespace App\Quiz\Template;

use Random\Randomizer;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\SyntaxError;

/**
 * Questions paramétrées : tirage des valeurs puis remplacement des « {{ expression }} » dans les textes.
 *
 * Les expressions sont évaluées par le composant ExpressionLanguage, qui n'exécute aucun code PHP :
 * seules les variables tirées et les fonctions déclarées ci-dessous sont accessibles.
 *
 * Définition d'un paramètre (après lecture du YAML) :
 *   ['entier' => [min, max], 'pas' => 1, 'different_de' => ['autre']]
 *   ['choix' => [valeur, ...], 'different_de' => [...]]
 *   ['nom' => [identifiant, ...], 'different_de' => [...]]
 *
 * @phpstan-type ParamDefinition array{entier?: list<int>, choix?: list<scalar>, nom?: list<string>, pas?: int, different_de?: list<string>}
 */
final class TemplateEngine
{
    public const NAME_PATTERN = '/^[A-Za-z_]\w{0,39}$/';
    private const PLACEHOLDER = '/\{\{\s*(.+?)\s*\}\}/s';
    private const MAX_TRIES = 200;

    private ExpressionLanguage $language;

    public function __construct()
    {
        $this->language = new ExpressionLanguage();
        foreach (self::functions() as $name => $callable) {
            $this->language->addFunction(new ExpressionFunction(
                $name,
                static fn (): string => throw new \LogicException('Compilation non prise en charge.'),
                static fn (array $variables, mixed ...$args): mixed => $callable(...$args),
            ));
        }
    }

    /**
     * Fonctions utilisables dans les calculs et les textes.
     *
     * @return array<string, \Closure>
     */
    public static function functions(): array
    {
        return [
            // base(173, 2) = "10101101" ; base(255, 16) = "FF"
            'base' => static function (mixed $n, mixed $b): string {
                $b = self::int($b, 'base');
                if ($b < 2 || $b > 36) {
                    throw new TemplateException('base() : la base doit être comprise entre 2 et 36.');
                }
                $n = self::int($n, 'base');

                return ($n < 0 ? '-' : '').strtoupper(base_convert((string) abs($n), 10, $b));
            },
            // entier("10101101", 2) = 173
            'entier' => static function (mixed $s, mixed $b = 10): int {
                $s = strtolower(trim((string) $s));
                $b = self::int($b, 'entier');
                if ('' === $s || !preg_match('/^-?[0-9a-z]+$/', $s)) {
                    throw new TemplateException(\sprintf('entier() : « %s » n\'est pas un nombre.', $s));
                }

                return (str_starts_with($s, '-') ? -1 : 1) * (int) base_convert(ltrim($s, '-'), $b, 10);
            },
            // pad("101", 8) = "00000101"
            'pad' => static fn (mixed $s, mixed $width, mixed $char = '0'): string => str_pad((string) $s, self::int($width, 'pad'), (string) $char, \STR_PAD_LEFT),
            'div' => static function (mixed $a, mixed $b): int {
                $b = self::int($b, 'div');
                if (0 === $b) {
                    throw new TemplateException('div() : division par zéro.');
                }

                return intdiv(self::int($a, 'div'), $b);
            },
            'abs' => static fn (mixed $n): int|float => abs(self::number($n)),
            'min' => static fn (mixed ...$n): mixed => min(...$n),
            'max' => static fn (mixed ...$n): mixed => max(...$n),
            'str' => static fn (mixed $v): string => self::stringify($v),
            'upper' => static fn (mixed $s): string => mb_strtoupper((string) $s),
            'lower' => static fn (mixed $s): string => mb_strtolower((string) $s),
            'len' => static fn (mixed $s): int => mb_strlen((string) $s),
        ];
    }

    /**
     * Tire les valeurs des paramètres puis évalue les calculs, dans l'ordre de déclaration.
     *
     * @param array<string, ParamDefinition> $definitions
     * @param array<string, string>          $computations nom => expression
     *
     * @return array<string, scalar>
     */
    public function instantiate(array $definitions, array $computations, Randomizer $random): array
    {
        $values = [];
        foreach ($definitions as $name => $definition) {
            $exclude = $definition['different_de'] ?? [];
            for ($try = 0;; ++$try) {
                if ($try >= self::MAX_TRIES) {
                    throw new TemplateException(\sprintf('paramètre « %s » : impossible de tirer une valeur différente de %s.', $name, implode(', ', $exclude)));
                }
                $value = $this->draw($name, $definition, $random);
                $clash = false;
                foreach ($exclude as $other) {
                    if (\array_key_exists($other, $values) && $values[$other] === $value) {
                        $clash = true;
                    }
                }
                if (!$clash) {
                    break;
                }
            }
            $values[$name] = $value;
        }

        foreach ($computations as $name => $expression) {
            $result = $this->evaluate($expression, $values);
            if (!\is_scalar($result)) {
                throw new TemplateException(\sprintf('calcul « %s » : le résultat doit être un nombre, un texte ou un booléen.', $name));
            }
            $values[$name] = $result;
        }

        return $values;
    }

    /**
     * Remplace chaque « {{ expression }} » par sa valeur.
     *
     * @param array<string, scalar> $values
     */
    public function render(string $template, array $values): string
    {
        return (string) preg_replace_callback(
            self::PLACEHOLDER,
            fn (array $m): string => self::stringify($this->evaluate($m[1], $values)),
            $template,
        );
    }

    public static function hasPlaceholder(string $text): bool
    {
        return 1 === preg_match(self::PLACEHOLDER, $text);
    }

    /**
     * @param array<string, scalar> $values
     */
    public function evaluate(string $expression, array $values): mixed
    {
        try {
            return $this->language->evaluate($expression, $values);
        } catch (SyntaxError $e) {
            throw new TemplateException(\sprintf('expression « %s » invalide : %s', $expression, $e->getMessage()), 0, $e);
        } catch (TemplateException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new TemplateException(\sprintf('expression « %s » : %s', $expression, $e->getMessage()), 0, $e);
        }
    }

    /**
     * Texte affiché pour une valeur, à la manière de Python (True/False, entiers sans décimales).
     */
    public static function stringify(mixed $value): string
    {
        return match (true) {
            \is_bool($value) => $value ? 'True' : 'False',
            \is_int($value), \is_string($value) => (string) $value,
            \is_float($value) => floor($value) === $value && abs($value) < 1e15 ? (string) (int) $value : rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
            null === $value => 'None',
            default => throw new TemplateException('une expression doit produire un nombre, un texte ou un booléen.'),
        };
    }

    /**
     * @param ParamDefinition $definition
     */
    private function draw(string $name, array $definition, Randomizer $random): int|float|string|bool
    {
        if (isset($definition['entier'])) {
            [$min, $max] = $definition['entier'] + [0, 0];
            $step = max(1, $definition['pas'] ?? 1);
            if ($max < $min) {
                throw new TemplateException(\sprintf('paramètre « %s » : intervalle vide.', $name));
            }

            return $min + $step * $random->getInt(0, intdiv($max - $min, $step));
        }
        $list = $definition['choix'] ?? $definition['nom'] ?? [];
        if ([] === $list) {
            throw new TemplateException(\sprintf('paramètre « %s » : aucune valeur possible.', $name));
        }

        return $list[$random->getInt(0, \count($list) - 1)];
    }

    private static function int(mixed $value, string $function): int
    {
        if (\is_int($value) || (\is_float($value) && floor($value) === $value) || (\is_string($value) && preg_match('/^-?\d+$/', $value))) {
            return (int) $value;
        }
        throw new TemplateException(\sprintf('%s() attend un nombre entier.', $function));
    }

    private static function number(mixed $value): int|float
    {
        if (\is_int($value) || \is_float($value)) {
            return $value;
        }
        if (\is_string($value) && is_numeric($value)) {
            return $value + 0;
        }
        throw new TemplateException('un nombre est attendu.');
    }
}
