<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_washtml class
 */
class WashtmlTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        \rcube_css_sanitizer::reset_budget();
    }

    /**
     * A helper method to remove comments added by rcube_washtml
     */
    public function cleanupResult($html)
    {
        return preg_replace('/<!-- [a-z]+ (ignored|not allowed) -->/', '', $html);
    }

    /**
     * Test the elimination of some XSS vulnerabilities
     */
    public function test_html_xss()
    {
        // #1488850
        $html = '<a href="data:text/html,&lt;script&gt;alert(document.cookie)&lt;/script&gt;">Firefox</a>'
            . '<a href="vbscript:alert(document.cookie)">Internet Explorer</a></p>'
            . '<A href="data:text/html,&lt;script&gt;alert(document.cookie)&lt;/script&gt;">Firefox</a>'
            . '<A HREF="vbscript:alert(document.cookie)">Internet Explorer</a>'
            . '<a href="data:application/xhtml+xml;base64,PGh0bW">CLICK ME</a>'; // #6896

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertDoesNotMatchRegularExpression('/data:text/', $washed, 'Remove data:text/html links');
        $this->assertDoesNotMatchRegularExpression('/vbscript:/', $washed, 'Remove vbscript: links');
        $this->assertDoesNotMatchRegularExpression('/data:application/', $washed, 'Remove data:application links');
    }

    /**
     * Test fixing of invalid href
     */
    public function test_href()
    {
        $html = "<p><a href=\"\nhttp://test.com\n\">Firefox</a><a href=\"domain.com\">Firefox</a>";

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|href="http://test\.com"|', $washed, 'Link href with newlines (#1488940)');
        $this->assertMatchesRegularExpression('|href="http://domain\.com"|', $washed, 'Link href with no protocol (#7454)');
    }

    /**
     * Test data:image with newlines (#8613)
     */
    public function test_data_image_with_newline()
    {
        $html = "<p><img src=\"data:image/png;base64,12345\n\t+/ABC=\" /></p>";

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertSame("<p><img src=\"data:image/png;base64,12345\n\t+/ABC=\" /></p>", $this->cleanupResult($washed));
    }

    /**
     * Test XSS in area's href (#5240)
     */
    public function test_href_area()
    {
        $html = '<p><area href="data:text/html,&lt;script&gt;alert(document.cookie)&lt;/script&gt;">'
            . '<area href="vbscript:alert(document.cookie)">Internet Explorer</p>'
            . '<area href="javascript:alert(document.domain)" shape=default>'
            . '<p><AREA HREF="data:text/html,&lt;script&gt;alert(document.cookie)&lt;/script&gt;">'
            . '<Area href="vbscript:alert(document.cookie)">Internet Explorer</p>'
            . '<area HREF="javascript:alert(document.domain)" shape=default>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertDoesNotMatchRegularExpression('/data:text/', $washed, 'data:text/html in area href');
        $this->assertDoesNotMatchRegularExpression('/vbscript:/', $washed, 'vbscript: in area href');
        $this->assertDoesNotMatchRegularExpression('/javascript:/', $washed, 'javascript: in area href');
    }

    /**
     * Test removing of object tag, but keeping innocent children
     */
    public function test_object()
    {
        $html = "<div>\n<object data=\"move.swf\" type=\"application/x-shockwave-flash\">\n"
               . "<param name=\"foo\" value=\"bar\">\n"
               . '<p>This alternative text should survive</p>'
               . "</object>\n</div>";
        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertDoesNotMatchRegularExpression('/<\/?object/', $washed, 'Remove object tag');
        $this->assertDoesNotMatchRegularExpression('/<param/', $washed, 'Remove param tag');
        $this->assertMatchesRegularExpression('/<p>/', $washed, 'Keep embedded tags');
    }

    /**
     * Test handling HTML comments
     */
    public function test_comments()
    {
        $washer = new \rcube_washtml();

        $html = '<!--[if gte mso 10]><p>p1</p><!--><p>p2</p>';
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame('<p>p2</p>', $washed, 'HTML conditional comments (#1489004)');

        $html = '<!--TestCommentInvalid><p>test</p>';
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame('<p>test</p>', $washed, 'HTML invalid comments (#1487759)');

        $html = '<p>para1</p><!-- comment --><p>para2</p>';
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame('<p>para1</p><p>para2</p>', $washed, 'HTML comments - simple comment');

        $html = '<p>para1</p><!-- <hr> comment --><p>para2</p>';
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame('<p>para1</p><p>para2</p>', $washed, 'HTML comments - tags inside (#1489904)');

        $html = '<p>para1</p><!-- comment => comment --><p>para2</p>';
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame('<p>para1</p><p>para2</p>', $washed, 'HTML comments - bracket inside');

        $html = "<p><!-- span>1</span -->\n<span>2</span>\n<!-- >3</span --><span>4</span></p>";
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame("<p>\n<span>2</span>\n<span>4</span></p>", $washed, 'HTML comments (#6464)');
    }

    /**
     * Test fixing of invalid self-closing elements (#1489137)
     */
    public function test_self_closing()
    {
        $html = '<textarea>test';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|<textarea>test</textarea>|', $washed);
    }

    /**
     * Test fixing of invalid closing tags (#1489446)
     */
    public function test_closing_tag_attrs()
    {
        $html = '<a href="http://test.com">test</a href>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|</a>|', $washed);
    }

    /**
     * Test fixing of invalid lists nesting (#1488768)
     */
    public function test_lists()
    {
        $data = [
            [
                '<ol><li>First</li><li>Second</li><ul><li>First sub</li></ul><li>Third</li></ol>',
                '<ol><li>First</li><li>Second<ul><li>First sub</li></ul></li><li>Third</li></ol>',
            ],
            [
                '<ol><li>First<ul><li>First sub</li></ul></li></ol>',
                '<ol><li>First<ul><li>First sub</li></ul></li></ol>',
            ],
            [
                '<ol><li>First<ol><li>First sub</li></ol></li></ol>',
                '<ol><li>First<ol><li>First sub</li></ol></li></ol>',
            ],
            [
                '<ul><li>First</li><ul><li>First sub</li><ul><li>sub sub</li></ul></ul><li></li></ul>',
                '<ul><li>First<ul><li>First sub<ul><li>sub sub</li></ul></li></ul></li><li></li></ul>',
            ],
            [
                '<ul><li>First</li><li>second</li><ul><ul><li>sub sub</li></ul></ul></ul>',
                '<ul><li>First</li><li>second<ul><ul><li>sub sub</li></ul></ul></li></ul>',
            ],
            [
                '<ol><ol><ol></ol></ol></ol>',
                '<ol><ol><ol></ol></ol></ol>',
            ],
            [
                '<div><ol><ol><ol></ol></ol></ol></div>',
                '<div><ol><ol><ol></ol></ol></ol></div>',
            ],
        ];

        foreach ($data as $element) {
            \rcube_washtml::fix_broken_lists($element[0]);

            $this->assertSame($element[1], $element[0], 'Broken nested lists (#1488768)');
        }
    }

    /**
     * Test color style handling (#1489697)
     */
    public function test_color_style()
    {
        $html = '<p style="font-size: 10px; color: rgb(241, 245, 218)">a</p>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|color: rgb\(241, 245, 218\)|', $washed, 'Color style (#1489697)');
        $this->assertMatchesRegularExpression('|font-size: 10px|', $washed, 'Font-size style');
    }

    /**
     * Test handling of unicode chars in style (#1489777)
     */
    public function test_style_unicode()
    {
        $html = "<html><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\" />
            <body><span style='font-family:\"新細明體\",\"serif\";color:red'>test</span></body></html>";

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression(
            '|style="font-family: \&quot;新細明體\&quot;,\&quot;serif\&quot;; color: red"|',
            $washed,
            'Unicode chars in style attribute - quoted (#1489697)'
        );

        $html = "<html><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\" />
            <body><span style='font-family:新細明體;color:red'>test</span></body></html>";

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression(
            '|style="font-family: 新細明體; color: red"|',
            $washed,
            'Unicode chars in style attribute (#1489697)'
        );
    }

    /**
     * Test deprecated body attributes (#7109)
     */
    public function test_style_body_attrs()
    {
        $html = '<html><meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
            <body bgcolor="#fff" text="#000" background="#test" link="#111" alink="#222" vlink="#333">
            </body></html>';

        $washer = new \rcube_washtml(['html_elements' => ['body']]);
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|bgcolor="#fff"|', $washed, 'Body bgcolor attribute');
        $this->assertMatchesRegularExpression('|text="#000"|', $washed, 'Body text attribute');
        $this->assertMatchesRegularExpression('|background="#test"|', $washed, 'Body background attribute');
        $this->assertMatchesRegularExpression('|link="#111"|', $washed, 'Body link attribute');
        $this->assertMatchesRegularExpression('|alink="#222"|', $washed, 'Body alink attribute');
        $this->assertMatchesRegularExpression('|vlink="#333"|', $washed, 'Body vlink attribute');

        $html = '<html><body background="data:image/png,x);background:url(//ATTACKER_SERVER/track?uid=test"></body></html>';

        $washer = new \rcube_washtml(['html_elements' => ['body']]);
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|x-washed="background"|', $washed, 'Body evil background');
    }

    /**
     * Test style item fixes
     */
    public function test_style_wash()
    {
        $html = '<p style="line-height: 1; height: 10">a</p>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertMatchesRegularExpression('|line-height: 1;|', $washed, 'Untouched line-height (#1489917)');
        $this->assertMatchesRegularExpression('|; height: 10px|', $washed, 'Fixed height units');

        $html = "<div style=\"padding: 0px\n   20px;border:1px solid #000;\"></div>";
        $expected = '<div style="padding: 0px 20px; border: 1px solid #000"></div>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertSame($this->cleanupResult($washed), $expected, 'White-space and new-line characters handling');
    }

    /**
     * Test invalid style cleanup - XSS prevention (#1490227)
     */
    public function test_style_wash_xss()
    {
        $html = "<img style=aaa:'\"/onerror=alert(1)//'>";
        $exp = '<img x-washed="style" />';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertStringContainsString($exp, $washed, 'Style quotes XSS issue (#1490227)');

        $html = "<img style=aaa:'&quot;/onerror=alert(1)//'>";

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertStringContainsString($exp, $washed, 'Style quotes XSS issue (#1490227)');

        $html = '<div style=\'content: "\0026quot;; background: url(//http.cat/418); content:""; width: 100%; height: 100%;\'>test</div>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        // The URL is a part of a string in the content property
        $this->assertFalse($washer->extlinks);
        $this->assertStringContainsString('<div style="content: &quot;\26 quot;; background: url(//http.cat/418); content:&quot;&quot;; width: 100%; height: 100%; &quot;">test</div>', $washed);
    }

    /**
     * The HTML parser decodes the entities of a style attribute once, the CSS parser handles CSS escapes and comments
     */
    public function test_style_wash_decoding()
    {
        $cases = [
            '<p style="font-family: &quot;Times New Roman&quot;, serif">' => ['<p style="font-family: &quot;Times New Roman&quot;, serif">', false],
            '<p style="content: &quot;&amp;lt;b&amp;gt;&quot;">' => ['<p style="content: &quot;\26 lt;b\26 gt;&quot;">', false],
            '<p style="font-family: &quot;A\&quot;B&quot;, serif">' => ['<p style="font-family: &quot;A\&quot;B&quot;, serif">', false],
            '<p style="content: &quot;/* x */&quot;; color: red">' => ['<p style="content: &quot;/* x */&quot;; color: red">', false],
            '<p style="background: url(&quot;http://example.com/a.png&quot;); color: red">' => ['<p style="color: red">', true],
            '<p style="background: u\72l(http://example.com/a.png); color: red">' => ['<p style="color: red">', true],
            '<p style="background: &amp;#x75;rl(http://example.com/a.png); color: red">' => ['<p style="color: red">', false],
            '<p style="background: url(&amp;#x68;ttp://example.com/a.png); color: red">' => ['<p style="color: red">', false],
        ];

        foreach ($cases as $html => [$expected, $extlinks]) {
            $washer = new \rcube_washtml();
            $washed = $washer->wash($html . 'x</p>');

            $this->assertStringContainsString($expected, $washed, $html);
            $this->assertSame($extlinks, $washer->extlinks, $html);
        }
    }

    /**
     * New lines and tabs in a style attribute reach the CSS parser as they are, as in a browser
     */
    public function test_style_wash_newlines()
    {
        $cases = [
            // white-space between tokens
            "<p style=\"color:\tred;\tfont-size:\t12px\">" => ['<p style="color: red; font-size: 12px">', false],
            "<p style=\"color: red;\r\nfont-size: 12px\">" => ['<p style="color: red; font-size: 12px">', false],
            "<p style=\"font-family: Arial,\n\tsans-serif\">" => ['<p style="font-family: Arial, sans-serif">', false],
            "<p style=\"background: url(\n&quot;http://example.com/a.png&quot;\n); color: red\">" => ['<p style="color: red">', true],
            // a new line ends a string, a tab and an escaped new line do not
            "<p style=\"content: &quot;a\nb&quot;; color: red\">" => ['<p x-washed="style">', false],
            "<p style=\"font-family: &quot;Times\nNew Roman&quot;, serif; color: red\">" => ['<p x-washed="style">', false],
            "<p style=\"font-family: &quot;x\n; background: url(http://example.com/a.png)\">" => ['<p x-washed="style">', true],
            "<p style=\"font-family: &quot;x\r; background: url(http://example.com/a.png)\">" => ['<p x-washed="style">', true],
            '<p style="font-family: &quot;x&#10;; background: url(http://example.com/a.png)">' => ['<p x-washed="style">', true],
            "<p style=\"background: url(&quot;http://example.com/\na.png&quot;); color: red\">" => ['<p x-washed="style">', false],
            "<p style=\"content: &quot;a\tb&quot;; color: red\">" => ['<p style="content: &quot;a\9 b&quot;; color: red">', false],
            "<p style=\"content: &quot;a\\\nb&quot;; color: red\">" => ['<p style="content: &quot;ab&quot;; color: red">', false],
            // cases of CVE-2024-42010 with new lines and tabs between the tokens
            "<p style=\"background:\n\\0075\\0072\\00006c('//evil.com/test');\tcolor: red\">" => ['<p style="color: red">', null],
            "<p style=\"background:\t\\75 \\72 \\6C ('/images/img.png'); color: red\">" => ['<p style="color: red">', false],
            "<p style=\"background:\nu\\r\\l('/images/img2.png'); color: red\">" => ['<p style="color: red">', false],
            "<p style=\"background:\turl(\n'//żą.ść?data:image&amp;leak'\n); color: red\">" => ['<p style="color: red">', null],
            "<p style=\"background:\nurl('//data:image&amp;leak'); color: red\">" => ['<p style="color: red">', null],
            "<p style=\"background:\n\timage-set('//evil.com/img.png' 1x); color: red\">" => ['<p style="color: red">', null],
            "<p style=\"left:\nexpression(document.body.offsetWidth-20); color: red\">" => ['<p style="color: red">', false],
            "<p style=\"background:\nnone\n!important\">" => ['<p style="background: none !important">', false],
        ];

        foreach ($cases as $html => [$expected, $extlinks]) {
            $washer = new \rcube_washtml();
            $washed = $washer->wash($html . 'x</p>');

            $this->assertStringContainsString($expected, $washed, $html);
            if ($extlinks !== null) {
                $this->assertSame($extlinks, $washer->extlinks, $html);
            }
        }
    }

    /**
     * Test handling of title tag
     */
    public function test_title()
    {
        $washer = new \rcube_washtml();

        $html = '<html><head><title>title1</title></head><body><p>test</p></body>';
        $washed = $washer->wash($html);

        $this->assertSame('<p>test</p>', $this->cleanupResult($washed));

        $html = '<html><head><title>title1<img />title2</title></head><body><p>test</p></body>';
        $washed = $washer->wash($html);

        $this->assertSame('<p>test</p>', $this->cleanupResult($washed));
    }

    /**
     * Test SVG cleanup
     */
    public function test_wash_svg()
    {
        $svg = '<?xml version="1.0" standalone="no"?>
<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">
<svg version="1.1" baseProfile="full" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:cc="http://creativecommons.org/ns#" viewBox="0 0 100 100">
  <polygon id="triangle" points="0,0 0,50 50,0" fill="#009900" stroke="#004400" onmouseover="alert(1)" />
  <text x="50" y="68" font-size="48" fill="#FFF" text-anchor="middle"><![CDATA[410]]></text>
  <script type="text/javascript">
    alert(document.cookie);
  </script>
  <text x="10" y="25" >An example text</text>
  <a xlink:href="http://www.w.pl"><rect width="100%" height="100%" /></a>
  <foreignObject xlink:href="data:text/xml,%3Cscript xmlns=\'http://www.w3.org/1999/xhtml\'%3Ealert(1)%3C/script%3E"/>
  <set attributeName="onmouseover" to="alert(1)"/>
  <animate attributeName="onunload" to="alert(1)"/>
  <animate attributeName="xlink:href" begin="0" from="javascript:alert(1)" />
</svg>';

        $exp = '<svg xmlns:cc="http://creativecommons.org/ns#" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns="http://www.w3.org/2000/svg" version="1.1" baseProfile="full" viewBox="0 0 100 100">
  <polygon id="triangle" points="0,0 0,50 50,0" fill="#009900" stroke="#004400" x-washed="onmouseover" />
  <text x="50" y="68" font-size="48" fill="#FFF" text-anchor="middle">410</text>
  <!-- script not allowed -->
  <text x="10" y="25">An example text</text>
  <a xlink:href="http://www.w.pl"><rect width="100%" height="100%" /></a>
  <!-- foreignobject ignored -->
  <set attributeName="onmouseover" x-washed="to" />
  <animate attributeName="onunload" x-washed="to" />
  <!-- animate blocked -->
</svg>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($svg);

        $this->assertSame($washed, $exp, 'SVG content');
    }

    /**
     * Test SVG cleanup
     *
     * @dataProvider provide_wash_svg_tests_cases
     */
    #[DataProvider('provide_wash_svg_tests_cases')]
    public function test_wash_svg_tests($input, $expected)
    {
        $washer = new \rcube_washtml();
        $washed = $washer->wash($input);

        $this->assertSame($expected, $this->cleanupResult($washed), 'SVG content');
    }

    /**
     * Test cases for SVG tests
     */
    public static function provide_wash_svg_tests_cases(): iterable
    {
        $svg1 = "<svg id='x' width='100' height='100'><a xlink:href='javascript:alert(1)'><rect x='0' y='0' width='100' height='100' /></a></svg>";

        return [
            [
                '<head xmlns="&quot;&gt;&lt;script&gt;alert(document.domain)&lt;/script&gt;"><svg></svg></head>',
                '<svg></svg>',
            ],
            [
                '<head xmlns="&quot; onload=&quot;alert(document.domain)">Hello victim!<svg></svg></head>',
                'Hello victim!<svg></svg>',
            ],
            [
                '<p>Hello victim!<svg xmlns="&quot; onload=&quot;alert(document.domain)"></svg></p>',
                '<p>Hello victim!<svg /></p>',
            ],
            [
                '<html><p>Hello victim!<svg xmlns="&quot; onload=&quot;alert(document.domain)"></svg></p>',
                '<p>Hello victim!<svg></svg></p>',
            ],
            [
                '<svg xmlns="&quot; onload=&quot;alert(document.domain)" />',
                '<svg />',
            ],
            [
                '<html><svg xmlns="&quot; onload=&quot;alert(document.domain)" />',
                '<svg></svg>',
            ],
            [
                '<svg><a xlink:href="javascript:alert(1)"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><a x-washed="xlink:href"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                '<html><svg><a xlink:href="javascript:alert(1)"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><a x-washed="xlink:href"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                '<svg><animate xlink:href="#xss" attributeName="href" values="javascript:alert(1)" />'
                    . '<a id="xss"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><!-- animate blocked --><a id="xss"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                '<html><svg><animate xlink:href="#xss" attributeName="href" values="javascript:alert(1)" />'
                    . '<a id="xss"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><!-- animate blocked --><a id="xss"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                '<svg><animate xlink:href="#xss" attributeName="href" from="javascript:alert(1)" to="1" />'
                    . '<a id="xss"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><!-- animate blocked --><a id="xss"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                '<svg><set xlink:href="#xss" attributeName="href" from="?" to="javascript:alert(1)" />'
                    . '<a id="xss"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><!-- set blocked --><a id="xss"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                '<svg><a class="a"><animate attributeName="xlink:href" values="javascript:alert(1)" /></a></svg>',
                '<svg><a class="a"><!-- animate blocked --></a></svg>',
            ],
            [
                '<title><html><head><meta><body></title><svg><a class="a"><animate attributeName="xlink:href" values="javascript:alert(1)" /></a></svg>',
                '<svg><a class="a"><!-- animate blocked --></a></svg>',
            ],
            [
                '<svg><animate xlink:href="#xss" attributename="href" dur="5s" repeatCount="indefinite" keytimes="0;0;1" values="https://portswigger.net?;javascript:alert(1);0" />'
                    . '<a id="xss"><text x="20" y="20">XSS</text></a></svg>',
                '<svg><!-- animate blocked --><a id="xss"><text x="20" y="20">XSS</text></a></svg>',
            ],
            [
                "<svg><use href=\"data:image/svg+xml,&lt;svg id='x' xmlns='http://www.w3.org/2000/svg' "
                    . "xmlns:xlink='http://www.w3.org/1999/xlink' width='100' height='100'&gt;&lt;a xlink:href='javascript:alert(1)'&gt;"
                    . "&lt;rect x='0' y='0' width='100' height='100' /&gt;&lt;/a&gt;&lt;/svg&gt;\"></use></svg>",
                '<svg><use href="data:image/svg+xml;base64,PHN2ZyB4bWxuczp4bGluaz0iaHR0cDovL3d3dy53'
                    . 'My5vcmcvMTk5OS94bGluayIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiBpZD0ie'
                    . 'CIgd2lkdGg9IjEwMCIgaGVpZ2h0PSIxMDAiPjxhIHgtd2FzaGVkPSJ4bGluazpocmVmIj48cmVjdC'
                    . 'B4PSIwIiB5PSIwIiB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgLz48L2E+PC9zdmc+" /></svg>',
            ],
            [
                '<svg><use href="data:image/svg+xml;base64,' . base64_encode($svg1) . '"></use></svg>',
                '<svg><use href="data:image/svg+xml;base64,PHN2ZyBpZD0ieCIgd2lkdGg9IjEwMCIgaGVpZ2h'
                    . '0PSIxMDAiPjxhIHgtd2FzaGVkPSJ4bGluazpocmVmIj48cmVjdCB4PSIwIiB5PSIwIiB3aWR0aD0'
                    . 'iMTAwIiBoZWlnaHQ9IjEwMCIgLz48L2E+PC9zdmc+" /></svg>',
            ],
            [
                '<svg><script href="data:text/javascript,alert(1)" /><text x="20" y="20">XSS</text></svg>',
                '<svg><text x="20" y="20">XSS</text></svg>',
            ],
            [
                '<html><svg><use href="data:image/s vg+xml;base64,' // space
                    . 'PHN2ZyBpZD0ieCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4gPGltYWdlIGhy'
                    . 'ZWY9IngiIG9uZXJyb3I9ImFsZXJ0KCcxJykiLz48L3N2Zz4=#x"></svg></html>',
                '<svg><use x-washed="href"></use></svg>',
            ],
            [
                '<html><svg><use href="data:image/s' . "\n" . 'vg+xml;base64,' // new-line
                    . 'PHN2ZyBpZD0ieCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4gPGltYWdlIGhy'
                    . 'ZWY9IngiIG9uZXJyb3I9ImFsZXJ0KCcxJykiLz48L3N2Zz4=#x"></svg></html>',
                '<svg><use x-washed="href"></use></svg>',
            ],
            [
                '<html><svg><use href="data:image/s	vg+xml;base64,' // tab
                    . 'PHN2ZyBpZD0ieCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4gPGltYWdlIGhy'
                    . 'ZWY9IngiIG9uZXJyb3I9ImFsZXJ0KCcxJykiLz48L3N2Zz4=#x"></svg></html>',
                '<svg><use x-washed="href"></use></svg>',
            ],
            [
                '<html><svg><animate attributeName="href " values="javascript:alert(\'XSS\')" href="#link" /></animate></svg></html>',
                '<svg><!-- animate blocked --></svg>',
            ],
            [
                '<html><svg><defs><filter><feImage href="http://external.site"/></filter></defs></html>',
                '<svg><defs><filter><feimage x-washed="href"></feimage></filter></defs></svg>',
            ],
            [
                '<html><svg><defs><filter><feImage xlink:href="http://external.site"/></filter></defs></html>',
                '<svg><defs><filter><feimage x-washed="xlink:href"></feimage></filter></defs></svg>',
            ],
            [
                '<svg><rect fill="url(http://attacker.com"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                '<svg><rect fill="u\72l(http://attacker.com"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                '<svg><rect fill="/**/url(http://attacker.com)"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                '<svg><animate attributeName="mask" values="url(https://external.site)" fill="freeze" dur="0.1s" /></svg>',
                '<svg><animate attributeName="mask" fill="freeze" dur="0.1s" x-washed="values" /></svg>',
            ],
            [
                '<svg><animate attributeName="mask" values="none;url(https://external.site);url(https://external.site)"'
                    . ' repeatCount="indefinite" dur="1s" /></svg>',
                '<svg><animate attributeName="mask" repeatCount="indefinite" dur="1s" x-washed="values" /></svg>',
            ],
            [
                '<svg><animate attributeName="cursor" attributeType="CSS" values="url(https://external.site),auto"'
                    . ' feel="freeze" dur="1s" /></svg>',
                '<svg><animate attributeName="cursor" attributeType="CSS" dur="1s" x-washed="values feel" /></svg>',
            ],
            [
                '<svg><animate attributeName="fill" values="url(http://external.site)" dur="1s" begin="0s" fill="freeze" /></svg>',
                '<svg><animate attributeName="fill" dur="1s" begin="0s" fill="freeze" x-washed="values" /></svg>',
            ],
            [
                '<svg><rect><animate attributeName="style" values="filter:url(http://attacker.com)" dur="0s" fill="freeze"/></rect></svg>',
                '<svg><rect><animate attributeName="style" dur="0s" fill="freeze" x-washed="values" /></rect></svg>',
            ],
            [
                '<svg><rect><animate attributeName="style" values="width:expression(alert(1))" dur="0s" fill="freeze"/></rect></svg>',
                '<svg><rect><animate attributeName="style" dur="0s" fill="freeze" x-washed="values" /></rect></svg>',
            ],
            [
                '<svg><rect><animate attributeName="style" values="position:fixed;top:0;left:0" dur="0s" fill="freeze"/></rect></svg>',
                '<svg><rect><animate attributeName="style" values="position: absolute; top: 0; left: 0" dur="0s" fill="freeze" /></rect></svg>',
            ],
            [
                '<svg><rect><animate attributeName="style" by="filter:url(http://attacker.example/track)" dur="0s" fill="freeze"/></rect></svg>',
                '<svg><rect><animate attributeName="style" dur="0s" fill="freeze" x-washed="by" /></rect></svg>',
            ],
            [
                '<svg><image><animate attributeName="src" values="http://attacker.example/a" dur="1s"/></image></svg>',
                '<svg><image><animate attributeName="src" dur="1s" x-washed="values" /></image></svg>',
            ],
            [
                '<svg><image><animate attributeName="src" to="http://attacker.example/b" dur="1s"/></image></svg>',
                '<svg><image><animate attributeName="src" dur="1s" x-washed="to" /></image></svg>',
            ],
            [
                '<svg><image><animate attributeName="src" from="http://attacker.example/c1" to="http://attacker.example/c2" dur="1s"/></image></svg>',
                '<svg><image><animate attributeName="src" dur="1s" x-washed="from to" /></image></svg>',
            ],
            [
                '<svg><image><set attributeName="src" to="http://attacker.example/d"/></image></svg>',
                '<svg><image><set attributeName="src" x-washed="to" /></image></svg>',
            ],
            [
                '<svg><image><animate attributeName="src" by="http://attacker.example/a"/></image></svg>',
                '<svg><image><animate attributeName="src" x-washed="by" /></image></svg>',
            ],
            [
                '<svg><image><animate attributeName="fill" by="url(http://attacker.example/a)"/></image></svg>',
                '<svg><image><animate attributeName="fill" x-washed="by" /></image></svg>',
            ],
            [
                // FuncIRI smuggled through 'by' on a presentation attribute
                '<svg><rect><animate attributeName="fill" by="url(http://attacker.example/f)" dur="1s"/></rect></svg>',
                '<svg><rect><animate attributeName="fill" dur="1s" x-washed="by" /></rect></svg>',
            ],

            [
                // FuncIRI smuggled through 'from'
                '<svg><rect><animate attributeName="fill" from="url(http://attacker.example/g)" dur="1s"/></rect></svg>',
                '<svg><rect><animate attributeName="fill" dur="1s" x-washed="from" /></rect></svg>',
            ],
            [
                // Hex escape terminated by a space (CSS Syntax L3, 4.3.7)
                '<svg><rect fill="u\72 l(http://attacker.example/h)"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                // Zero-padded hex escape
                '<svg><rect fill="\000075rl(http://attacker.example/i)"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                // Literal escape: backslash before a non-hex character
                '<svg><rect fill="u\rl(http://attacker.example/j)"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                // Several literal escapes combined
                '<svg><rect fill="\u\r\l(http://attacker.example/k)"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
            [
                // Escaped url() smuggled through a SMIL 'by' attribute
                '<svg><rect><animate attributeName="fill" by="u\rl(http://attacker.example/l)" dur="1s"/></rect></svg>',
                '<svg><rect><animate attributeName="fill" dur="1s" x-washed="by" /></rect></svg>',
            ],
            [
                // An escaped "#" starts an identifier, not a color, so this is not a valid paint
                '<svg><rect fill="\23 ff0000"/></svg>',
                '<svg><rect x-washed="fill" /></svg>',
            ],
        ];
    }

    /**
     * Test various XSS issues
     *
     * @dataProvider provide_wash_xss_tests_cases
     */
    #[DataProvider('provide_wash_xss_tests_cases')]
    public function test_wash_xss_tests($input, $expected)
    {
        $washer = new \rcube_washtml(['allow_remote' => true, 'html_elements' => ['body']]);
        $washed = $washer->wash($input);

        $this->assertSame($expected, $this->cleanupResult($washed), 'XSS issues');
    }

    /**
     * Test cases for various XSS issues
     */
    public static function provide_wash_xss_tests_cases(): iterable
    {
        return [
            [
                '<html><base href="javascript:/a/-alert(1)///////"><a href="../lol/safari.html">test</a>',
                '<body><a x-washed="href">test</a></body>',
            ],
            [
                '<html><math><x href="javascript:alert(1)">blah</x>',
                '<body><math>blah</math></body>',
            ],
            [
                '<html><a href="j&#x61vascript:alert(1)">XSS</a>',
                '<body><a x-washed="href">XSS</a></body>',
            ],
            [
                '<html><a href="&#x6a avascript:alert(1)">XSS</a>',
                '<body><a x-washed="href">XSS</a></body>',
            ],
            [
                '<html><a href="&#x6a avascript:alert(1)">XSS</a>',
                '<body><a x-washed="href">XSS</a></body>',
            ],
            [
                '<html><body background="javascript:alert(1)">',
                '<body x-washed="background"></body>',
            ],
            [
                '<html><body><img fill=\'asd:url(#asd)" src="x" onerror="alert(1)\' />',
                '<body><img x-washed="fill" /></body>',
            ],
            [
                '<html><math href="javascript:alert(location);"><mi>clickme</mi></math>',
                '<body><math x-washed="href"><mi>clickme</mi></math></body>',
            ],
            [
                '<html><math><mstyle href="javascript:alert(location);"><mi>clickme</mi></mstyle></math>',
                '<body><math><mstyle x-washed="href"><mi>clickme</mi></mstyle></math></body>',
            ],
            [
                '<html><math><msubsup href="javascript:alert(location);"><mi>clickme</mi></msubsup></math>',
                '<body><math><msubsup x-washed="href"><mi>clickme</mi></msubsup></math></body>',
            ],
            [
                '<html><math><ms HREF="javascript:alert(location);">clickme</ms></math>',
                '<body><math><ms x-washed="href">clickme</ms></math></body>',
            ],
            [
                '<html><body><div style="color:red&amp;#59background:&amp;#117rl(http://ATTACKER/z.gif)"></div>',
                '<body><div x-washed="style"></div></body>',
            ],
            // cases that should pass w/o changes
            [
                '<svg><image><animate attributeName="src" values="http://host/a" dur="1s" /></image></svg>',
                '<svg><image><animate attributeName="src" values="http://host/a" dur="1s" /></image></svg>',
            ],
            [
                '<svg><image><animate attributeName="src" to="http://host/b" dur="1s" /></image></svg>',
                '<svg><image><animate attributeName="src" to="http://host/b" dur="1s" /></image></svg>',
            ],
            [
                '<svg><image><animate attributeName="src" from="http://host/c1" to="http://host/c2" dur="1s" /></image></svg>',
                '<svg><image><animate attributeName="src" from="http://host/c1" to="http://host/c2" dur="1s" /></image></svg>',
            ],
            [
                '<svg><image><set attributeName="src" to="http://host/d" /></image></svg>',
                '<svg><image><set attributeName="src" to="http://host/d" /></image></svg>',
            ],
        ];
    }

    /**
     * Test position:fixed cleanup - (#5264)
     */
    public function test_style_wash_position_fixed()
    {
        $html = "<img style='position:fixed' /><img style=\"position:/**/ fixed; top:10px\" />";
        $exp = '<img style="position: absolute" /><img style="position: absolute; top: 10px" />';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertStringContainsString($exp, $washed, 'Position:fixed (#5264)');
    }

    /**
     * Test MathML cleanup
     */
    public function test_wash_mathml()
    {
        $mathml = '<html><head><meta http-equiv="content-type" content="text/html; charset=utf-8"></head><body>
            <math><semantics>
                <mrow>
                    <msub><mi>I</mi><mi>D</mi></msub>
                    <mo>=</mo>
                    <mfrac><mn>1</mn><mn>2</mn></mfrac>
                    <msub><mi>k</mi><mi>n</mi></msub>
                    <mfrac><mi>W</mi><mi>L</mi></mfrac>
                    <mo stretchy="false">(</mo>
                    <msub><mi>V</mi><mrow><mi>G</mi><mi>S</mi></mrow></msub>
                    <mo>-</mo><msub><mi>V</mi><mi>t</mi></msub><msup>
                    <mo stretchy="false">)</mo><mn>2</mn></msup>
                </mrow>
                <annotation encoding="TeX">I_D = \frac{1}{2} k_n \frac{W}{L} (V_{GS}-V_t)^2</annotation>
            </semantics></math>
            </body></html>';

        $exp = '<!-- html ignored --><!-- head ignored --><!-- meta ignored --><!-- body ignored -->
            <math><semantics>
                <mrow>
                    <msub><mi>I</mi><mi>D</mi></msub>
                    <mo>=</mo>
                    <mfrac><mn>1</mn><mn>2</mn></mfrac>
                    <msub><mi>k</mi><mi>n</mi></msub>
                    <mfrac><mi>W</mi><mi>L</mi></mfrac>
                    <mo stretchy="false">(</mo>
                    <msub><mi>V</mi><mrow><mi>G</mi><mi>S</mi></mrow></msub>
                    <mo>-</mo><msub><mi>V</mi><mi>t</mi></msub><msup>
                    <mo stretchy="false">)</mo><mn>2</mn></msup>
                </mrow>
                <annotation encoding="TeX">I_D = \frac{1}{2} k_n \frac{W}{L} (V_{GS}-V_t)^2</annotation>
            </semantics></math>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($mathml);

        // remove whitespace between tags
        $washed = preg_replace('/>[\s\r\n\t]+</', '><', $washed);
        $exp = preg_replace('/>[\s\r\n\t]+</', '><', $exp);

        $this->assertSame(trim($washed), trim($exp), 'MathML content');
    }

    /**
     * Test external links in src of input/video elements (#5583)
     */
    public function test_src_wash()
    {
        $html = '<input type="image" src="http://TRACKING_URL/">';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertTrue($washer->extlinks);
        $this->assertStringNotContainsString('TRACKING', $washed, 'Src attribute of <input> tag (#5583)');

        $html = '<video src="http://TRACKING_URL/">';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertTrue($washer->extlinks);
        $this->assertStringNotContainsString('TRACKING', $washed, 'Src attribute of <video> tag (#5583)');
    }

    /**
     * Test external links
     */
    public function test_extlinks()
    {
        $html = [
            ['<link href="http://TRACKING_URL/">', true],
            ['<link href="src:abc">', false],
            ['<img src="http://TRACKING_URL/">', true],
            ['<img src="http://127.0.0.1">', true],
            ['<img src="data:image">', false],
            ['<p style="backgr\ound-image: \ur\l(\'http://TRACKING_URL\')"></p>', true],
            ['<p style="background-image: var(--x, url(http://evil.com/1.gif))"></p>', true],
            ['<p style="cursor: var(--x, url(http://evil.com/5.gif), auto)"></p>', true],
            ['<p style="background: var(--a, var(--b, url(http://evil.com/6.gif)))"></p>', true],
            ['<p style="color: red; background-image: var(--x, url(http://evil.com/7.gif)); font-size: 12px"></p>', true],
            ['<p style="background: image(url(http://evil.com/8.gif))"></p>', true],
            ['<p style="background: cross-fade(url(http://evil.com/9a.gif), url(http://evil.com/9b.gif), 50%)"></p>', true],
        ];

        foreach ($html as $item) {
            $washer = new \rcube_washtml();
            $washer->wash($item[0]);

            $this->assertSame($item[1], $washer->extlinks, "Failed on: {$item[0]}");
        }

        foreach ($html as $item) {
            $washer = new \rcube_washtml(['allow_remote' => true]);
            $washer->wash($item[0]);

            $this->assertFalse($washer->extlinks);
        }
    }

    /**
     * Test SVG presentation attributes with CSS values
     */
    public function test_svg_presentation_attributes()
    {
        $svg = '<svg><defs>'
            . '<linearGradient id="grad"><stop offset="0" stop-color="#fff" /></linearGradient>'
            . '<clipPath id="clip"><rect width="10" height="10" /></clipPath>'
            . '<marker id="arrow"><path d="M0 0 L5 5" /></marker>'
            . '</defs>'
            . '<rect width="10" height="10" fill="url(#grad)" stroke="#004400" clip-path="url(#clip)" />'
            . '<path d="M0 0 L10 10" fill="none" stroke="rgb(0, 0, 255)" marker-start="url(#arrow)" marker-end="url(#arrow)" />'
            . '<circle r="5" fill="currentColor" stroke="transparent" />'
            . '</svg>';

        $expected = '<svg><defs>'
            . '<lineargradient id="v1grad"><stop offset="0" stop-color="#fff" /></lineargradient>'
            . '<clippath id="v1clip"><rect width="10" height="10" /></clippath>'
            . '<marker id="v1arrow"><path d="M0 0 L5 5" /></marker>'
            . '</defs>'
            . '<rect width="10" height="10" fill="url(&quot;#v1grad&quot;)" stroke="#004400" clip-path="url(&quot;#v1clip&quot;)" />'
            . '<path d="M0 0 L10 10" fill="none" stroke="rgb(0, 0, 255)" marker-start="url(&quot;#v1arrow&quot;)" marker-end="url(&quot;#v1arrow&quot;)" />'
            . '<circle r="5" fill="currentColor" stroke="transparent" />'
            . '</svg>';

        $washer = new \rcube_washtml(['css_prefix' => 'v1']);
        $washed = $washer->wash($svg);

        $this->assertSame($expected, $washed);
        $this->assertFalse($washer->extlinks);

        // Values that are not valid for the attribute are dropped
        $washed = $washer->wash('<svg><rect fill="red !important" stroke="12px" /></svg>');
        $this->assertSame('<svg><rect x-washed="fill stroke" /></svg>', $washed);
    }

    /**
     * Test remote URLs in SVG presentation attributes
     */
    public function test_svg_presentation_attributes_remote()
    {
        $svg = '<svg><rect fill="url(http://example.test/paint.svg#p)" mask="url(http://example.test/mask.svg#m)" stroke="red" /></svg>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($svg);

        $this->assertSame('<svg><rect stroke="red" x-washed="fill mask" /></svg>', $washed);
        $this->assertTrue($washer->extlinks);

        $washer = new \rcube_washtml(['allow_remote' => true]);
        $washed = $washer->wash($svg);

        $this->assertSame('<svg><rect fill="url(&quot;http://example.test/paint.svg#p&quot;)"'
            . ' mask="url(&quot;http://example.test/mask.svg#m&quot;)" stroke="red" /></svg>', $washed);
        $this->assertFalse($washer->extlinks);
    }

    /**
     * Test SVG animation values for the attributes with CSS values
     */
    public function test_svg_animation_values()
    {
        $svg = '<svg><rect>'
            . '<animate attributeName="fill" values="red;url(#grad);blue" dur="2s" fill="freeze" />'
            . '<set attributeName="stroke" to="#004400" begin="1s" />'
            . '<set attributeName="mask" to="url(http://example.test/mask.svg#m)" />'
            . '</rect></svg>';

        $washer = new \rcube_washtml(['css_prefix' => 'v1']);
        $washed = $washer->wash($svg);

        $this->assertSame('<svg><rect>'
            . '<animate attributeName="fill" values="red;url(&quot;#v1grad&quot;);blue" dur="2s" fill="freeze" />'
            . '<set attributeName="stroke" to="#004400" begin="1s" />'
            . '<set attributeName="mask" x-washed="to" />'
            . '</rect></svg>', $washed);
        $this->assertTrue($washer->extlinks);

        $washer = new \rcube_washtml(['allow_remote' => true]);
        $washed = $washer->wash($svg);

        $this->assertStringContainsString('<set attributeName="mask" to="url(&quot;http://example.test/mask.svg#m&quot;)" />', $washed);
        $this->assertFalse($washer->extlinks);

        // On an animation element 'fill' is not a paint
        $washed = $washer->wash('<svg><animate attributeName="opacity" from="0" to="1" dur="1s" fill="red" /></svg>');
        $this->assertSame('<svg><animate attributeName="opacity" from="0" to="1" dur="1s" x-washed="fill" /></svg>', $washed);
    }

    public function test_textarea_content_escaping()
    {
        $html = '<textarea><p style="x:</textarea><img src=x onerror=alert(1)>">';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertStringNotContainsString('onerror=alert(1)>', $washed);
        $this->assertStringContainsString('&lt;p style=&quot;x:', $washed);
    }

    /**
     * Test css_prefix feature
     */
    public function test_css_prefix()
    {
        $washer = new \rcube_washtml(['css_prefix' => 'test']);

        $html = '<p id="my-id">'
            . '<label for="my-other-id" class="my-class1 my-class2">test</label>'
            . '<a href="#my-id">link</a>'
            . '</p>';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('id="testmy-id"', $washed);
        $this->assertStringContainsString('for="testmy-other-id"', $washed);
        $this->assertStringContainsString('href="#testmy-id"', $washed);
        $this->assertStringContainsString('class="testmy-class1 testmy-class2"', $washed);

        // Make sure the name attribute is prefixed on different elements, too
        $html = '<p><a href="#a">test link</a></p><a name="a">test anchor</a>';
        $washed = $washer->wash($html);
        $this->assertStringContainsString('href="#testa"', $washed);
        $this->assertStringContainsString('name="testa"', $washed);

        $html = '<img src="something" name="animage" />';
        $washed = $washer->wash($html);
        $this->assertStringContainsString('name="testanimage"', $washed);

        $html = '<form action="something"><input name="myform" type="submit" /></form>';
        $washed = $washer->wash($html);
        $this->assertStringContainsString('name="testmyform"', $washed);

        $html = '<meta content="something" name="description"><input name="myform" type="submit" /></form>';
        $washed = $washer->wash($html);
        $this->assertStringNotContainsString('name="description"', $washed);
        $this->assertStringContainsString('input name="testmyform"', $washed);

        $html = '<textarea name="something" />';
        $washed = $washer->wash($html);
        $this->assertStringContainsString('name="testsomething"', $washed);

        $html = '<select name="something" />';
        $washed = $washer->wash($html);
        $this->assertStringContainsString('name="testsomething"', $washed);
    }

    /**
     * Test removing xml tag
     */
    public function test_xml_tag()
    {
        $html = '<p><?xml:namespace prefix = "xsl" /></p>';

        $washer = new \rcube_washtml();
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame($washed, '<p></p>');

        $html = '<?xml encoding="UTF-8"><html><body>HTML</body></html>';

        $washer = new \rcube_washtml();
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame($washed, 'HTML');
    }

    /**
     * Test missing main HTML hierarchy tags (#6713)
     */
    public function test_missing_tags()
    {
        $washer = new \rcube_washtml();

        $html = '<head></head>First line<br />Second line';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('First line', $washed);

        $html = 'First line<br />Second line';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('First line', $washed);

        $html = '<html>First line<br />Second line</html>';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('>First line', $washed);

        $html = '<html><head></head>First line<br />Second line</html>';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('First line', $washed);

        // Not really valid HTML, but because its common in email world
        // and because it works with DOMDocument, we make sure its supported
        $html = 'First line<br /><html><body>Second line';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('First line', $washed);

        $html = 'First line<br /><html>Second line';
        $washed = $washer->wash($html);

        $this->assertStringContainsString('First line', $washed);
    }

    /**
     * Test CDATA cleanup
     */
    public function test_cdata()
    {
        $html = '<p><![CDATA[<script>alert(document.cookie)</script>]]></p>';

        $washer = new \rcube_washtml();
        $washed = $washer->wash($html);

        $this->assertStringNotContainsString('<script>', $washed, 'CDATA content');
    }

    /**
     * Test URI base resolving in HTML messages
     */
    public function test_resolve_base()
    {
        $html = file_get_contents(TESTS_DIR . 'src/htmlbase.txt');
        $html = \rcube_washtml::resolve_base($html);

        $this->assertMatchesRegularExpression('|src="http://alec\.pl/dir/img1\.gif"|', $html, 'URI base resolving [1]');
        $this->assertMatchesRegularExpression('|src="http://alec\.pl/dir/img2\.gif"|', $html, 'URI base resolving [2]');
        $this->assertMatchesRegularExpression('|src="http://alec\.pl/img3\.gif"|', $html, 'URI base resolving [3]');

        // base resolving exceptions
        $this->assertMatchesRegularExpression('|src="cid:theCID"|', $html, 'URI base resolving exception [1]');
        $this->assertMatchesRegularExpression('|src="http://other\.domain\.tld/img3\.gif"|', $html, 'URI base resolving exception [2]');
    }

    /**
     * Test workaround for HTML5 bug (#7356)
     */
    public function test_table_bug7356()
    {
        $html = '
<table id="t1">
  <tr>
    <td>
      <table id="t2">
        <tr>
        <tr>
          <td></td>
        </tr>
        </tr>
      </table>
    </td>
  </tr>
  <tr><td></td></tr>
</table>';

        $expected = '<table id="t1"><tr><td><table id="t2"><tr><td></td></tr></table></td></tr><tr><td></td></tr></table>';

        if (class_exists('Dom\HTMLDocument')) {
            $expected = '<table id="t1"><tbody><tr><td><table id="t2"><tbody><tr></tr><tr><td></td></tr></tbody></table></td></tr><tr><td></td></tr></tbody></table>';
        }

        $washer = new \rcube_washtml();
        $washed = $this->cleanupResult($washer->wash($html));

        $this->assertSame($expected, preg_replace('/>[^<>]+</', '><', $washed));
    }
}
