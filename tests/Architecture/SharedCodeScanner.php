<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Architecture;

use PhpToken;
use ReflectionClass;
use ReflectionFunction;

/**
 * Finds everything in a PHP file that comes from neither PHP itself nor the shared packages.
 *
 * It works from what is allowed, not from a list of CMS names, so it also finds libraries and names nobody
 * thought of. Text and comments are not checked, except that a few CMS markers are refused in texts.
 */
final class SharedCodeScanner
{
    private const CMS_MARKERS = '/joomla|_jexec|\bjpath_|wordpress|\bwp_|\babspath\b|#__|com_sfpagebuilder/i';

    private const BUILT_IN_NAMES = [
        'self', 'static', 'parent', 'true', 'false', 'null', 'mixed', 'never', 'void', 'int', 'float', 'string', 'bool',
        'array', 'callable', 'iterable', 'object',
    ];

    /** @var string[] */
    private array $found = [];

    /**
     * @param string[] $namespaces Namespaces of the shared packages this code may use.
     *
     * @return string[] What is not allowed, with its line.
     */
    public static function scan(string $code, array $namespaces): array
    {
        $scanner = new self($namespaces);
        $scanner->run($code);

        return $scanner->found;
    }

    /**
     * @param string[] $namespaces
     */
    private function __construct(private readonly array $namespaces)
    {
    }

    private function run(string $code): void
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn (PhpToken $token): bool => !$token->isIgnorable()
        ));
        $namespace = '';
        $imports   = [];
        $constants = [];
        $functions = [];
        $depth     = 0;

        // Names that the file declares itself.
        foreach ($tokens as $i => $token) {
            if ($token->is(T_NAMESPACE)) {
                $namespace = $tokens[$i + 1]->text;
            } elseif ($token->is(T_FUNCTION) && $tokens[$i + 1]->is(T_STRING)) {
                $functions[strtolower($tokens[$i + 1]->text)] = true;
            } elseif ($token->is(T_CONST)) {
                $constants[$tokens[$i + 1]->text] = true;
            }
        }

        if (!in_array($namespace, $this->allowedNamespacesOf($namespace), true)) {
            $this->report(1, "namespace $namespace");
        }

        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;
            $next     = $tokens[$i + 1] ?? null;
            $depth   += $token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) ? 1 : ($token->is('}') ? -1 : 0);

            if ($token->is([T_GLOBAL, T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_INLINE_HTML])) {
                $this->report($token->line, trim($token->text));
            } elseif ($token->is(T_VARIABLE) && preg_match('/^\$(GLOBALS|_[A-Z]+)$/', $token->text)) {
                $this->report($token->line, $token->text);
            } elseif (
                $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])
                && preg_match(self::CMS_MARKERS, $token->text)
            ) {
                $this->report($token->line, "text $token->text");
            } elseif ($token->is(T_USE) && $depth === 0) {
                // Grouped and comma-separated imports are refused, which keeps this readable.
                if (!$next->is([T_NAME_QUALIFIED, T_STRING]) || !$tokens[$i + 2]->is([';', T_AS])) {
                    $this->report($token->line, "use $next->text (write one class for each use)");
                    continue;
                }

                $parts = explode('\\', $next->text);
                $alias = $tokens[$i + 2]->is(T_AS) ? $tokens[$i + 3]->text : end($parts);

                $imports[strtolower($alias)] = $next->text;
                $this->checkClass($next->text, $token->line);
            } elseif ($token->is([T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED, T_NAME_RELATIVE])) {
                if (!$previous->is([T_NAMESPACE, T_USE])) {
                    $this->checkQualified($token, $next, $namespace, $imports);
                }
            } elseif ($token->is(T_STRING) && $this->isReference($previous, $next)) {
                $this->checkName($token, $next, $namespace, $imports, $constants, $functions);
            }
        }
    }

    /**
     * @return string[]
     */
    private function allowedNamespacesOf(string $namespace): array
    {
        foreach ($this->namespaces as $allowed) {
            if ($namespace === $allowed || str_starts_with($namespace, "$allowed\\")) {
                return [$namespace];
            }
        }

        return [];
    }

    /**
     * Leaves out names that are only declared, or that belong to an object or class.
     */
    private function isReference(?PhpToken $previous, ?PhpToken $next): bool
    {
        if (
            $previous?->is([
                T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST, T_CLASS,
                T_INTERFACE, T_TRAIT, T_NAMESPACE, T_USE, T_AS, T_GOTO,
            ])
        ) {
            return false;
        }

        // A named argument, as in call(name: 1). "?:" and "case X:" are not affected in a way that hides a name.
        return !($next?->is(':') && $previous?->is(['(', ',']));
    }

    /**
     * @param array<string, string> $imports
     * @param array<string, true>   $constants
     * @param array<string, true>   $functions
     */
    private function checkName(
        PhpToken $token,
        ?PhpToken $next,
        string $namespace,
        array $imports,
        array $constants,
        array $functions
    ): void {
        $name = strtolower($token->text);

        if (in_array($name, self::BUILT_IN_NAMES, true) || isset($imports[$name])) {
            return;
        }

        // An unqualified name can be a class or function of the same namespace, or a function or constant of PHP.
        if (
            $this->isOwnClass("$namespace\\$token->text")
            || isset($functions[$name])
            || isset($constants[$token->text])
            || ($next?->is('(') && $this->isPhpFunction($token->text))
            || (!$next?->is(['(', T_DOUBLE_COLON]) && $this->isPhpConstant($token->text))
            || $name === 'strict_types'
        ) {
            return;
        }

        $this->report($token->line, $token->text);
    }

    /**
     * @param array<string, string> $imports
     */
    private function checkQualified(PhpToken $token, ?PhpToken $next, string $namespace, array $imports): void
    {
        $name = ltrim($token->text, '\\');

        if ($token->is(T_NAME_RELATIVE)) {
            $name = $namespace . substr($name, strlen('namespace'));
        } elseif ($token->is(T_NAME_QUALIFIED)) {
            [$first, $rest] = explode('\\', $name, 2);
            $name = ($imports[strtolower($first)] ?? "$namespace\\$first") . "\\$rest";
        } elseif ($next?->is('(') && $this->isPhpFunction($name) || $this->isPhpConstant($name)) {
            return;
        }

        $this->checkClass($name, $token->line);
    }

    private function checkClass(string $class, int $line): void
    {
        $isPhpClass = !str_contains($class, '\\')
            && (class_exists($class) || interface_exists($class))
            && (new ReflectionClass($class))->isInternal();

        if (!$isPhpClass && !$this->isOwnClass($class)) {
            $this->report($line, $class);
        }
    }

    private function isOwnClass(string $class): bool
    {
        return $this->allowedNamespacesOf(substr($class, 0, (int) strrpos($class, '\\'))) !== []
            && (class_exists($class) || interface_exists($class));
    }

    private function isPhpFunction(string $name): bool
    {
        return function_exists($name) && (new ReflectionFunction($name))->isInternal();
    }

    private function isPhpConstant(string $name): bool
    {
        $constants = get_defined_constants(true);
        unset($constants['user']);

        foreach ($constants as $group) {
            if (array_key_exists($name, $group)) {
                return true;
            }
        }

        return false;
    }

    private function report(int $line, string $what): void
    {
        $this->found[] = "line $line: $what";
    }
}
