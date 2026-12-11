<?php

use Wikimedia\CSS\Objects\ComponentValueList;
use Wikimedia\CSS\Objects\CSSObject;
use Wikimedia\CSS\Objects\QualifiedRule;
use Wikimedia\CSS\Objects\Token;
use Wikimedia\CSS\Sanitizer\StyleRuleSanitizer;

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
 |   Sanitizer for style rules of rcube_css_sanitizer                    |
 +-----------------------------------------------------------------------+
*/

/**
 * Sanitizer for style rules that keeps the result of matching the selector list.
 *
 * Matching a selector list is the expensive part for large style sheets. Whether a list is valid
 * does not depend on the names of type, class and ID selectors, so the result is kept per "shape"
 * of the list, the list with these names left out. The marks the matcher sets on white-space
 * tokens are not needed, rcube_css_sanitizer prints the selectors without them.
 */
class rcube_css_sanitizer_style_rule_sanitizer extends StyleRuleSanitizer
{
    /** Maximum number of entries in the cache of shapes, a full cache is emptied */
    private const MAX_CACHE_ITEMS = 1000;

    /** @var array<string, bool> Whether the selector list is valid, per shape */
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

            if (count($this->shapes) >= self::MAX_CACHE_ITEMS) {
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
}
