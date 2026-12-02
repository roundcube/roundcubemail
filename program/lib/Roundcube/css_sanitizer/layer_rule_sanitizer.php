<?php

use Wikimedia\CSS\Grammar\Matcher;
use Wikimedia\CSS\Grammar\MatcherFactory;
use Wikimedia\CSS\Grammar\Quantifier;
use Wikimedia\CSS\Objects\AtRule;
use Wikimedia\CSS\Objects\CSSObject;
use Wikimedia\CSS\Objects\Rule;
use Wikimedia\CSS\Sanitizer\RuleSanitizer;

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
 |   Sanitizer for @layer rules of rcube_css_sanitizer                   |
 +-----------------------------------------------------------------------+
*/

/**
 * Sanitizer for @layer rules, which wikimedia/css-sanitizer does not know.
 *
 * A statement (@layer a, b;) takes a list of names, a block rule (@layer a { ... })
 * at most one name. The rules in the block are sanitized like those of @media.
 */
class rcube_css_sanitizer_layer_rule_sanitizer extends RuleSanitizer
{
    /** @var RuleSanitizer[] */
    private $rule_sanitizers = [];

    /** @var Matcher */
    private $names;

    /** @var Matcher */
    private $name;

    /**
     * @param MatcherFactory $factory Factory for the grammar
     */
    public function __construct(MatcherFactory $factory)
    {
        $this->names = Quantifier::hash($factory->ident());
        $this->name = Quantifier::optional($factory->ident());
    }

    /**
     * Set the sanitizers for the rules in the block
     *
     * @param RuleSanitizer[] $rule_sanitizers
     */
    public function setRuleSanitizers(array $rule_sanitizers): void
    {
        $this->rule_sanitizers = $rule_sanitizers;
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
}
