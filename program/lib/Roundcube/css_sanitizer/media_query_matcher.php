<?php

use Wikimedia\CSS\Grammar\Matcher;
use Wikimedia\CSS\Objects\ComponentValueList;
use Wikimedia\CSS\Objects\SimpleBlock;
use Wikimedia\CSS\Objects\Token;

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
 |   Media query matcher of rcube_css_sanitizer                          |
 +-----------------------------------------------------------------------+
*/

/**
 * Matcher for a media query list that also accepts media features of older browsers,
 * common in e-mail templates, that the grammar does not know. They are matched like
 * the standard feature that takes the same kind of value.
 */
class rcube_css_sanitizer_media_query_matcher extends Matcher
{
    /** Media features of older browsers, with the standard feature to match them like */
    private const ALIASES = [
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

    /** @var Matcher */
    private $matcher;

    /**
     * @param Matcher $matcher Matcher for a media query list of the grammar
     */
    public function __construct(Matcher $matcher)
    {
        $this->matcher = $matcher;
    }

    #[\Override]
    protected function generateMatches(ComponentValueList $values, $start, array $options)
    {
        // Match a copy with other feature names, all other values (and their positions) stay the same
        return $this->matcher->generateMatches($this->alias($values), $start, $options);
    }

    /**
     * Replace the names of the media features in ALIASES, also in nested blocks
     */
    private function alias(ComponentValueList $values): ComponentValueList
    {
        $result = [];

        foreach ($values as $value) {
            if ($value instanceof Token && $value->type() === Token::T_IDENT
                && isset(self::ALIASES[strtolower($value->value())])
            ) {
                $value = new Token(Token::T_IDENT, self::ALIASES[strtolower($value->value())]);
            } elseif ($value instanceof SimpleBlock) {
                $block = new SimpleBlock(new Token($value->getStartTokenType()));
                $block->getValue()->add($this->alias($value->getValue())->toComponentValueArray());
                $value = $block;
            }

            $result[] = $value;
        }

        return new ComponentValueList($result);
    }
}
