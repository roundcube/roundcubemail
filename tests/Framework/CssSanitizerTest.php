<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;
use Wikimedia\CSS\Objects\Token;
use Wikimedia\CSS\Parser\DataSourceTokenizer;
use Wikimedia\CSS\Parser\Parser;
use Wikimedia\CSS\Parser\StringDataSource;

/**
 * Test class to test rcube_css_sanitizer class
 */
class CssSanitizerTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        \rcube_css_sanitizer::reset_budget();
    }

    /**
     * Common e-mail template CSS
     */
    public function test_stylesheet()
    {
        $css = '
            body { margin: 0; padding: 0; background-color: #f4f4f4; }
            table, td { border-collapse: collapse; }
            .container { width: 600px; margin: 0 auto; }
            h1 { font-family: "Helvetica Neue", Arial, sans-serif; font-size: 24px; color: rgb(51, 51, 51); }
            a:hover { text-decoration: underline !important; }
            @media screen and (max-width: 600px) {
                .container { width: 100% !important; }
            }
        ';

        $expected = '#rc { margin: 0; padding: 0; background-color: #f4f4f4; }'
            . ' #rc table, #rc td { border-collapse: collapse; }'
            . ' #rc .container { width: 600px; margin: 0 auto; }'
            . ' #rc h1 { font-family: "Helvetica Neue", Arial, sans-serif; font-size: 24px; color: rgb(51, 51, 51); }'
            . ' #rc a:hover { text-decoration: underline !important; }'
            . ' @media screen and (max-width: 600px) { #rc .container { width: 100% !important; } }';

        $this->assertSame($expected, \rcube_utils::mod_css_styles($css, 'rc'));

        // The shared sanitizer gives the same result again
        $this->assertSame($expected, \rcube_utils::mod_css_styles($css, 'rc'));
    }

    /**
     * Selectors are scoped to the container, the prefix is added to id and class names
     */
    public function test_selectors()
    {
        $css = '.one, #two, div#three, p > i, ul li + li, a:not(.four), input[type="text"], ::before { color: red; }';
        $mod = \rcube_utils::mod_css_styles($css, 'rc', false, 'v1');

        $this->assertSame('#rc .v1one, #rc #v1two, #rc div#v1three, #rc p > i, #rc ul li + li, #rc a:not(.v1four),'
            . ' #rc input[type="text"], #rc ::before { color: red; }', $mod);

        // Without a container
        $mod = \rcube_utils::mod_css_styles('.one, p { color: red; }', '', false, 'v1');
        $this->assertSame('.v1one, p { color: red; }', $mod);

        // A container selector with more than an ID
        $mod = \rcube_utils::mod_css_styles('p { color: red; }', 'messagebody div.rcmBody');
        $this->assertSame('#messagebody div.rcmBody p { color: red; }', $mod);

        // The whole rule is dropped if one selector is unknown to the parser (Selectors Level 4)
        $mod = \rcube_utils::mod_css_styles('p:is(.a), p { color: red; } i { color: blue; }', 'rc');
        $this->assertSame('#rc i { color: blue; }', $mod);
    }

    /**
     * Like the body element, body selectors and html, body and :root at the start of a selector become the container
     */
    public function test_body_selectors()
    {
        $css = 'body { color: red; }'
            . ' body.dark, html body.dark { color: white; }'
            . ' body > table { width: 100%; }'
            . ' html body td { padding: 0; }'
            . ' html .a, :root > body .b, :root * { color: blue; }'
            . ' body + p { color: green; }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc', false, 'v1');

        $this->assertSame('#rc { color: red; }'
            . ' #rc.v1dark { color: white; }'
            . ' #rc > table { width: 100%; }'
            . ' #rc td { padding: 0; }'
            . ' #rc .v1a, #rc .v1b, #rc * { color: blue; }'
            . ' #rc body + p { color: green; }', $mod);

        $mod = \rcube_utils::mod_css_styles('body.dark p { color: white; }', 'messagebody div.rcmBody');
        $this->assertSame('#messagebody div.rcmBody.dark p { color: white; }', $mod);

        // Selectors that become the same are written once
        $mod = \rcube_utils::mod_css_styles('body, html body, p, :root p, html > body p, P { color: red; }', 'rc');
        $this->assertSame('#rc, #rc p, #rc P { color: red; }', $mod);
    }

    /**
     * The container has no html element, so selectors of it (html or :root) are dropped,
     * and a rule is dropped when no other selector is left
     */
    public function test_html_selectors()
    {
        $css = 'html { background: gray; }'
            . ' :root { color-scheme: light dark; }'
            . ' html.dark, :root.dark, html:root, * html, body html { color: white; }'
            . ' html, body { margin: 0; }'
            . ' .a, HTML { color: red; }'
            . ' @media screen { html { min-height: 100%; } }'
            . ' @media print { :root { color: black; } p { color: black; } }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc', false, 'v1');

        $this->assertSame('#rc { margin: 0; }'
            . ' #rc .v1a { color: red; }'
            . ' @media print { #rc p { color: black; } }', $mod);

        // Without a container the selectors are kept
        $this->assertSame('html, :root { color: red; }', \rcube_utils::mod_css_styles('html, :root { color: red; }', ''));
    }

    /**
     * Supported and removed at-rules
     */
    public function test_at_rules()
    {
        $css = '@media print { body { color: black; } }'
            . ' @supports (display: grid) { .grid { display: grid; } }'
            . ' @layer base { p { margin: 0; } }'
            . ' @keyframes fade { from { opacity: 0; } to { opacity: 1; } }'
            . ' @font-face { font-family: Test; src: local(Arial); }'
            . ' @page { margin: 1cm; }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc');

        $this->assertSame('@media print { #rc { color: black; } }'
            . ' @supports (display: grid) { #rc .grid { display: grid; } }'
            . ' @font-face { font-family: Test; src: local(Arial); }', $mod);

        $css = '@charset "utf-8"; @import url(http://example.com/style.css);'
            . ' @namespace svg url(http://www.w3.org/2000/svg); p { color: red; }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc', true);

        $this->assertSame('#rc p { color: red; }', $mod);

        // @layer blocks are dropped with their rules, also nested, and so are @layer statements
        $css = '@layer a { p { margin: 0; } } @layer { p { color: blue; } } @layer b, c;'
            . ' @media print { @layer d { p { color: green; } } i { color: black; } } p { color: red; }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc');

        $this->assertSame('@media print { #rc i { color: black; } } #rc p { color: red; }', $mod);

        // @keyframes are dropped with their block, also nested
        $css = '@media print { @keyframes k { from { opacity: 0; } } i { color: black; } }'
            . ' @supports (display: grid) { @keyframes k { to { opacity: 1; } } } p { animation: k 1s; }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc');

        $this->assertSame('@media print { #rc i { color: black; } } #rc p { animation: k 1s; }', $mod);

        // A URL in a dropped rule counts as blocked
        $sanitizer = \rcube_css_sanitizer::get_instance();
        $css = '@import url(http://example.com/a.css); @layer a { p { background: url(http://example.com/a.png); } }'
            . ' @keyframes k { from { background: url(http://example.com/b.png); } }';

        $this->assertSame('', \rcube_utils::mod_css_styles($css, 'rc'));
        $this->assertSame(3, $sanitizer->blocked_count());
    }

    /**
     * Rules and at-rule blocks left without content are dropped
     */
    public function test_empty_rules()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();

        // Style rules without declarations, or with all of them dropped
        $css = 'p {} i { color: red; } b { x: y; } u { color: blue; } s { background: url(http://example.com/a.png); }';
        $this->assertSame('#rc i { color: red; } #rc u { color: blue; }', \rcube_utils::mod_css_styles($css, 'rc'));
        $this->assertSame(1, $sanitizer->blocked_count());
        $this->assertSame('', \rcube_utils::mod_css_styles('p { x: y; } i {}', 'rc'));

        // Nested blocks left empty
        $css = '@supports (display: grid) { @media print { p { background: url(http://example.com/a.png); } } }'
            . ' @media print { @supports (display: grid) { p {} } i { color: red; } }'
            . ' @media screen {}';
        $this->assertSame('@media print { #rc i { color: red; } }', \rcube_utils::mod_css_styles($css, 'rc'));
        $this->assertSame(1, $sanitizer->blocked_count());

        // @font-face left empty
        $css = '@font-face { src: url(http://example.com/a.woff); } @font-face { x: y; } @font-face {}';
        $this->assertSame('', \rcube_utils::mod_css_styles($css, 'rc'));
        $this->assertSame(1, $sanitizer->blocked_count());
    }

    /**
     * Media queries
     */
    public function test_media_features()
    {
        $queries = [
            '(prefers-color-scheme: dark) and (prefers-reduced-motion: reduce)',
            'screen and (orientation: landscape) and (max-device-width: 812px)',
            'only screen and (min-resolution: 144dpi)',
            '(400px < width < 800px)',
        ];

        foreach ($queries as $query) {
            $mod = \rcube_utils::mod_css_styles("@media {$query} { p { color: red; } }", 'rc');
            $this->assertSame("@media {$query} { #rc p { color: red; } }", $mod);
        }

        // Unknown features drop the rule, also those of older browsers and in a list with standard queries
        $queries = [
            '(-webkit-unknown: 1)',
            'screen and (-webkit-min-device-pixel-ratio: 2)',
            'all and (-ms-high-contrast: active)',
            'only screen and (-webkit-min-device-pixel-ratio: 1.5), only screen and (min-resolution: 144dpi)',
        ];

        foreach ($queries as $query) {
            $mod = \rcube_utils::mod_css_styles("@media {$query} { p { color: red; } } i { color: blue; }", 'rc');
            $this->assertSame('#rc i { color: blue; }', $mod);
        }
    }

    /**
     * URLs in style elements
     */
    public function test_stylesheet_urls()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();
        $css = 'p { background: url(data:image/png;base64,AAAA); }'
            . ' div { background-image: url("http://example.com/bg.png"); color: red; }'
            . ' span { background-image: url(images/bg.png); }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc');

        $this->assertSame('#rc p { background: url("data:image/png;base64,AAAA"); }'
            . ' #rc div { color: red; }', $mod);
        $this->assertSame(2, $sanitizer->blocked_count());

        $mod = \rcube_utils::mod_css_styles($css, 'rc', true);

        $this->assertSame('#rc p { background: url("data:image/png;base64,AAAA"); }'
            . ' #rc div { background-image: url("http://example.com/bg.png"); color: red; }', $mod);
        $this->assertSame(1, $sanitizer->blocked_count());

        // @font-face sources
        $css = '@font-face { font-family: Test; src: url(http://example.com/test.woff2) format("woff2"); }';

        $mod = \rcube_utils::mod_css_styles($css, 'rc');
        $this->assertSame('@font-face { font-family: Test; }', $mod);

        $mod = \rcube_utils::mod_css_styles($css, 'rc', true);
        $this->assertSame('@font-face { font-family: Test; src: url("http://example.com/test.woff2") format("woff2"); }', $mod);
    }

    /**
     * URLs in style attributes go through the callback, which may replace them
     */
    public function test_declaration_urls()
    {
        $urls = [];
        $callback = static function ($url) use (&$urls) {
            $urls[] = $url;
            return $url == 'cid:logo' ? './?_action=get&_part=2' : null;
        };

        $style = 'background: url(cid:logo) no-repeat; color: red; border-image: url(http://example.com/b.png) 30';
        $result = \rcube_css_sanitizer::get_instance()->sanitize_declarations($style, $callback);

        // "&" is written as a CSS escape, the URL stays the same for CSS
        $this->assertSame('background: url("./?_action=get\26 _part=2") no-repeat; color: red;', $result);
        $this->assertSame(['cid:logo', 'http://example.com/b.png'], $urls);
        $this->assertSame(1, \rcube_css_sanitizer::get_instance()->blocked_count());

        // Without a callback all URLs are dropped
        $result = \rcube_css_sanitizer::get_instance()->sanitize_declarations('background: url(cid:logo); color: red');
        $this->assertSame('color: red;', $result);
    }

    /**
     * Remote content in style attributes through rcube_washtml
     */
    public function test_washtml_style_urls()
    {
        $html = '<p style="background-image: url(cid:logo); color: red">a</p>'
            . '<p style="background-image: url(http://example.com/a.png)">b</p>';

        $washer = new \rcube_washtml(['cid_map' => ['cid:logo' => 'part.png'], 'blocked_src' => 'blocked.gif']);
        $washed = $washer->wash($html);

        $this->assertStringContainsString('<p style="background-image: url(&quot;part.png&quot;); color: red">a</p>', $washed);
        $this->assertStringContainsString('<p style="background-image: url(&quot;blocked.gif&quot;)">b</p>', $washed);
        $this->assertTrue($washer->extlinks);

        $washer = new \rcube_washtml(['allow_remote' => true]);
        $washed = $washer->wash($html);

        $this->assertStringContainsString('<p style="background-image: url(&quot;http://example.com/a.png&quot;)">b</p>', $washed);
        $this->assertFalse($washer->extlinks);
    }

    /**
     * Unknown properties and values are dropped
     */
    public function test_declarations()
    {
        $style = 'color: red; foo: bar; width: expression(1); margin: 0 auto; display: flexible;'
            . ' -webkit-text-size-adjust: 100%; mso-line-height-rule: exactly; --main-color: red;'
            . ' background-image: var(--image); border-color: var(--main-color, blue)';

        $this->assertSame('color: red; margin: 0 auto; -webkit-text-size-adjust: 100%;', \rcube_css_sanitizer::get_instance()->sanitize_declarations($style));

        // var() only where the grammar allows it, e.g. for colors
        $this->assertSame('color: var(--main-color, blue);', \rcube_css_sanitizer::get_instance()->sanitize_declarations('color: var(--main-color, blue)'));

        // position:fixed (#5264), page (#7604), size units (#1488535)
        $style = 'position: fixed; top: 0; left: 10; width: 800; page: test; line-height: 1';

        $this->assertSame('position: absolute; top: 0; left: 10px; width: 800px; line-height: 1;', \rcube_css_sanitizer::get_instance()->sanitize_declarations($style));
        $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations(''));
    }

    /**
     * Selector lists of the same structure with other names get the same result,
     * names of pseudo-classes and everything in brackets and functions still count
     */
    public function test_selector_shapes()
    {
        $css = '.one > .two { color: red; } .three > .four { color: blue; }'
            . ' a:hover { color: red; } b:unknown { color: blue; }'
            . ' p:not(.five) { color: red; } p:not(.six:unknown) { color: blue; }'
            . ' [title] { color: red; } [title=] { color: blue; }'
            . ' .seven > > .eight { color: red; } .nine > > .ten { color: blue; }';

        $this->assertSame('#rc .v1one > .v1two { color: red; } #rc .v1three > .v1four { color: blue; }'
            . ' #rc a:hover { color: red; } #rc p:not(.v1five) { color: red; } #rc [title] { color: red; }',
            \rcube_utils::mod_css_styles($css, 'rc', false, 'v1'));
    }

    /**
     * Single property values, e.g. of SVG presentation attributes
     */
    public function test_values()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();
        $callback = static function ($url) {
            return str_starts_with($url, '#') ? $url : null;
        };

        $this->assertSame('red', $sanitizer->sanitize_value('fill', 'red', $callback));
        $this->assertSame('url("#grad") none', $sanitizer->sanitize_value('fill', 'url(#grad) none', $callback));
        $this->assertSame('url("#arrow")', $sanitizer->sanitize_value('marker-end', 'url(#arrow)', $callback));
        $this->assertSame('blur(2px) url("#shadow")', $sanitizer->sanitize_value('filter', 'blur(2px) url(#shadow)', $callback));
        $this->assertSame(0, $sanitizer->blocked_count());

        // A URL rejected by the callback drops the value
        $this->assertSame('', $sanitizer->sanitize_value('mask', 'url(http://example.test/mask.svg#m)', $callback));
        $this->assertSame(1, $sanitizer->blocked_count());

        // Without a callback every URL is dropped
        $this->assertSame('', $sanitizer->sanitize_value('stroke', 'url(#grad)'));

        // One value only, no flags, no unknown properties
        $this->assertSame('', $sanitizer->sanitize_value('fill', 'red; color: blue', $callback));
        $this->assertSame('', $sanitizer->sanitize_value('fill', 'red !important', $callback));
        $this->assertSame('', $sanitizer->sanitize_value('fill', 'freeze', $callback));
        $this->assertSame('', $sanitizer->sanitize_value('foo', 'red', $callback));

        // The SVG paint properties are known in style attributes as well
        $this->assertSame('fill: #fff; stroke: none;', \rcube_css_sanitizer::get_instance()->sanitize_declarations('fill: #fff; stroke: none'));
    }

    /**
     * Characters with a meaning in HTML are written as CSS escapes, which mean the same to CSS
     */
    public function test_entities()
    {
        // CSS has no HTML entities, like in a browser "&quot;" is not a quote here
        $css = 'p { font-family: &quot;Times New Roman&quot;, serif; } p::after { content: "a > b"; }';
        $mod = \rcube_utils::mod_css_styles($css, 'rc');

        $this->assertSame('#rc p::after { content: "a \3e  b"; }', $mod);

        $css = 'p::before { content: "Fish & Chips"; }';
        $mod = \rcube_utils::mod_css_styles($css, 'rc');

        // The escape takes the one space after it, the space of the input stays
        $this->assertSame('#rc p::before { content: "Fish \26  Chips"; }', $mod);
        $this->assertSame('content: "Fish \26  Chips";', \rcube_css_sanitizer::get_instance()->sanitize_declarations('content: "Fish & Chips"'));

        // An escaped "&" in an identifier stays part of it
        $sanitizer = \rcube_css_sanitizer::get_instance();
        $this->assertSame('#rc .a\26 b { color: red; }', $sanitizer->sanitize_stylesheet('.a\&b { color: red; }', 'rc', '', 'strval'));
        $this->assertSame('#rc .a\26 b { color: red; }', $sanitizer->sanitize_stylesheet('.a\26 b { color: red; }', 'rc', '', 'strval'));
        $this->assertSame('#rc .a\26  .b { color: red; }', $sanitizer->sanitize_stylesheet('.a\26  .b { color: red; }', 'rc', '', 'strval'));
        $this->assertSame('#rc .a\26  .b { color: red; }', $sanitizer->sanitize_stylesheet('.a\& .b { color: red; }', 'rc', '', 'strval'));
        $this->assertSame('#rc .a\\\ .b\:c { color: red; }', $sanitizer->sanitize_stylesheet('.a\\\ .b\:c { color: red; }', 'rc', '', 'strval'));

        // The output has the same tokens as the input
        $inputs = [
            'p::before { content: "Q & A"; }',
            'p::before { content: "a &  b"; }',
            "p::before { content: '&'; }",
            'p { font-family: "AT & T", serif; }',
            'a[title="a & b"] { color: red; }',
            'a[title=a\&b] { color: red; }',
            '.a\& .b { color: red; }',
            '.a\&\& .b\&c { color: red; }',
            'p { background: url("x.png?a=1&b=2 &c"); }',
        ];

        foreach ($inputs as $css) {
            $mod = $sanitizer->sanitize_stylesheet($css, '', '', 'strval');
            $this->assertStringNotContainsString('&', $mod);
            $this->assertSame($this->token_values($css), $this->token_values($mod), $css);
        }

        $this->assertSame('content: "Q \26  A";', \rcube_css_sanitizer::get_instance()->sanitize_declarations('content: "Q & A"'));
        $this->assertSame('font-family: "AT \26  T", serif;', \rcube_css_sanitizer::get_instance()->sanitize_declarations('font-family: "AT & T", serif'));
        $this->assertSame('#rc a[title="a \26  b"] { color: red; }', $sanitizer->sanitize_stylesheet('a[title="a & b"] { color: red; }', 'rc', '', 'strval'));
    }

    /**
     * CSS escapes and comments mean what they mean to a browser, HTML entities are not decoded
     */
    public function test_escapes_and_comments()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();

        // An escaped quote and a comment in a string are part of the string
        $css = 'p::before { content: "a\"b"; } i::before { content: "\22"; } b::before { content: "/* x */"; color: red; }';
        $this->assertSame('#rc p::before { content: "a\"b"; } #rc i::before { content: "\""; } #rc b::before { content: "/* x */"; color: red; }',
            \rcube_utils::mod_css_styles($css, 'rc'));
        $this->assertSame('#rc p { font-family: "a/*"; color: red; font-family: "*/b"; }',
            \rcube_utils::mod_css_styles('p { font-family: "a/*"; color: red; font-family: "*/b"; }', 'rc'));

        // An entity is text, an escaped "#" is not a color
        $this->assertSame('#rc p::before { content: "\26 lt;b\26 gt;"; }', \rcube_utils::mod_css_styles('p::before { content: "&lt;b&gt;"; }', 'rc'));
        $this->assertSame('#rc i { color: red; }', \rcube_utils::mod_css_styles('p { color: \23 f00; } i { color: r\65 d; }', 'rc'));

        // An escaped url() is a URL. With an entity or a comment in its name it is not, neither is a URL in a string.
        $cases = [
            'p { background: u\72l(http://example.com/a.png); color: red; }' => ['#rc p { color: red; }', 1],
            'p { background: \75 \72 \6c (http://example.com/a.png); color: red; }' => ['#rc p { color: red; }', 1],
            'p { background: &#x75;rl(http://example.com/a.png); color: red; }' => ['#rc p { color: red; }', 0],
            'p { background: u/**/rl(http://example.com/a.png); color: red; }' => ['#rc p { color: red; }', 0],
            'p::before { content: "\"; background: url(http://example.com/a.png); x: \""; }' => [
                '#rc p::before { content: "\"; background: url(http://example.com/a.png); x: \""; }', 0,
            ],
        ];

        foreach ($cases as $css => [$expected, $blocked]) {
            $this->assertSame($expected, \rcube_utils::mod_css_styles($css, 'rc'), $css);
            $this->assertSame($blocked, $sanitizer->blocked_count(), $css);
        }
    }

    /**
     * "<!--" and "-->" are ignored between rules and not valid in a block, as in a browser
     */
    public function test_html_comments()
    {
        $cases = [
            // Between rules, at the start or the end of a line or not
            "<!--\np { color: red; }\n-->" => '#rc p { color: red; }',
            '<!-- p { color: red; } -->' => '#rc p { color: red; }',
            "p { color: red; }\n<!--\ni { color: blue; }" => '#rc p { color: red; } #rc i { color: blue; }',
            'p { color: red; } --> body { position: fixed; }' => '#rc p { color: red; } #rc { position: absolute; }',
            "<!--\n@media screen { p { color: red; } }\n-->" => '@media screen { #rc p { color: red; } }',
            // In a block they start a rule or a declaration that is not valid
            "@media screen {\n<!--\np { color: red; }\n-->\n}" => '',
            "@media screen {\np { color: red; }\n-->\ni { color: blue; }\n}" => '@media screen { #rc p { color: red; } }',
            "p,\n<!--i { color: red; }" => '',
            "p { color: red;\n-->\nbackground: blue; }" => '#rc p { color: red; }',
            "p { color: red -->\n}" => '',
            // In a string they are text
            "p { font-family: \"a\\\n<!--b\"; }" => '#rc p { font-family: "a\3c !--b"; }',
        ];

        foreach ($cases as $css => $expected) {
            $this->assertSame($expected, \rcube_utils::mod_css_styles($css, 'rc'), $css);
        }

        // An unquoted URL keeps them, so this is neither data:image nor http
        $this->assertSame('', \rcube_utils::mod_css_styles("p { background: url(\n<!--data:image/gif,x); }", 'rc', true));
        $this->assertSame(1, \rcube_css_sanitizer::get_instance()->blocked_count());
    }

    /**
     * Deeply nested functions and blocks are dropped, quickly
     */
    public function test_nesting_limit()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();
        $nested = static function ($open, $close, $depth, $inner = '1px') {
            return str_repeat($open, $depth) . $inner . str_repeat($close, $depth);
        };

        // Four levels in a rule, three in a rule in an at-rule
        $four = 'linear-gradient(rgb(calc(1 + (2)) 0 0), red)';
        $three = 'linear-gradient(rgb(calc(1 + 2) 0 0), red)';
        $css = "p { background-image: {$four}; } @media screen { p { background-image: {$three}; } }";
        $this->assertSame("#rc p { background-image: {$four}; } @media screen { #rc p { background-image: {$three}; } }",
            \rcube_utils::mod_css_styles($css, 'rc'));
        $this->assertSame("background-image: {$four};", \rcube_css_sanitizer::get_instance()->sanitize_declarations("background-image: {$four}"));
        $this->assertSame($four, $sanitizer->sanitize_value('background-image', $four));

        // Deeper input is dropped as a whole
        $start = microtime(true);
        foreach ([5, 30, 10000] as $depth) {
            $value = $nested('calc(', ')', $depth);
            $this->assertSame('', \rcube_utils::mod_css_styles("p { width: {$value}; } i { color: red; }", 'rc'));
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations("width: {$value}; color: red"));
            $this->assertSame('', $sanitizer->sanitize_value('width', $value));
        }
        $this->assertLessThan(5, microtime(true) - $start);

        $this->assertSame('', \rcube_utils::mod_css_styles($nested('@media screen { ', '}', 5, 'p { color: red; }'), 'rc'));
        $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations('width: calc(' . $nested('(', ')', 5) . ')'));
        $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations('width: ' . $nested('var(--a, ', ')', 5) . '; color: red'));
    }

    /**
     * Math functions are nested two levels deep at most, a function or block in a math function is a level more
     */
    public function test_math_nesting_limit()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();

        foreach (['calc(1px + calc(2px + 3px))', 'calc((1px + 2px) * 2)', 'min(1px, max(2px, 3px))', 'clamp(1px, calc(2px * 2), 3px)'] as $value) {
            $this->assertSame("width: {$value};", \rcube_css_sanitizer::get_instance()->sanitize_declarations("width: {$value}"));
            $this->assertSame($value, $sanitizer->sanitize_value('width', $value));
        }

        $values = ['calc(1px + calc(2px + calc(3px + 4px)))', 'calc((1px + (2px)) * 2)', 'min(1px, calc((2px + 3px) * 2))',
            'calc(1px + var(--a, (2px)))', 'clamp(1px, clamp(1px, clamp(1px, 1px, 2px), 2px), 2px)'];
        foreach ($values as $value) {
            $this->assertSame('', \rcube_utils::mod_css_styles("p { width: {$value}; } i { color: red; }", 'rc'));
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations("width: {$value}; color: red"));
            $this->assertSame('', $sanitizer->sanitize_value('width', $value));
        }
    }

    /**
     * The CSS budget of a message is limited, input beyond it is dropped until the budget is reset
     */
    public function test_budget()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();

        // Size of the input: style sheets of 100 KB each, mostly an unknown property
        $css = 'p { color: red; x: ' . str_repeat('x', 100000) . '; }';
        $results = [];
        for ($i = 0; $i < 10; $i++) {
            $results[] = \rcube_utils::mod_css_styles($css, 'rc');
        }

        $this->assertSame('#rc p { color: red; }', $results[0]);
        $this->assertSame('', $results[9]);
        $this->assertSame(['#rc p { color: red; }', ''], array_values(array_unique($results)));

        \rcube_css_sanitizer::reset_budget();
        $this->assertSame('#rc p { color: red; }', \rcube_utils::mod_css_styles($css, 'rc'));

        // Cost of the input: long lists of values, distinct to get past the cache
        \rcube_css_sanitizer::reset_budget();
        $this->assertSame('', $sanitizer->sanitize_declarations('background: url(http://example.com/a.png)'));
        $this->assertSame(1, $sanitizer->blocked_count());

        $results = [];
        for ($i = 0; $i < 20; $i++) {
            $results[] = \rcube_css_sanitizer::get_instance()->sanitize_declarations("font-family: f{$i}" . str_repeat(', a', 300));
        }

        $this->assertSame('font-family: f0' . str_repeat(', a', 300) . ';', $results[0]);
        $dropped = array_search('', $results, true);
        $this->assertNotFalse($dropped);
        $this->assertSame([''], array_values(array_unique(array_slice($results, $dropped))));

        // Dropped input has no URLs to allow
        $css = 'font-family: f20' . str_repeat(', a', 300) . '; background: url(http://example.com/b.png)';
        $this->assertSame('', $sanitizer->sanitize_declarations($css));
        $this->assertSame(0, $sanitizer->blocked_count());

        \rcube_css_sanitizer::reset_budget();
        $this->assertSame('font-family: f20' . str_repeat(', a', 300) . ';', \rcube_css_sanitizer::get_instance()->sanitize_declarations('font-family: f20' . str_repeat(', a', 300)));

        // A list of values in grid costs more than one of the same length in other properties
        \rcube_css_sanitizer::reset_budget();
        foreach (['grid', 'grid-template'] as $property) {
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations("{$property}: " . str_repeat('1px ', 900) . '/ 1px'));
            $this->assertSame("{$property}: " . str_repeat('1px ', 20) . '/ 1px;', \rcube_css_sanitizer::get_instance()->sanitize_declarations("{$property}: " . str_repeat('1px ', 20) . '/ 1px'));
        }
        $this->assertSame('font-family: a' . str_repeat(', a', 450) . ';', \rcube_css_sanitizer::get_instance()->sanitize_declarations('font-family: a' . str_repeat(', a', 450)));
    }

    /**
     * Very large input and very long lists are dropped
     */
    public function test_size_limits()
    {
        // About 140 KB of rules
        $css = str_repeat('p { color: red; margin: 0; }', 5000);
        $this->assertSame('', \rcube_utils::mod_css_styles($css, 'rc'));

        // More than 5000 rules, and 3000 rules of more than 5000 tokens together
        $this->assertSame('', \rcube_utils::mod_css_styles(str_repeat('p{color:red}', 5001), 'rc'));
        $this->assertSame(implode(' ', array_fill(0, 3000, '#rc p { color: red; }')),
            \rcube_utils::mod_css_styles(str_repeat('p{color:red}', 3000), 'rc'));

        // 2000 declarations in one block, 2000 values in one declaration
        $this->assertSame('', \rcube_utils::mod_css_styles('p { ' . str_repeat('color: red; ', 2000) . '}', 'rc'));
        $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations(str_repeat('color: red; ', 2000)));
        $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations('font-family: ' . str_repeat('Arial, ', 2000) . 'serif'));
        $this->assertSame('', \rcube_utils::mod_css_styles(str_repeat('a, ', 2000) . 'p { color: red; }', 'rc'));

        // A long list of URLs in one value is fine below the limits
        $value = implode(', ', array_fill(0, 500, 'url(http://example.com/a.png)'));
        $this->assertSame("background-image: {$value};", str_replace('"', '', \rcube_css_sanitizer::get_instance()->sanitize_declarations("background-image: {$value}", 'strval')));
        $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations('background-image: ' . implode(', ', array_fill(0, 2000, 'url(a.png)')), 'strval'));
    }

    /**
     * Output with characters that have a meaning in HTML
     */
    public function test_output_in_html()
    {
        $sanitizer = \rcube_css_sanitizer::get_instance();

        $css = 'p { content: "<!--"; } i { content: "-->"; } b { content: "<![CDATA["; } u { content: "</style>"; }';
        $this->assertSame('#rc p { content: "\3c !--"; } #rc i { content: "--\3e "; }'
            . ' #rc b { content: "\3c ![CDATA["; } #rc u { content: "\3c /style\3e "; }', $sanitizer->sanitize_stylesheet($css, 'rc', '', 'strval'));
        $this->assertDoesNotMatchRegularExpression('/<|>|&/', \rcube_utils::mod_css_styles($css, 'rc'));

        // Output with "<" in front of a letter is dropped
        $this->assertSame('', $sanitizer->sanitize_stylesheet('@media (400px<width) { p { color: red; } }', 'rc', '', 'strval'));
        $this->assertSame('@media (400px < width) { #rc p { color: red; } }',
            $sanitizer->sanitize_stylesheet('@media (400px < width) { p { color: red; } }', 'rc', '', 'strval'));

        // "&" in strings, URLs and attribute selectors
        $css = 'a[title="a&b"] { background: url("x.png?a=1&b=2"); } a[title=a\&b] { color: red; } p::after { content: "&"; }';
        $this->assertSame('#rc a[title="a\26 b"] { background: url("x.png?a=1\26 b=2"); }'
            . ' #rc a[title=a\26 b] { color: red; } #rc p::after { content: "\26 "; }',
            $sanitizer->sanitize_stylesheet($css, 'rc', '', 'strval'));
        $this->assertSame('background: url("x.png?a=1\26 b=2");', \rcube_css_sanitizer::get_instance()->sanitize_declarations('background: url(x.png?a=1&b=2)', 'strval'));
        $this->assertSame('url("#a\26 b")', $sanitizer->sanitize_value('fill', 'url(#a&b)', 'strval'));
    }

    /**
     * Scripting in CSS and URLs with other schemes are dropped
     */
    public function test_scripting()
    {
        $css = 'p { color: red; behavior: url(x.htc); -moz-binding: url(x.xml#y); width: expression(alert(1));'
            . ' background: url(javascript:alert(1)); background-image: src("javascript:alert(1)"); }'
            . ' i { background-image: url(" javascript:alert(1)"); }';

        $this->assertSame('#rc p { color: red; }', \rcube_utils::mod_css_styles($css, 'rc', true));

        $callback = static function ($url) {
            return str_starts_with($url, 'http:') ? $url : null;
        };
        $style = 'color: red; behavior: url(x.htc); -moz-binding: url(x.xml#y); width: expression(alert(1));'
            . ' background: url(javascript:alert(1)); background-image: src("javascript:alert(1)")';

        $this->assertSame('color: red;', \rcube_css_sanitizer::get_instance()->sanitize_declarations($style, $callback));
        $this->assertSame(3, \rcube_css_sanitizer::get_instance()->blocked_count());

        // src() with an accepted URL
        $this->assertSame('background-image: url("http://example.com/a.png");',
            \rcube_css_sanitizer::get_instance()->sanitize_declarations('background-image: src("http://example.com/a.png")', $callback));
        $this->assertSame(0, \rcube_css_sanitizer::get_instance()->blocked_count());
    }

    /**
     * NUL characters, invalid UTF-8 and numbers out of range
     */
    public function test_encoding()
    {
        $this->assertSame("content: \"\u{FFFD}\"; color: red;", \rcube_css_sanitizer::get_instance()->sanitize_declarations("content: \"\x00\"; color: red"));

        $errors = [];
        $hook = static function ($args) use (&$errors) {
            $errors[] = $args['message'] ?? '';
            return $args;
        };

        $plugins = \rcube::get_instance()->plugins;
        $plugins->register_hook('raise_error', $hook);

        try {
            // Input that is not valid UTF-8 is dropped, without an error
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations("font-family: \"a\xC3\x28b\"; color: red"));
            $this->assertSame('', \rcube_utils::mod_css_styles("p { font-family: \"a\xFFb\"; } i { color: blue; }", 'rc'));
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_value('fill', "re\xE2\x82d"));

            // The same for numbers out of range
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_declarations('width: 1e309px; color: red'));
            $this->assertSame('', \rcube_utils::mod_css_styles('p { z-index: 12345678901234567890; } i { color: blue; }', 'rc'));
            $this->assertSame('', \rcube_css_sanitizer::get_instance()->sanitize_value('width', '1e309px'));
        } finally {
            $plugins->unregister_hook('raise_error', $hook);
        }

        $this->assertSame([], $errors);
        $this->assertSame('width: 1px; color: red;', \rcube_css_sanitizer::get_instance()->sanitize_declarations('width: 1px; color: red'));
    }

    /**
     * The parser of the sanitizer gives the same result as Parser::newFromTokens()
     */
    public function test_token_parser()
    {
        $token_parser = new \ReflectionMethod(\rcube_css_sanitizer::class, 'token_parser');
        $inputs = [
            '', ' ', 'p', 'p {', 'p { color: red', 'p { color: red;', 'p { color: "red', "p { content: 'a\nb'; }",
            'p { background: url(', 'p { background: url(a.png', 'p { background: url(a b.png); color: red; }',
            'p { width: calc(1px + (2px', 'p { width: calc(1px + 2px; } i { color: red; }', '@media screen { p {',
            '@media screen { p { color: red; } } i { color: blue; }', '<!-- p { color: red; } -->', 'p { color: red; } -->',
            'p { color: red; ) ] } i { color: blue; }', 'p ) { color: red; }', 'p { color: red }}} i { color: blue; }',
            '/* a */ p /* b */ { /* c */ color: red; } /*', 'p { color: red; } /* x', '.a\\', '.a\26 b { color: red; }',
            ".a\\\n{ color: red; }", "p { content: \"\x00\"; }", 'p { color: red !important; ;; }',
            '@font-face { src: url(a.woff) format("woff"); } @import "a.css";', 'p { margin: 0 } ; i { color: blue }',
            'color: red; background: url(a.png) no-repeat; width: calc(100% - 10px)', '[title="a] { x', '{{{ }}}',
        ];

        $dump = static function ($object) use (&$dump) {
            if (is_array($object)) {
                $result = [];
                foreach ($object as $key => $value) {
                    if (!is_string($key) || !str_contains($key, 'position')) {
                        $result[$key] = $dump($value);
                    }
                }

                return $result;
            }

            return is_object($object) ? [get_class($object) => $dump((array) $object)] : $object;
        };

        foreach ($inputs as $css) {
            $tokens = $this->tokens($css);

            foreach (['parseStylesheet', 'parseRuleList', 'parseDeclarationList', 'parseDeclarationOrAtRuleList', 'parseComponentValueList'] as $method) {
                $expected = Parser::newFromTokens($tokens)->{$method}();
                $result = $token_parser->invoke(null, $tokens)->{$method}();

                $this->assertSame($dump($expected), $dump($result), "{$method}: {$css}");
                $this->assertSame((string) $expected, (string) $result, "{$method}: {$css}");
            }
        }
    }

    /**
     * A URL callback may use the sanitizer itself, e.g. to wash an SVG image
     */
    public function test_nested_use()
    {
        $inner = '';
        $callback = static function ($url) use (&$inner) {
            $inner = \rcube_css_sanitizer::get_instance()->sanitize_declarations('color: blue; background: url(x.png)');
            return $url;
        };

        $result = \rcube_css_sanitizer::get_instance()->sanitize_declarations('background: url(a.png); color: red', $callback);

        $this->assertSame('color: blue;', $inner);
        $this->assertSame('background: url("a.png"); color: red;', $result);
        $this->assertSame(0, \rcube_css_sanitizer::get_instance()->blocked_count());
    }

    /**
     * Tokens of the input, without positions
     */
    private function tokens(string $css): array
    {
        $tokenizer = new DataSourceTokenizer(new StringDataSource($css . ' '));
        $tokens = [];

        while (($token = $tokenizer->consumeToken())->type() !== Token::T_EOF) {
            $tokens[] = $token;
        }

        return $tokens;
    }

    /**
     * Type and value of each token of the input
     */
    private function token_values(string $css): array
    {
        return array_map(static function ($token) {
            return [$token->type(), $token->value()];
        }, $this->tokens($css));
    }
}
