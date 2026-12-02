<?php

use Wikimedia\CSS\Grammar\Alternative;
use Wikimedia\CSS\Grammar\Juxtaposition;
use Wikimedia\CSS\Grammar\KeywordMatcher;
use Wikimedia\CSS\Grammar\Matcher;
use Wikimedia\CSS\Grammar\MatcherFactory;
use Wikimedia\CSS\Grammar\NothingMatcher;
use Wikimedia\CSS\Grammar\Quantifier;
use Wikimedia\CSS\Grammar\UrlMatcher;
use Wikimedia\CSS\Objects\AtRule;
use Wikimedia\CSS\Objects\ComponentValue;
use Wikimedia\CSS\Objects\ComponentValueList;
use Wikimedia\CSS\Objects\CSSFunction;
use Wikimedia\CSS\Objects\CSSObject;
use Wikimedia\CSS\Objects\Declaration;
use Wikimedia\CSS\Objects\DeclarationList;
use Wikimedia\CSS\Objects\QualifiedRule;
use Wikimedia\CSS\Objects\Rule;
use Wikimedia\CSS\Objects\SimpleBlock;
use Wikimedia\CSS\Objects\Stylesheet;
use Wikimedia\CSS\Objects\Token;
use Wikimedia\CSS\Parser\DataSourceTokenizer;
use Wikimedia\CSS\Parser\Parser;
use Wikimedia\CSS\Parser\StringDataSource;
use Wikimedia\CSS\Parser\Tokenizer;
use Wikimedia\CSS\Sanitizer\FontFaceAtRuleSanitizer;
use Wikimedia\CSS\Sanitizer\KeyframesAtRuleSanitizer;
use Wikimedia\CSS\Sanitizer\MediaAtRuleSanitizer;
use Wikimedia\CSS\Sanitizer\PropertySanitizer;
use Wikimedia\CSS\Sanitizer\RuleSanitizer;
use Wikimedia\CSS\Sanitizer\Sanitizer;
use Wikimedia\CSS\Sanitizer\StyleAttributeSanitizer;
use Wikimedia\CSS\Sanitizer\StylePropertySanitizer;
use Wikimedia\CSS\Sanitizer\StyleRuleSanitizer;
use Wikimedia\CSS\Sanitizer\StylesheetSanitizer;
use Wikimedia\CSS\Sanitizer\SupportsAtRuleSanitizer;
use Wikimedia\CSS\Util;

/*
 +-----------------------------------------------------------------------+
 | This file is part of the Roundcube Webmail client                     |
 |                                                                       |
 | Copyright (C) The Roundcube Dev Team                                  |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 | See the README file for a full license statement.                     |
 |                                                                       |
 | PURPOSE:                                                              |
 |   CSS sanitizer based on the parser of wikimedia/css-sanitizer        |
 +-----------------------------------------------------------------------+
*/

/**
 * CSS sanitizer for style elements, style attributes and the CSS values
 * of SVG presentation attributes.
 *
 * The CSS is parsed with a CSS Syntax Level 3 parser. Only rules, selectors
 * and property values known to the grammar of wikimedia/css-sanitizer are kept,
 * everything else is dropped. Every URL goes through a callback.
 *
 * Input that is too large or too deeply nested is dropped as a whole: matching nested
 * functions against the grammar takes time exponential in the depth, and the lists
 * of the parser take time quadratic in their length. The limits are far above what
 * e-mail templates use.
 *
 * All input sanitized until the next call of reset_budget() shares a budget, so the time
 * spent on the CSS of a message is limited no matter how many style elements and attributes
 * it has. Input beyond the budget is dropped as a whole.
 */
class rcube_css_sanitizer
{
    /** Maximum nesting of functions and blocks, the block of a rule is level 1 */
    private const MAX_DEPTH = 5;

    /** Maximum number of component values in one block or function, and of rules in a style sheet */
    private const MAX_ITEMS = 5000;

    /** Maximum size of the input in bytes */
    private const MAX_SIZE = 131072;

    /** Maximum nesting of math functions, a function or block in a math function is one level more */
    private const MAX_MATH_DEPTH = 2;

    /** Bytes of input in a budget */
    private const BUDGET_SIZE = 524288;

    /** Cost of the input in a budget, see scan() */
    private const BUDGET_COST = 350000;

    /** Cost of each input, of each statement, and of each math function (or function or block in it), see scan() */
    private const INPUT_COST = 8;
    private const STATEMENT_COST = 4;
    private const MATH_COST = 64;

    /** See scan() */
    private const LONG_LIST = 8;

    /** Shorthands whose grammar takes several times longer to match than that of other properties */
    private const PROPERTY_COST = ['grid' => 4, 'grid-template' => 4];

    /** Math functions of the grammar */
    private const MATH_FUNCTIONS = [
        'calc', 'min', 'max', 'clamp', 'round', 'mod', 'rem', 'sin', 'cos', 'tan', 'asin', 'acos', 'atan', 'atan2',
        'pow', 'sqrt', 'hypot', 'log', 'exp', 'abs', 'sign',
    ];

    /**
     * Media features of older browsers, common in e-mail templates, that the grammar does not know.
     * They are matched like the standard feature that takes the same kind of value.
     */
    private const MEDIA_FEATURES = [
        '-webkit-device-pixel-ratio' => 'aspect-ratio',
        '-webkit-min-device-pixel-ratio' => 'min-aspect-ratio',
        '-webkit-max-device-pixel-ratio' => 'max-aspect-ratio',
        'device-pixel-ratio' => 'aspect-ratio',
        'min-device-pixel-ratio' => 'min-aspect-ratio',
        'max-device-pixel-ratio' => 'max-aspect-ratio',
        'min--moz-device-pixel-ratio' => 'min-aspect-ratio',
        'max--moz-device-pixel-ratio' => 'max-aspect-ratio',
        '-o-min-device-pixel-ratio' => 'min-aspect-ratio',
        '-o-max-device-pixel-ratio' => 'max-aspect-ratio',
        '-ms-high-contrast' => 'forced-colors',
    ];

    /** Token types that open a function or block, with the token type that closes it */
    private const BLOCKS = [
        Token::T_FUNCTION => Token::T_RIGHT_PAREN,
        Token::T_LEFT_PAREN => Token::T_RIGHT_PAREN,
        Token::T_LEFT_BRACKET => Token::T_RIGHT_BRACKET,
        Token::T_LEFT_BRACE => Token::T_RIGHT_BRACE,
    ];

    /** @var ?rcube_css_sanitizer */
    private static $instance;

    /** @var int Bytes left in the budget */
    private static $budget_size = self::BUDGET_SIZE;

    /** @var int Cost left in the budget */
    private static $budget_cost = self::BUDGET_COST;

    /** @var StylesheetSanitizer */
    private $stylesheet_sanitizer;

    /** @var StyleAttributeSanitizer */
    private $declarations_sanitizer;

    /** @var PropertySanitizer */
    private $property_sanitizer;

    /** @var array<string, string> URLs accepted in the running call, original => replacement */
    private $urls = [];

    /** @var int Number of URLs rejected in the last call */
    private $blocked = 0;

    /** @var array<string, ComponentValue[]> Parsed container selectors */
    private $containers = [];

    /** @var array<string, string> Results for declaration lists without URLs, style attributes repeat a lot */
    private $declarations_cache = [];

    /** @var array<string, ?string> Results for single values without URLs, SVG attributes repeat a lot */
    private $values_cache = [];

    /**
     * Get the shared instance. Building the grammar is the expensive part,
     * so it is done once per request.
     */
    public static function get_instance(): self
    {
        if (!self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        $factory = new class(function ($url) {
            return isset($this->urls[$url]);
        }) extends MatcherFactory {
            /** @var callable */
            private $url_check;

            public function __construct(callable $url_check)
            {
                $this->url_check = $url_check;
            }

            #[\Override]
            public function url($type)
            {
                return $this->cache[__METHOD__] ??= new UrlMatcher($this->url_check);
            }

            // Strings are URLs only in @import and @namespace, which are not allowed
            #[\Override]
            public function urlstring($type)
            {
                return $this->cache[__METHOD__] ??= new NothingMatcher();
            }
        };

        $properties = new class($factory) extends StylePropertySanitizer {
            public function __construct(MatcherFactory $factory)
            {
                parent::__construct($factory);

                // Remove 'page' property (#7604)
                $known = $this->getKnownProperties();
                unset($known['page']);
                $this->setKnownProperties($known);

                // Properties common in e-mail templates the grammar does not include
                $size_adjust = new Alternative([new KeywordMatcher(['none', 'auto']), $factory->percentage()]);
                $this->addKnownProperties([
                    'color-scheme' => new Alternative([
                        new KeywordMatcher('normal'),
                        Quantifier::plus(new KeywordMatcher(['light', 'dark', 'only'])),
                    ]),
                    '-webkit-text-size-adjust' => $size_adjust,
                    '-ms-text-size-adjust' => $size_adjust,
                    '-webkit-hyphens' => $known['hyphens'],
                    '-webkit-font-smoothing' => new KeywordMatcher(['auto', 'none', 'antialiased', 'subpixel-antialiased']),
                    '-moz-osx-font-smoothing' => new KeywordMatcher(['auto', 'grayscale']),
                ]);

                // SVG paint and marker properties (SVG 2), also used for the SVG presentation attributes
                $paint = new Alternative([
                    new KeywordMatcher(['none', 'context-fill', 'context-stroke']),
                    $factory->color(),
                    new Juxtaposition([
                        $factory->url('svg'),
                        Quantifier::optional(new Alternative([new KeywordMatcher('none'), $factory->color()])),
                    ]),
                ]);
                $marker = new Alternative([new KeywordMatcher('none'), $factory->url('svg')]);
                $this->addKnownProperties([
                    'fill' => $paint,
                    'stroke' => $paint,
                    'marker-start' => $marker,
                    'marker-mid' => $marker,
                    'marker-end' => $marker,
                ]);
            }

            #[\Override]
            protected function doSanitize(CSSObject $object)
            {
                if ($object instanceof Declaration) {
                    $object = $this->fix_units($object);
                }

                $result = parent::doSanitize($object);

                // Convert position:fixed to position:absolute (#5264)
                if ($result instanceof Declaration && strtolower($result->getName()) === 'position'
                    && strtolower(trim(Util::stringify($result->getValue()))) === 'fixed'
                ) {
                    $result = Parser::newFromString('position: absolute')->parseDeclaration();
                }

                return $result;
            }

            // Add 'px' to unitless integer values of position and size properties (#1488535)
            private function fix_units(Declaration $decl): Declaration
            {
                $name = strtolower($decl->getName());

                if (preg_match('/^(left|right|top|bottom|width|height)/', $name)) {
                    $values = [];
                    foreach ($decl->getValue() as $value) {
                        if (!$value instanceof Token || $value->type() !== Token::T_WHITESPACE) {
                            $values[] = $value;
                        }
                    }

                    if (count($values) == 1 && $values[0] instanceof Token && $values[0]->type() === Token::T_NUMBER
                        && preg_match('/^[0-9]+$/', (string) $values[0]) && (string) $values[0] !== '0'
                        && ($fixed = Parser::newFromString($name . ': ' . $values[0] . 'px')->parseDeclaration())
                    ) {
                        $fixed->setImportant($decl->getImportant());
                        return $fixed;
                    }
                }

                return $decl;
            }
        };

        $layer = new class($factory) extends RuleSanitizer {
            /** @var RuleSanitizer[] */
            public $rule_sanitizers = [];

            /** @var Matcher */
            private $names;

            /** @var Matcher */
            private $name;

            public function __construct(MatcherFactory $factory)
            {
                $this->names = Quantifier::hash($factory->ident());
                $this->name = Quantifier::optional($factory->ident());
            }

            #[\Override]
            public function handlesRule(Rule $rule)
            {
                return $rule instanceof AtRule && !strcasecmp($rule->getName(), 'layer');
            }

            #[\Override]
            protected function doSanitize(CSSObject $object)
            {
                if (!$object instanceof AtRule || !$this->handlesRule($object)) {
                    $this->sanitizationError('expected-at-rule', $object, ['layer']);
                    return null;
                }

                $matcher = $object->getBlock() ? $this->name : $this->names;

                if (!$matcher->matchAgainst($object->getPrelude(), ['mark-significance' => true])) {
                    $this->sanitizationError('invalid-layer-name', $object);
                    return null;
                }

                $result = clone $object;
                $this->fixPreludeWhitespace($result, false);

                if ($block = $result->getBlock()) {
                    $this->sanitizeRuleBlock($block, $this->rule_sanitizers);
                }

                return $result;
            }
        };

        $media = new MediaAtRuleSanitizer(self::media_query_list($factory));
        $supports = new SupportsAtRuleSanitizer($factory, ['declarationSanitizer' => $properties]);

        // Matching a selector list is the expensive part for large style sheets. Whether a list is valid
        // does not depend on the names of type, class and ID selectors, so the result is kept per "shape"
        // of the list, the list with these names left out. The marks the matcher sets on white-space
        // tokens are not needed, scope_selectors() prints the selectors without them.
        $style = new class($factory->cssSelectorList(), $properties) extends StyleRuleSanitizer {
            /** @var array<string, bool> */
            private $shapes = [];

            #[\Override]
            protected function doSanitize(CSSObject $object)
            {
                if (!$object instanceof QualifiedRule) {
                    return parent::doSanitize($object);
                }

                $key = self::shape($object->getPrelude());

                if (!isset($this->shapes[$key])) {
                    $result = parent::doSanitize($object);

                    if (count($this->shapes) >= 1000) {
                        $this->shapes = [];
                    }
                    $this->shapes[$key] = $result !== null;

                    return $result;
                }

                if (!$this->shapes[$key]) {
                    return null;
                }

                // What parent::doSanitize() does after matching the selector list
                $result = clone $object;
                $this->sanitizeDeclarationBlock($result->getBlock(), $this->propertySanitizer);

                return $result;
            }

            /**
             * The tokens of a selector list, without the names of type, class and ID selectors
             * (identifiers and hashes on the top level, except an identifier right after a colon)
             */
            private static function shape(ComponentValueList $prelude): string
            {
                $shape = [];
                $after_colon = false;

                foreach ($prelude as $value) {
                    if ($value instanceof Token) {
                        if ($value->type() === Token::T_IDENT && !$after_colon) {
                            $shape[] = [Token::T_IDENT];
                        } elseif ($value->type() === Token::T_HASH) {
                            $shape[] = [Token::T_HASH, $value->typeFlag()];
                        } else {
                            $shape[] = [$value->type(), (string) $value];
                        }

                        $after_colon = $value->type() === Token::T_COLON;
                    } else {
                        // Functions and blocks (e.g. :not(), attribute selectors) with all their tokens
                        foreach ($value->toTokenArray() as $token) {
                            $shape[] = [$token->type(), (string) $token];
                        }

                        $after_colon = false;
                    }
                }

                return serialize($shape);
            }
        };

        // No @import, @namespace, @page and @charset
        $rules = [
            'style' => $style,
            '@font-face' => new FontFaceAtRuleSanitizer($factory),
            '@keyframes' => new KeyframesAtRuleSanitizer($factory, $properties),
            '@media' => $media,
            '@supports' => $supports,
            '@layer' => $layer,
        ];

        $media->setRuleSanitizers($rules);
        $supports->setRuleSanitizers($rules);
        $layer->rule_sanitizers = $rules;

        $this->stylesheet_sanitizer = new StylesheetSanitizer($rules);
        $this->declarations_sanitizer = new StyleAttributeSanitizer($properties);
        $this->property_sanitizer = $properties;
    }

    /**
     * Matcher for a media query list that accepts the media features in MEDIA_FEATURES
     */
    private static function media_query_list(MatcherFactory $factory): Matcher
    {
        return new class($factory->cssMediaQueryList(), self::MEDIA_FEATURES) extends Matcher {
            /** @var Matcher */
            private $matcher;

            /** @var array<string, string> */
            private $aliases;

            public function __construct(Matcher $matcher, array $aliases)
            {
                $this->matcher = $matcher;
                $this->aliases = $aliases;
            }

            #[\Override]
            protected function generateMatches(ComponentValueList $values, $start, array $options)
            {
                // Match a copy with other feature names, all other values (and their positions) stay the same
                return $this->matcher->generateMatches($this->alias($values), $start, $options);
            }

            private function alias(ComponentValueList $values): ComponentValueList
            {
                $result = [];

                foreach ($values as $value) {
                    if ($value instanceof Token && $value->type() === Token::T_IDENT
                        && isset($this->aliases[strtolower($value->value())])
                    ) {
                        $value = new Token(Token::T_IDENT, $this->aliases[strtolower($value->value())]);
                    } elseif ($value instanceof SimpleBlock) {
                        $block = new SimpleBlock(new Token($value->getStartTokenType()));
                        $block->getValue()->add($this->alias($value->getValue())->toComponentValueArray());
                        $value = $block;
                    }

                    $result[] = $value;
                }

                return new ComponentValueList($result);
            }
        };
    }

    /**
     * Sanitize a style sheet
     *
     * @param string   $source       CSS source
     * @param string   $container_id Container ID to scope the selectors to (an empty string for none)
     * @param string   $prefix       Prefix to be added to id/class identifiers
     * @param callable $url_callback URL validator, returns the URL to use or null to drop the declaration
     *
     * @return string Sanitized CSS
     */
    public function sanitize_stylesheet(string $source, string $container_id, string $prefix, callable $url_callback): string
    {
        $this->blocked = 0;

        try {
            if (!($parser = self::parser($source, 0))) {
                return '';
            }

            $sheet = $parser->parseStylesheet();
            [$urls, $this->blocked] = $this->check_urls($sheet, $url_callback);
            $sheet = $this->with_urls($urls, $this->stylesheet_sanitizer, $sheet);

            if (!$sheet instanceof Stylesheet) {
                return '';
            }

            $container = $this->container($container_id);
            $css = $this->rules_to_string($sheet->getRuleList(), 'style', $container, $prefix, $urls);
        } catch (\Throwable $e) {
            rcube::raise_error($e, true, false);
            return '';
        }

        return $this->check_output($css);
    }

    /**
     * Sanitize a list of declarations, e.g. a style attribute
     *
     * @param string    $styles       CSS declarations
     * @param ?callable $url_callback URL validator, returns the URL to use or null to drop the declaration.
     *                                Without a callback all URLs are dropped.
     *
     * @return string Sanitized declarations, each one followed by a semicolon
     */
    public function sanitize_declarations(string $styles, ?callable $url_callback = null): string
    {
        $this->blocked = 0;

        if (isset($this->declarations_cache[$styles])) {
            return $this->declarations_cache[$styles];
        }

        try {
            if (!($parser = self::parser($styles, 1))) {
                return '';
            }

            $list = $parser->parseDeclarationList();
            [$urls, $this->blocked] = $this->check_urls($list, $url_callback);
            $list = $this->with_urls($urls, $this->declarations_sanitizer, $list);

            if (!$list instanceof DeclarationList) {
                return '';
            }

            $css = $this->check_output($this->declarations_to_string($list, $urls));
        } catch (\Throwable $e) {
            rcube::raise_error($e, true, false);
            return '';
        }

        // Without URLs the result does not depend on the callback
        if (empty($urls) && $this->blocked === 0) {
            if (count($this->declarations_cache) >= 1000) {
                $this->declarations_cache = [];
            }
            $this->declarations_cache[$styles] = $css;
        }

        return $css;
    }

    /**
     * Sanitize the value of one property, e.g. of an SVG presentation attribute
     *
     * The value is parsed on its own, so it can't hold more than one declaration
     * or an !important flag.
     *
     * @param string    $property     Property name
     * @param string    $value        Property value
     * @param ?callable $url_callback URL validator, returns the URL to use or null to drop the value.
     *                                Without a callback all URLs are dropped.
     *
     * @return ?string Sanitized value, Null if the value is not valid for the property
     */
    public function sanitize_value(string $property, string $value, ?callable $url_callback = null): ?string
    {
        $key = strtolower($property) . ':' . $value;
        $this->blocked = 0;

        if (array_key_exists($key, $this->values_cache)) {
            return $this->values_cache[$key];
        }

        $result = null;

        try {
            if (!($parser = self::parser($value, 1, true))) {
                return null;
            }

            $values = $parser->parseComponentValueList();
            $decl = new Declaration(new Token(Token::T_IDENT, $property));
            $decl->getValue()->add($values->toComponentValueArray());

            [$urls, $this->blocked] = $this->check_urls($decl, $url_callback);
            $decl = $this->with_urls($urls, $this->property_sanitizer, $decl);

            if ($decl instanceof Declaration) {
                $result = $this->values_to_string($decl->getValue(), $urls);

                if ($result !== null) {
                    $result = $this->check_output($result);
                }

                if ($result === '') {
                    $result = null;
                }
            }
        } catch (\Throwable $e) {
            rcube::raise_error($e, true, false);
            return null;
        }

        // Without URLs the result does not depend on the callback
        if (empty($urls) && $this->blocked === 0) {
            if (count($this->values_cache) >= 1000) {
                $this->values_cache = [];
            }
            $this->values_cache[$key] = $result;
        }

        return $result;
    }

    /**
     * Number of URLs rejected by the URL callback in the last call
     */
    public function blocked_count(): int
    {
        return $this->blocked;
    }

    /**
     * Start a new budget for the input sanitized from now on. rcube_message starts one for each message.
     * Code that sanitizes the CSS of many messages in one process without rcube_message calls it for each one.
     */
    public static function reset_budget(): void
    {
        self::$budget_size = self::BUDGET_SIZE;
        self::$budget_cost = self::BUDGET_COST;
    }

    /**
     * Get a parser for the input, null if the input is too large, too deeply nested, not valid UTF-8,
     * holds a number the tokenizer can't represent, or is beyond the budget
     *
     * @param string $css   CSS source
     * @param int    $depth Nesting depth of the input, 0 for a style sheet, 1 for declarations or a value
     * @param bool   $value The input is a single value, not declarations or rules
     */
    private static function parser(string $css, int $depth, bool $value = false): ?Parser
    {
        if (strlen($css) > self::MAX_SIZE || strlen($css) > self::$budget_size || !mb_check_encoding($css, 'UTF-8')) {
            return null;
        }

        self::$budget_size -= strlen($css);

        if (!($scan = self::scan($css, $depth, $value))) {
            return null;
        }

        self::$budget_cost -= $scan[1];

        return self::token_parser($scan[0]);
    }

    /**
     * Tokenize the input and check its limits
     *
     * The cost of the input estimates the time it takes to sanitize it, in units of about the time
     * a component value of a short declaration takes. A statement (a declaration or the prelude of a rule)
     * of n component values costs STATEMENT_COST + n * (1 + n / LONG_LIST), because matching a long list
     * of values against the grammar can take time quadratic in its length and more (e.g. for grid),
     * times the factor in PROPERTY_COST. Each math function, and each function or block in it, adds MATH_COST.
     *
     * @param string $css   CSS source
     * @param int    $depth Nesting depth of the input, 0 for a style sheet, 1 for declarations or a value
     * @param bool   $value The input is a single value, not declarations or rules
     *
     * @return ?array{Token[], int} The tokens and the cost, null if the input is beyond the limits or the budget,
     *                              or holds a number the tokenizer can't represent
     */
    private static function scan(string $css, int $depth, bool $value): ?array
    {
        // A trailing space, because the tokenizer reads past the end of an input
        // ending with "#", which PHP 8.5 reports
        $tokenizer = new DataSourceTokenizer(new StringDataSource($css . ' '));
        $tokens = [];
        $rules = 0;
        $cost = self::INPUT_COST;
        $values = 0;
        $factor = 1;

        // For each open function or block: the token type that closes it, the number of component
        // values in it, the nesting level of math functions, and whether it holds statements or values.
        // On the top level of a style sheet the values of each rule are counted, and the rules.
        $stack = [[null, 0, 0, !$value]];
        $top = 0;

        while (($token = self::next_token($tokenizer)) && $token->type() !== Token::T_EOF) {
            $type = $token->type();
            $tokens[] = $token;

            if ($top > 0 && $type === $stack[$top][0]) {
                // The end of a block of statements ends its last statement
                if (array_pop($stack)[3]) {
                    $cost += self::statement_cost($values, $factor);
                    $values = 0;
                    $factor = 1;
                }

                $top--;

                if ($top == 0 && $depth == 0 && $type === Token::T_RIGHT_BRACE) {
                    $stack[0][1] = 0;
                    if (++$rules > self::MAX_ITEMS) {
                        return null;
                    }
                }

                continue;
            }

            if (++$stack[$top][1] > self::MAX_ITEMS) {
                return null;
            }

            // The first value of a declaration is the name of the property
            if ($type !== Token::T_WHITESPACE && $values++ == 0 && $type === Token::T_IDENT) {
                $factor = self::PROPERTY_COST[strtolower($token->value())] ?? 1;
            }

            if ($stack[$top][3] && ($type === Token::T_SEMICOLON || $type === Token::T_LEFT_BRACE)) {
                $cost += self::statement_cost($values, $factor);
                $values = 0;
                $factor = 1;

                if ($cost > self::$budget_cost) {
                    return null;
                }
            }

            if (isset(self::BLOCKS[$type])) {
                if ($depth + $top + 1 > self::MAX_DEPTH) {
                    return null;
                }

                $math = $stack[$top][2];

                if ($math > 0
                    || ($type === Token::T_FUNCTION && in_array(strtolower($token->value()), self::MATH_FUNCTIONS, true))
                ) {
                    if (++$math > self::MAX_MATH_DEPTH) {
                        return null;
                    }

                    $cost += self::MATH_COST;
                }

                $stack[] = [self::BLOCKS[$type], 0, $math, $stack[$top][3] && $type === Token::T_LEFT_BRACE];
                $top++;
            }
        }

        if (!$token) {
            return null;
        }

        $cost += self::statement_cost($values, $factor);

        return $cost > self::$budget_cost ? null : [$tokens, $cost];
    }

    /**
     * Get the next token, null if the tokenizer can't represent it, e.g. a number like 1e309.
     * Like invalid UTF-8, such input is dropped without an error.
     */
    private static function next_token(DataSourceTokenizer $tokenizer): ?Token
    {
        try {
            return $tokenizer->consumeToken();
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    /**
     * Cost of a statement of the given number of component values, see scan()
     */
    private static function statement_cost(int $values, int $factor): int
    {
        $cost = $factor * (self::STATEMENT_COST + $values + $values * $values / self::LONG_LIST);

        // The input is beyond the budget anyway when this is more than the whole budget
        return (int) min(self::BUDGET_COST + 1, $cost);
    }

    /**
     * Get a parser for a list of tokens. Unlike Parser::newFromTokens() it takes time linear in their number.
     *
     * @param Token[] $tokens
     */
    private static function token_parser(array $tokens): Parser
    {
        return new Parser(new class($tokens) implements Tokenizer {
            /** @var Token[] */
            private $tokens;

            /** @var int */
            private $pos = 0;

            public function __construct(array $tokens)
            {
                $this->tokens = $tokens;
            }

            #[\Override]
            public function consumeToken()
            {
                return $this->tokens[$this->pos++] ?? new Token(Token::T_EOF);
            }

            #[\Override]
            public function getParseErrors()
            {
                return [];
            }

            #[\Override]
            public function clearParseErrors() {}
        });
    }

    /**
     * Pass every URL in the input to the callback. The grammar accepts only the URLs
     * collected here, the output gets their replacements.
     *
     * @return array{array<string, string>, int} Accepted URLs (original => replacement) and the number of rejected URLs
     */
    private function check_urls(CSSObject $object, ?callable $url_callback): array
    {
        $found = [];
        $this->find_urls($object->toComponentValueArray(), $found);

        $urls = [];
        $blocked = 0;

        foreach (array_keys($found) as $url) {
            $url = (string) $url;
            $result = $url_callback ? $url_callback($url) : null;

            if (is_string($result) && $result !== '') {
                $urls[$url] = $result;
            } else {
                $blocked++;
            }
        }

        return [$urls, $blocked];
    }

    /**
     * Collect the URLs of url() and src() functions and URL tokens
     *
     * @param iterable<ComponentValue> $values
     * @param array<array-key, bool>   $found
     */
    private function find_urls($values, array &$found): void
    {
        foreach ($values as $value) {
            if ($value instanceof Token) {
                if ($value->type() === Token::T_URL) {
                    $found[$value->value()] = true;
                }
            } elseif ($value instanceof CSSFunction) {
                if (($url = self::function_url($value)) !== null) {
                    $found[$url] = true;
                }
                $this->find_urls($value->getValue(), $found);
            } elseif ($value instanceof SimpleBlock) {
                $this->find_urls($value->getValue(), $found);
            }
        }
    }

    /**
     * Get the URL of a url() or src() function with a string argument
     */
    private static function function_url(CSSFunction $function): ?string
    {
        if (!in_array(strtolower($function->getName()), ['url', 'src'], true)) {
            return null;
        }

        $value = Util::findFirstNonWhitespace($function->getValue());

        return $value instanceof Token && $value->type() === Token::T_STRING ? $value->value() : null;
    }

    /**
     * Run a sanitizer with the given list of accepted URLs.
     * A URL callback may call this class again (e.g. for SVG images), so restore the previous list.
     */
    private function with_urls(array $urls, Sanitizer $sanitizer, CSSObject $object)
    {
        $previous = $this->urls;
        $this->urls = $urls;

        try {
            return $sanitizer->sanitize($object);
        } finally {
            $this->urls = $previous;
            $sanitizer->clearSanitizationErrors();
        }
    }

    /**
     * Replace accepted URLs with the result of the URL callback.
     *
     * @return bool False if there's a URL that was not accepted
     */
    private function replace_urls(ComponentValueList $list, array $urls): bool
    {
        $values = [];
        $replaced = false;

        foreach ($list as $value) {
            $url = null;

            if ($value instanceof Token) {
                if ($value->type() === Token::T_URL) {
                    $url = $value->value();
                } elseif ($value->type() === Token::T_BAD_URL || $value->type() === Token::T_BAD_STRING) {
                    return false;
                }
            } elseif ($value instanceof CSSFunction) {
                if (in_array(strtolower($value->getName()), ['url', 'src'], true)) {
                    if (($url = self::function_url($value)) === null) {
                        return false;
                    }
                } elseif (!$this->replace_urls($value->getValue(), $urls)) {
                    return false;
                }
            } elseif ($value instanceof SimpleBlock) {
                if (!$this->replace_urls($value->getValue(), $urls)) {
                    return false;
                }
            }

            if ($url !== null) {
                if (!isset($urls[$url])) {
                    return false;
                }

                $value = new Token(Token::T_URL, $urls[$url]);
                $replaced = true;
            }

            $values[] = $value;
        }

        // Rebuild the list at once, each change of a list takes time linear in its length
        if ($replaced) {
            $list->clear();
            $list->add($values);
        }

        return true;
    }

    /**
     * Convert a list of component values to a string, with the URLs replaced
     *
     * @return ?string Null if there's a URL that was not accepted
     */
    private function values_to_string(ComponentValueList $list, array $urls): ?string
    {
        if (!$this->replace_urls($list, $urls)) {
            return null;
        }

        return trim(Util::stringify($list));
    }

    /**
     * Convert sanitized rules to a string
     *
     * @param iterable<Rule>   $rules     Sanitized rules
     * @param string           $context   'style' for style rules, 'keyframes' for keyframe rules
     * @param ComponentValue[] $container Container selector
     * @param string           $prefix    Prefix for id/class identifiers
     * @param array            $urls      Accepted URLs
     */
    private function rules_to_string($rules, string $context, array $container, string $prefix, array $urls): string
    {
        $result = [];

        foreach ($rules as $rule) {
            if (!$rule instanceof QualifiedRule && !$rule instanceof AtRule) {
                continue;
            }

            $block = $rule->getBlock();

            if ($rule instanceof QualifiedRule && $block) {
                $prelude = $this->values_to_string($rule->getPrelude(), $urls);

                if ($prelude === null || $prelude === '') {
                    continue;
                }

                if ($context == 'style') {
                    $prelude = $this->scope_selectors($rule->getPrelude(), $container, $prefix);
                }

                $list = self::token_parser($block->getValue()->toTokenArray())->parseDeclarationList();
                $result[] = $prelude . self::block($this->declarations_to_string($list, $urls));
            } elseif ($rule instanceof AtRule) {
                $name = strtolower($rule->getName());
                $prelude = $this->values_to_string($rule->getPrelude(), $urls);

                if ($prelude === null) {
                    continue;
                }

                $head = new Token(Token::T_AT_KEYWORD, $name) . (strlen($prelude) ? " {$prelude}" : '');

                if (!$block) {
                    $result[] = $head . ';';
                    continue;
                }

                $tokens = $block->getValue()->toTokenArray();

                if ($name == 'media' || $name == 'supports' || $name == 'layer') {
                    $list = self::token_parser($tokens)->parseRuleList();
                    $result[] = $head . self::block($this->rules_to_string($list, 'style', $container, $prefix, $urls));
                } elseif ($name == 'keyframes') {
                    $list = self::token_parser($tokens)->parseRuleList();
                    $result[] = $head . self::block($this->rules_to_string($list, 'keyframes', $container, $prefix, $urls));
                } elseif ($name == 'font-face') {
                    $list = self::token_parser($tokens)->parseDeclarationList();
                    $result[] = $head . self::block($this->declarations_to_string($list, $urls));
                }
            }
        }

        return implode(' ', $result);
    }

    /**
     * Convert sanitized declarations to a string
     *
     * @param iterable<CSSObject> $list Sanitized declarations
     * @param array               $urls Accepted URLs
     */
    private function declarations_to_string($list, array $urls): string
    {
        $result = [];

        foreach ($list as $decl) {
            if ($decl instanceof Declaration) {
                $value = $this->values_to_string($decl->getValue(), $urls);

                if ($value !== null && $value !== '') {
                    $name = (string) new Token(Token::T_IDENT, strtolower($decl->getName()));
                    $result[] = $name . ': ' . $value . ($decl->getImportant() ? ' !important' : '');
                }
            }
        }

        return count($result) ? implode('; ', $result) . ';' : '';
    }

    /**
     * Format a block
     */
    private static function block(string $content): string
    {
        return ' {' . (strlen($content) ? " {$content} " : '') . '}';
    }

    /**
     * Parse the container selector
     *
     * @return ComponentValue[]
     */
    private function container(string $container_id): array
    {
        if ($container_id === '') {
            return [];
        }

        if (!isset($this->containers[$container_id])) {
            $values = Parser::newFromString('#' . $container_id . ' ')->parseComponentValueList();
            $this->containers[$container_id] = self::trim_whitespace($values->toComponentValueArray());
        }

        return $this->containers[$container_id];
    }

    /**
     * Scope a list of selectors to the container and add the prefix
     *
     * @param ComponentValue[] $container
     */
    private function scope_selectors(ComponentValueList $prelude, array $container, string $prefix): string
    {
        $selectors = [[]];
        foreach ($prelude as $value) {
            if ($value instanceof Token && $value->type() === Token::T_COMMA) {
                $selectors[] = [];
            } else {
                $selectors[count($selectors) - 1][] = $value;
            }
        }

        $result = [];
        foreach ($selectors as $selector) {
            $selector = self::trim_whitespace($selector);
            if ($prefix !== '') {
                $selector = self::add_prefix($selector, $prefix);
            }
            $result[] = self::selector_to_string(self::scope_selector($selector, $container));
        }

        return implode(', ', $result);
    }

    /**
     * Convert a selector to a string. Unlike Util::stringify() no comment is put
     * between a type and an ID selector (div#id), the tokens can't merge there.
     *
     * @param ComponentValue[] $selector
     */
    private static function selector_to_string(array $selector): string
    {
        $result = '';
        $prev = null;

        foreach ($selector as $value) {
            foreach ($value->toTokenArray() as $token) {
                if ($prev && Token::separate($prev, $token)
                    && !($token->type() === Token::T_HASH && in_array($prev->type(), [Token::T_IDENT, Token::T_HASH], true))
                ) {
                    $result .= '/**/';
                }

                $result .= $token;
                $prev = $token;
            }
        }

        return trim($result);
    }

    /**
     * Scope a selector to the container. Like the <body> element, the html and body
     * selectors (and :root) at the start of a selector become the container.
     *
     * @param ComponentValue[] $selector
     * @param ComponentValue[] $container
     *
     * @return ComponentValue[]
     */
    private static function scope_selector(array $selector, array $container): array
    {
        if (empty($container)) {
            return $selector;
        }

        // Split into compound selectors and combinators
        $compounds = [[]];
        $combinators = [];
        foreach ($selector as $value) {
            $is_combinator = $value instanceof Token && ($value->type() === Token::T_WHITESPACE
                || ($value->type() === Token::T_DELIM && in_array($value->value(), ['>', '+', '~'], true)));

            if ($is_combinator) {
                $last = count($compounds) - 1;
                if (!isset($combinators[$last])) {
                    $combinators[$last] = [];
                }
                $combinators[$last][] = $value;
            } else {
                if (isset($combinators[count($compounds) - 1])) {
                    $compounds[] = [];
                }
                $compounds[count($compounds) - 1][] = $value;
            }
        }

        // Find leading html, body and :root selectors that are followed by
        // a descendant or child combinator (or nothing)
        $count = count($compounds);
        $qualifiers = [];
        $i = 0;
        while ($i < $count && ($rest = self::root_qualifiers($compounds[$i])) !== null
            && ($i + 1 == $count || self::is_descendant_combinator($combinators[$i]))
        ) {
            $qualifiers = array_merge($qualifiers, $rest);
            $i++;
        }

        $space = new Token(Token::T_WHITESPACE);
        $result = array_merge($container, $qualifiers);

        if ($i == 0) {
            return array_merge($result, [$space], $selector);
        }

        for (; $i < $count; $i++) {
            $result = array_merge($result, self::format_combinator($combinators[$i - 1]), $compounds[$i]);
        }

        return $result;
    }

    /**
     * If a compound selector selects html, body or :root, return the rest of it
     *
     * @param ComponentValue[] $compound
     *
     * @return ?ComponentValue[]
     */
    private static function root_qualifiers(array $compound): ?array
    {
        $first = $compound[0] ?? null;
        $second = $compound[1] ?? null;

        if ($first instanceof Token && $first->type() === Token::T_IDENT
            && in_array(strtolower($first->value()), ['html', 'body'], true)
        ) {
            return array_slice($compound, 1);
        }

        if ($first instanceof Token && $first->type() === Token::T_COLON
            && $second instanceof Token && $second->type() === Token::T_IDENT
            && strtolower($second->value()) === 'root'
        ) {
            return array_slice($compound, 2);
        }

        return null;
    }

    /**
     * Check if a combinator is a descendant (whitespace) or child (>) combinator
     *
     * @param ComponentValue[] $combinator
     */
    private static function is_descendant_combinator(array $combinator): bool
    {
        foreach ($combinator as $value) {
            if ($value instanceof Token && $value->type() === Token::T_DELIM && $value->value() !== '>') {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalize the white-space around a combinator
     *
     * @param ComponentValue[] $combinator
     *
     * @return ComponentValue[]
     */
    private static function format_combinator(array $combinator): array
    {
        $space = new Token(Token::T_WHITESPACE);
        $result = [$space];

        foreach ($combinator as $value) {
            if ($value instanceof Token && $value->type() === Token::T_DELIM) {
                $result[] = $value;
                $result[] = $space;
            }
        }

        return $result;
    }

    /**
     * Add the prefix to id and class selectors
     *
     * @param ComponentValue[] $values
     *
     * @return ComponentValue[]
     */
    private static function add_prefix(array $values, string $prefix): array
    {
        $result = [];
        $prev = null;

        foreach ($values as $value) {
            if ($value instanceof Token) {
                if ($value->type() === Token::T_HASH && $value->typeFlag() === 'id') {
                    $value = new Token(Token::T_HASH, ['value' => $prefix . $value->value(), 'typeFlag' => 'id']);
                } elseif ($value->type() === Token::T_IDENT && $prev instanceof Token
                    && $prev->type() === Token::T_DELIM && $prev->value() === '.'
                ) {
                    $value = new Token(Token::T_IDENT, $prefix . $value->value());
                }
            } elseif ($value instanceof CSSFunction) {
                // e.g. :not(.class)
                $value = clone $value;
                $list = $value->getValue();
                $items = self::add_prefix($list->toComponentValueArray(), $prefix);
                $list->clear();
                $list->add($items);
            }

            $result[] = $value;
            $prev = $value;
        }

        return $result;
    }

    /**
     * Remove white-space at the start and the end of a list of component values
     *
     * @param ComponentValue[] $values
     *
     * @return ComponentValue[]
     */
    private static function trim_whitespace(array $values): array
    {
        $is_space = static function ($value) {
            return $value instanceof Token && $value->type() === Token::T_WHITESPACE;
        };

        while (!empty($values) && $is_space($values[0])) {
            array_shift($values);
        }

        while (!empty($values) && $is_space($values[count($values) - 1])) {
            array_pop($values);
        }

        return $values;
    }

    /**
     * Characters with a meaning in HTML are written as CSS escapes, which mean the same to CSS.
     */
    private function check_output(string $css): string
    {
        if (preg_match('/<[a-z\/!?]|-->/i', $css)) {
            return '';
        }

        return preg_replace_callback('/\\\(.)|&/su', static function ($m) {
            return $m[0] === '&' || $m[0] === '\&' ? '\26 ' : $m[0];
        }, $css) ?? '';
    }
}
