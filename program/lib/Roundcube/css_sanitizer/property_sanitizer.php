<?php

use Wikimedia\CSS\Grammar\Alternative;
use Wikimedia\CSS\Grammar\Juxtaposition;
use Wikimedia\CSS\Grammar\KeywordMatcher;
use Wikimedia\CSS\Grammar\MatcherFactory;
use Wikimedia\CSS\Grammar\Quantifier;
use Wikimedia\CSS\Objects\CSSObject;
use Wikimedia\CSS\Objects\Declaration;
use Wikimedia\CSS\Objects\Token;
use Wikimedia\CSS\Parser\Parser;
use Wikimedia\CSS\Sanitizer\StylePropertySanitizer;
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
 |   CSS property sanitizer of rcube_css_sanitizer                       |
 +-----------------------------------------------------------------------+
*/

/**
 * Property sanitizer of rcube_css_sanitizer.
 *
 * Knows the properties of wikimedia/css-sanitizer without 'page', plus a few
 * properties common in e-mail templates and the SVG paint and marker properties.
 * Unitless sizes get 'px', position:fixed becomes position:absolute.
 */
class rcube_css_sanitizer_property_sanitizer extends StylePropertySanitizer
{
    /**
     * @param MatcherFactory $factory Factory for the grammar
     */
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

    /**
     * Add 'px' to unitless integer values of position and size properties (#1488535)
     */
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
}
