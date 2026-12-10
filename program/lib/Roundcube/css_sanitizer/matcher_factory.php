<?php

use Wikimedia\CSS\Grammar\MatcherFactory;
use Wikimedia\CSS\Grammar\NothingMatcher;
use Wikimedia\CSS\Grammar\UrlMatcher;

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
 |   CSS grammar of rcube_css_sanitizer with checked URLs                |
 +-----------------------------------------------------------------------+
*/

/**
 * Matcher factory for the CSS grammar of rcube_css_sanitizer.
 *
 * A url() matches only if the URL check accepts it. Strings are not
 * matched as URLs at all.
 */
class rcube_css_sanitizer_matcher_factory extends MatcherFactory
{
    /** @var callable */
    private $url_check;

    /**
     * @param callable $url_check Returns true for an accepted URL
     */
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
}
