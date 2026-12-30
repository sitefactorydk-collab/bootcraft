<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * Checks the CSS of an element that was made on the website, for example by an AI assistant.
 *
 * Only what is known to be harmless passes: the CSS cannot load anything, cannot leave its style tag, and can only
 * reach the element itself and what is inside it. It is never changed, only accepted or refused.
 *
 * Backslashes are refused, because they could hide any name from these checks.
 */
final class StyleSheet
{
    public const MAX_BYTES = 50_000;

    /** Functions in values. url(), image-set() and others that load files are missing on purpose. */
    private const FUNCTIONS = [
        'var', 'env', 'attr', 'calc', 'min', 'max', 'clamp', 'round', 'mod', 'rem', 'abs', 'sign',
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix', 'light-dark',
        'linear-gradient', 'radial-gradient', 'conic-gradient', 'repeating-linear-gradient',
        'repeating-radial-gradient', 'repeating-conic-gradient',
        'translate', 'translatex', 'translatey', 'translatez', 'translate3d', 'scale', 'scalex', 'scaley', 'scalez',
        'scale3d', 'rotate', 'rotatex', 'rotatey', 'rotatez', 'rotate3d', 'skew', 'skewx', 'skewy', 'matrix',
        'matrix3d', 'perspective', 'cubic-bezier', 'steps', 'linear', 'minmax', 'repeat', 'fit-content',
        'blur', 'brightness', 'contrast', 'drop-shadow', 'grayscale', 'hue-rotate', 'invert', 'opacity', 'saturate',
        'sepia', 'inset', 'circle', 'ellipse', 'polygon', 'counter', 'counters',
    ];

    private const SELECTOR_FUNCTIONS = [
        'not', 'is', 'where', 'has', 'nth-child', 'nth-last-child', 'nth-of-type', 'nth-last-of-type', 'lang', 'dir',
    ];

    private const MAX_DEPTH = 5;

    private const TOKEN = '~\G(?:
        (?<space>(?:\s|/\*.*?\*/)+)
        |(?<string>"[^"\r\n\f]*"|\'[^\'\r\n\f]*\')
        |(?<at>@-?[a-z][a-z0-9-]*)
        |(?<number>(?:\d+(?:\.\d+)?|\.\d+)(?:%|[a-z]+)?)
        |(?<function>(?:--|-)?[a-z_\x80-\xff][a-z0-9_\x80-\xff-]*\()
        |(?<ident>(?:--|-)?[a-z_\x80-\xff][a-z0-9_\x80-\xff-]*)
        |(?<hash>\#[a-z0-9_-]+)
        |(?<sign>[]{}()[:;,.>+\~*=|^$!/%-])
    )~isx';

    /** @var list<array{string, string, int}> Kind, text and place of every token. Comments count as spaces. */
    private array $tokens = [];

    private int $next = 0;

    private function __construct(private readonly string $css, private readonly string $prefix)
    {
    }

    /**
     * @param string $prefix What the classes and animations of the element start with, such as "custom-prices".
     *
     * @throws InvalidDefinition
     */
    public static function check(string $css, string $prefix): void
    {
        if (strlen($css) > self::MAX_BYTES) {
            throw new InvalidDefinition('css must not be larger than ' . self::MAX_BYTES . ' bytes');
        }

        $sheet = new self($css, $prefix);
        $sheet->read();
        $sheet->rules(1);

        if ($sheet->peek() !== null) {
            $sheet->fail('there is a } too many');
        }
    }

    /**
     * Whether a class or an animation belongs to the element.
     */
    private function isOwn(string $name): bool
    {
        return preg_match('/^' . preg_quote($this->prefix, '/') . '(?:$|[-_])/D', $name) === 1;
    }

    private function read(): void
    {
        // Also in texts and comments, because "</style>" ends the tag wherever it is.
        if (($at = strpos($this->css, '<')) !== false) {
            $this->tokens = [['', '', $at]];
            $this->fail('the character < is not allowed. In media queries, use min-width and max-width');
        }

        for ($at = 0; $at < strlen($this->css); $at += strlen($match[0])) {
            if (!preg_match(self::TOKEN, $this->css, $match, PREG_UNMATCHED_AS_NULL, $at)) {
                $this->tokens[] = ['', '', $at];
                $this->next     = count($this->tokens) - 1;
                $this->fail(match ($this->css[$at]) {
                    '\\'     => 'backslashes are not allowed. Write special characters directly',
                    '&'      => 'nested rules are not allowed',
                    '"', "'" => 'a text in quotes does not end on its line',
                    default  => 'this character is not allowed here',
                });
            }

            $kinds          = array_filter($match, static fn (?string $text): bool => $text !== null);
            $kind           = (string) array_key_first(array_diff_key($kinds, range(0, 9)));
            $this->tokens[] = [$kind, $match[0], $at];
        }
    }

    /**
     * Rules up to the end, or up to the } around them.
     */
    private function rules(int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            $this->fail('rules are nested too deeply');
        }

        while ($this->skipSpace() !== null && $this->peek() !== '}') {
            if ($this->tokens[$this->next][0] !== 'at') {
                $this->selectors($this->until('{'));
                $this->declarations();

                continue;
            }

            $name = strtolower($this->tokens[$this->next][1]);

            if (in_array($name, ['@media', '@supports', '@container'], true)) {
                $this->next++;
                $this->values($this->until('{'));
                $this->rules($depth + 1);
                $this->close();
            } elseif ($name === '@keyframes') {
                $this->next++;
                $this->keyframes();
            } else {
                $this->fail("$name is not allowed. Only @media, @supports, @container and @keyframes are");
            }
        }
    }

    private function keyframes(): void
    {
        $this->skipSpace();
        $name = $this->peek() ?? '';

        if (!$this->isOwn($name)) {
            $this->fail("the name of an animation must start with $this->prefix");
        }

        $this->next++;

        if ($this->text($this->until('{')) !== '') {
            $this->fail('only a name can follow @keyframes');
        }

        while ($this->skipSpace() !== null && $this->peek() !== '}') {
            $steps = $this->text($this->until('{'));

            if (!preg_match('/^(from|to|[\d.]+%)(\s*,\s*(from|to|[\d.]+%))*$/iD', $steps)) {
                $this->fail('the steps of an animation must be from, to or percentages');
            }

            $this->declarations();
        }

        $this->close();
    }

    /**
     * Every selector starts at the element, and never goes sideways to something outside of it.
     *
     * @param list<array{string, string, int}> $tokens
     */
    private function selectors(array $tokens): void
    {
        $depth      = 0;
        $needsClass = true;
        $hasClass   = false;
        $isEmpty    = true;
        $previous   = '';

        foreach ([...$tokens, ['sign', ',', 0]] as $token) {
            [$kind, $text] = $token;

            if ($kind === 'function' && !in_array(strtolower(rtrim($text, '(')), self::SELECTOR_FUNCTIONS, true)) {
                $this->fail(":$text) is not allowed in a selector");
            }

            if ($depth === 0 && ($kind === 'space' || in_array($text, [',', '>', '+', '~'], true))) {
                if ($kind === 'space' && ($isEmpty || $this->isBeforeCombinator($tokens, $token))) {
                    continue;
                }

                if ($isEmpty) {
                    $this->fail('a selector is incomplete');
                }

                if ($needsClass && !$hasClass) {
                    $this->fail("every selector must start with a class of the element, such as .$this->prefix. After"
                        . ' + or ~, there must be one again');
                }

                $needsClass = $kind !== 'space' && $text !== '>';
                $hasClass   = false;
                $isEmpty    = true;
                $previous   = '';

                continue;
            }

            $isEmpty = false;

            if ($depth === 0 && $previous === '.' && $kind === 'ident' && $this->isOwn($text)) {
                $hasClass = true;
            }

            $isAllowed = $depth > 0 || $kind !== 'sign' || in_array($text, ['.', ':', '*', '['], true);

            if (!$isAllowed || in_array($text, ['{', '}', ';', '!'], true)) {
                $this->fail("$text is not allowed in a selector");
            }

            $depth   += $kind === 'function' || $text === '[' || $text === '(' ? 1 : 0;
            $depth   -= $text === ']' || $text === ')' ? 1 : 0;
            $previous = $text;
        }
    }

    /**
     * @param list<array{string, string, int}> $tokens
     * @param array{string, string, int}       $space
     */
    private function isBeforeCombinator(array $tokens, array $space): bool
    {
        $following = $tokens[(int) array_search($space, $tokens, true) + 1][1] ?? ',';

        return in_array($following, [',', '>', '+', '~'], true);
    }

    /**
     * What is between { and }.
     */
    private function declarations(): void
    {
        while ($this->skipSpace() !== null && $this->peek() !== '}') {
            if ($this->peek() === ';') {
                $this->next++;

                continue;
            }

            if ($this->tokens[$this->next][0] !== 'ident') {
                $this->fail('here must be the name of a property');
            }

            $this->next++;
            $this->skipSpace();

            if ($this->peek() !== ':') {
                $this->fail('a property needs a colon and a value. Nested rules are not allowed');
            }

            $this->next++;
            $this->values($this->until(';', '}'));
        }

        $this->close();
    }

    /**
     * @param list<array{string, string, int}> $tokens
     */
    private function values(array $tokens): void
    {
        foreach ($tokens as [$kind, $text]) {
            if ($kind === 'function' && !in_array(strtolower(rtrim($text, '(')), self::FUNCTIONS, true)) {
                $this->fail(str_contains(strtolower($text), 'url') || str_contains(strtolower($text), 'image')
                    ? "$text) is not allowed, because CSS must not load anything"
                    : "the function $text) is not allowed");
            }

            if ($kind === 'at') {
                $this->fail("$text is not allowed here");
            }
        }
    }

    /**
     * Everything up to one of the signs. Brackets must be closed before it, because browsers look for their end first.
     * Moves behind a {, but not behind the others.
     *
     * @return list<array{string, string, int}>
     */
    private function until(string ...$ends): array
    {
        $found = [];
        $open  = [];

        for (; $this->next < count($this->tokens); $this->next++) {
            [$kind, $text] = $this->tokens[$this->next];

            if ($open === [] && in_array($text, $ends, true)) {
                $this->next += $text === '{' ? 1 : 0;

                return $found;
            }

            if (in_array($text, ['{', '}', ';'], true)) {
                $this->fail($open === [] ? "$text is not allowed here" : "a bracket is not closed before $text");
            }

            if ($kind === 'function' || $text === '(') {
                $open[] = ')';
            } elseif ($text === '[') {
                $open[] = ']';
            } elseif (($text === ')' || $text === ']') && array_pop($open) !== $text) {
                $this->fail("$text closes nothing");
            }

            $found[] = $this->tokens[$this->next];
        }

        $this->fail('the end is missing');
    }

    private function close(): void
    {
        if ($this->peek() !== '}') {
            $this->fail('a } is missing');
        }

        $this->next++;
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->next][1] ?? null;
    }

    private function skipSpace(): ?string
    {
        while (($this->tokens[$this->next][0] ?? '') === 'space') {
            $this->next++;
        }

        return $this->peek();
    }

    /**
     * @param list<array{string, string, int}> $tokens
     */
    private function text(array $tokens): string
    {
        return trim(implode('', array_map(
            static fn (array $token): string => $token[0] === 'space' ? ' ' : $token[1],
            $tokens
        )));
    }

    private function fail(string $message): never
    {
        $at   = $this->tokens[$this->next][2] ?? strlen($this->css);
        $line = substr_count($this->css, "\n", 0, $at) + 1;

        throw new InvalidDefinition("css, line $line: $message");
    }
}
