<?php

use Wikimedia\CSS\Objects\Token;
use Wikimedia\CSS\Parser\Tokenizer;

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
 |   Tokenizer for the parser of rcube_css_sanitizer                     |
 +-----------------------------------------------------------------------+
*/

/**
 * Tokenizer that returns a list of tokens read before.
 *
 * Unlike Parser::newFromTokens() a parser with this tokenizer takes time
 * linear in the number of tokens.
 */
class rcube_css_sanitizer_tokenizer implements Tokenizer
{
    /** @var Token[] */
    private $tokens;

    /** @var int */
    private $pos = 0;

    /**
     * @param Token[] $tokens Tokens, without the EOF token
     */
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
}
