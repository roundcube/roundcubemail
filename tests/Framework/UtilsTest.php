<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roundcube\Tests\StderrMock;

/**
 * Test class to test rcube_utils class
 */
class UtilsTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        \rcube_css_sanitizer::reset_budget();
    }

    /**
     * Test for rcube_utils::asort()
     */
    public function test_asort()
    {
        ini_set('intl.default_locale', 'pl_PL');

        $array = explode(',', 'b,ą,a,ó,o');
        $expected = [2 => 'a', 1 => 'ą', 0 => 'b', 4 => 'o', 3 => 'ó'];

        \rcube_utils::asort($array);
        $this->assertSame($expected, $array);
    }

    /**
     * Test for rcube_utils::ksort()
     */
    public function test_ksort()
    {
        ini_set('intl.default_locale', 'pl_PL');

        $array = ['b' => 0, 'ą' => 1, 'a' => 2, 'ó' => 3, 'o' => 4];
        $expected = ['a' => 2, 'ą' => 1, 'b' => 0, 'o' => 4, 'ó' => 3];

        \rcube_utils::ksort($array);
        $this->assertSame($expected, $array);
    }

    /**
     * Test for rcube_utils::date_format()
     */
    public function test_date_format()
    {
        date_default_timezone_set('Europe/Berlin');

        $this->assertSame(date('d-M-Y H:i:s O'), \rcube_utils::date_format());
        $this->assertSame(date('Y-m-d H:i:s O'), \rcube_utils::date_format('Y-m-d H:i:s O'));

        $result = \rcube_utils::date_format('H:i:s,u O');
        $regexp = '/^' . preg_quote(date('H:i:s,')) . '(?<!000000)\d{6}' . preg_quote(date(' O')) . '$/';

        $this->assertMatchesRegularExpression($regexp, $result);
    }

    /**
     * Test for rcube_utils::explode()
     */
    public function test_explode()
    {
        $this->assertSame(['test', null], \rcube_utils::explode(':', 'test'));
        $this->assertSame(['test1', 'test2'], \rcube_utils::explode(':', 'test1:test2'));
        $this->assertSame(['', 'test1', 'test2'], \rcube_utils::explode(':', ':test1:test2'));
    }

    /**
     * Test https_check()
     */
    public function test_https_check()
    {
        $config = \rcube::get_instance()->config;
        $config->set('proxy_whitelist', ['127.0.0.1']);

        $_SERVER['HTTP_HOST'] = '';
        $_SERVER['SERVER_PORT'] = '';
        $_SERVER['REMOTE_ADDR'] = '';
        $_SERVER['HTTP_X_FORWARDED_PORT'] = '';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = '';
        $_SERVER['HTTPS'] = '';

        $config->set('use_https', true);

        $this->assertTrue(\rcube_utils::https_check());
        $this->assertFalse(\rcube_utils::https_check(null, false));

        $config->set('use_https', false);

        $this->assertFalse(\rcube_utils::https_check());

        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        $this->assertFalse(\rcube_utils::https_check());

        $_SERVER['HTTP_X_FORWARDED_PORT'] = 443;

        $this->assertFalse(\rcube_utils::https_check());

        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_PORT'] = '';

        $this->assertTrue(\rcube_utils::https_check());

        $_SERVER['HTTP_X_FORWARDED_PROTO'] = '';
        $_SERVER['HTTP_X_FORWARDED_PORT'] = 443;

        $this->assertFalse(\rcube_utils::https_check());
        $this->assertTrue(\rcube_utils::https_check(443));

        $_SERVER['HTTP_X_FORWARDED_PROTO'] = '';
        $_SERVER['HTTP_X_FORWARDED_PORT'] = '';
        $_SERVER['SERVER_PORT'] = 443;

        $this->assertFalse(\rcube_utils::https_check());
        $this->assertTrue(\rcube_utils::https_check(443));
    }

    /**
     * Test proxy_whitelist with CIDR ranges
     */
    public function test_proxy_whitelist_cidr()
    {
        $config = \rcube::get_instance()->config;

        // IPv4 CIDR: address inside the range is trusted
        $config->set('proxy_whitelist', ['10.0.0.0/8']);
        $_SERVER['REMOTE_ADDR'] = '10.1.2.3';
        $this->assertTrue(\rcube_utils::check_proxy_whitelist_ip());

        // IPv4 CIDR: address outside the range is not trusted
        $_SERVER['REMOTE_ADDR'] = '172.16.0.1';
        $this->assertFalse(\rcube_utils::check_proxy_whitelist_ip());

        // IPv6 CIDR: address inside the range is trusted
        $config->set('proxy_whitelist', ['fc00::/7']);
        $_SERVER['REMOTE_ADDR'] = 'fc00::1';
        $this->assertTrue(\rcube_utils::check_proxy_whitelist_ip());

        // IPv6 CIDR: address outside the range is not trusted
        $_SERVER['REMOTE_ADDR'] = '2001:db8::1';
        $this->assertFalse(\rcube_utils::check_proxy_whitelist_ip());

        // Exact IP still works (backwards compatibility)
        $config->set('proxy_whitelist', ['127.0.0.1']);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->assertTrue(\rcube_utils::check_proxy_whitelist_ip());

        // Exact IP does not match a different address
        $_SERVER['REMOTE_ADDR'] = '127.0.0.2';
        $this->assertFalse(\rcube_utils::check_proxy_whitelist_ip());

        // X-Forwarded-For is resolved when REMOTE_ADDR matches a CIDR range
        $config->set('proxy_whitelist', ['192.168.0.0/16']);
        $_SERVER['REMOTE_ADDR'] = '192.168.1.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.5, 192.168.1.1';
        $_SERVER['HTTP_X_REAL_IP'] = '';
        $this->assertSame('203.0.113.5', \rcube_utils::remote_addr());

        $config->set('proxy_whitelist', []);
        unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP']);
    }

    /**
     * @dataProvider provide_valid_email_cases
     */
    #[DataProvider('provide_valid_email_cases')]
    public function test_valid_email($email, $title)
    {
        $this->assertTrue(\rcube_utils::check_email($email, false), $title);
    }

    /**
     * Valid email addresses for test_valid_email()
     */
    public static function provide_valid_email_cases(): iterable
    {
        return [
            ['email@domain.com', 'Valid email'],
            ['firstname.lastname@domain.com', 'Email contains dot in the address field'],
            ['email@subdomain.domain.com', 'Email contains dot with subdomain'],
            ['firstname+lastname@domain.com', 'Plus sign is considered valid character'],
            ['email@[123.123.123.123]', 'Square bracket around IP address'],
            ['email@[IPv6:::1]', 'Square bracket around IPv6 address (1)'],
            ['email@[IPv6:::1.2.3.4]', 'Square bracket around IPv6 address (2)'],
            ['email@[IPv6:2001:2d12:c4fe:5afe::1]', 'Square bracket around IPv6 address (3)'],
            ['"email"@domain.com', 'Quotes around email is considered valid'],
            ['1234567890@domain.com', 'Digits in address are valid'],
            ['email@domain-one.com', 'Dash in domain name is valid'],
            ['_______@domain.com', 'Underscore in the address field is valid'],
            ['email@domain.name', '.name is valid Top Level Domain name'],
            ['email@domain.co.jp', 'Dot in Top Level Domain name also considered valid (use co.jp as example here)'],
            ['firstname-lastname@domain.com', 'Dash in address field is valid'],
            ['test@xn--e1aaa0cbbbcacac.xn--p1ai', 'IDNA domain'],
            ['あいうえお@domain.com', 'Unicode char as address'],
            ['test@domain.2legit2quit', 'Extended TLD'],
        ];
    }

    /**
     * @dataProvider provide_invalid_email_cases
     */
    #[DataProvider('provide_invalid_email_cases')]
    public function test_invalid_email($email, $title)
    {
        $this->assertFalse(\rcube_utils::check_email($email, false), $title);
    }

    /**
     * Invalid email addresses for test_invalid_email()
     */
    public static function provide_invalid_email_cases(): iterable
    {
        return [
            ['plainaddress', 'Missing @ sign and domain'],
            ['#@%^%#$@#$@#.com', 'Garbage'],
            ['@domain.com', 'Missing username'],
            ['Joe Smith <email@domain.com>', 'Encoded html within email is invalid'],
            ['email.domain.com', 'Missing @'],
            ['email@domain@domain.com', 'Two @ sign'],
            ['.email@domain.com', 'Leading dot in address is not allowed'],
            ['email.@domain.com', 'Trailing dot in address is not allowed'],
            ['email..email@domain.com', 'Multiple dots'],
            ['email@domain.com (Joe Smith)', 'Text followed email is not allowed'],
            ['email@domain', 'Missing top level domain (.com/.net/.org/etc)'],
            ['email@-domain.com', 'Leading dash in front of domain is invalid'],
            // ['email@domain.web', '.web is not a valid top level domain'],
            ['email@123.123.123.123', 'IP address without brackets'],
            ['email@2001:2d12:c4fe:5afe::1', 'IPv6 address without brackets'],
            ['email@IPv6:2001:2d12:c4fe:5afe::1', 'IPv6 address without brackets (2)'],
            ['email@[111.222.333.44444]', 'Invalid IP format'],
            ['email@[111.222.255.257]', 'Invalid IP format (2)'],
            ['email@[.222.255.257]', 'Invalid IP format (3)'],
            ['email@[::1]', 'Invalid IPv6 format (1)'],
            ['email@[IPv6:2001:23x2:1]', 'Invalid IPv6 format (2)'],
            ['email@[IPv6:1111:2222:33333::4444:5555]', 'Invalid IPv6 format (3)'],
            ['email@[IPv6:1111::3333::4444:5555]', 'Invalid IPv6 format (4)'],
            ['email@domain..com', 'Multiple dot in the domain portion is invalid'],
        ];
    }

    /**
     * @dataProvider provide_valid_ip_cases
     */
    #[DataProvider('provide_valid_ip_cases')]
    public function test_valid_ip($ip)
    {
        $this->assertTrue(\rcube_utils::check_ip($ip));
    }

    /**
     * Valid IP addresses for test_valid_ip()
     */
    public static function provide_valid_ip_cases(): iterable
    {
        return [
            ['0.0.0.0'],
            ['123.123.123.123'],
            ['::'],
            ['::1'],
            ['::1.2.3.4'],
            ['2001:2d12:c4fe:5afe::1'],
            ['2001::'],
            ['2001::1'],
        ];
    }

    /**
     * @dataProvider provide_invalid_ip_cases
     */
    #[DataProvider('provide_invalid_ip_cases')]
    public function test_invalid_ip($ip)
    {
        $this->assertFalse(\rcube_utils::check_ip($ip));
    }

    /**
     * Invalid IP addresses for test_invalid_ip()
     */
    public static function provide_invalid_ip_cases(): iterable
    {
        return [
            [''],
            [0],
            ['123.123.123.1234'],
            ['1.1.1.1.1'],
            ['::1.2.3.260'],
            ['::1.0'],
            [':::1'],
            ['2001:::1'],
            ['2001::c4fe:5afe::1'],
            [':c4fe:5afe:1'],
        ];
    }

    /**
     * Test for rep_specialchars_output
     *
     * @dataProvider provide_rep_specialchars_output_cases
     */
    #[DataProvider('provide_rep_specialchars_output_cases')]
    public function test_rep_specialchars_output($type, $mode, $str, $res)
    {
        $result = \rcube_utils::rep_specialchars_output(
            $str, $type ?: 'html', $mode ?: 'strict');

        $this->assertSame($result, $res);
    }

    /**
     * Data for test_rep_specialchars_output()
     */
    public static function provide_rep_specialchars_output_cases(): iterable
    {
        return [
            ['', '', 'abc', 'abc'],
            ['', '', '?', '?'],
            ['', '', '"', '&quot;'],
            ['', '', '<', '&lt;'],
            ['', '', '>', '&gt;'],
            ['', '', '&', '&amp;'],
            ['', '', '&amp;', '&amp;amp;'],
            ['', '', '<a>', '&lt;a&gt;'],
            ['', 'remove', '<a>', ''],
        ];
    }

    /**
     * rcube_utils::mod_css_styles()
     */
    public function test_mod_css_styles()
    {
        $css = file_get_contents(TESTS_DIR . 'src/valid.css');
        $mod = \rcube_utils::mod_css_styles($css, 'rcmbody');

        $this->assertMatchesRegularExpression('/#rcmbody\s+\{/', $mod, 'Replace body style definition');
        $this->assertMatchesRegularExpression('/#rcmbody h1\s\{/', $mod, 'Prefix tag styles (single)');
        $this->assertMatchesRegularExpression('/#rcmbody h1, #rcmbody h2, #rcmbody h3, #rcmbody textarea\s+\{/', $mod, 'Prefix tag styles (multiple)');
        $this->assertMatchesRegularExpression('/#rcmbody \.noscript\s+\{/', $mod, 'Prefix class styles');

        $css = file_get_contents(TESTS_DIR . 'src/media.css');
        $mod = \rcube_utils::mod_css_styles($css, 'rcmbody');

        $this->assertStringContainsString('#rcmbody table[class=w600]', $mod, 'Replace styles nested in @media block');
        $this->assertStringContainsString('#rcmbody { width: 600px', $mod, 'Replace body selector nested in @media block');
        $this->assertStringContainsString('#rcmbody { min-width: 474px', $mod, 'Replace body selector nested in @media block (#5811)');
    }

    /**
     * rcube_utils::mod_css_styles()
     */
    public function test_mod_css_styles_xss()
    {
        $mod = \rcube_utils::mod_css_styles('font-size: 1em;', 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("@import url('http://localhost/somestuff/css/master.css');", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("@\\69mport url('http://localhost/somestuff/css/master.css');", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("@\\5C 69mport url('http://localhost/somestuff/css/master.css'); a { color: red; }", '');
        $this->assertSame('a { color: red; }', $mod);

        $mod = \rcube_utils::mod_css_styles("body.main2cols { background-image: url('../images/leftcol.png'); }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles('p { left:expression(document.body.offsetWidth-20); }', 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles('p { left:exp/*  */ression( alert(&#039;xss3&#039;) ); }', 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("p { background:\\0075\\0072\\00006c('//evil.com/test'); }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("p { background: \\75 \\72 \\6C ('/images/img.png'); }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("p { background: u\\r\\l('/images/img2.png'); }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("p { background: url('//żą.ść?data:image&leak') }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles("p { background: url('//data:image&leak'); }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles('p { background-image: var(--x, url(http://evil.com/1.gif)) }', 'rcmbody');
        $this->assertSame('', $mod);
        $mod = \rcube_utils::mod_css_styles('p { background-image: var(--x, url(http://evil.com/1.gif)) }', 'rcmbody', true);
        $this->assertSame('', $mod);

        // Note: This looks to me like a bug in browsers, for now we don't allow image-set at all
        $mod = \rcube_utils::mod_css_styles("p { background: image-set('//evil.com/img.png' 1x); }", 'rcmbody');
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles('p { background: none !important; }', 'rcmbody');
        $this->assertSame('#rcmbody p { background: none !important; }', $mod);

        // position: fixed (#5264)
        $mod = \rcube_utils::mod_css_styles('.test { position: fixed; }', 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; }', $mod, 'Replace position:fixed with position:absolute (0)');
        $mod = \rcube_utils::mod_css_styles(".test { position:\nfixed; }", 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; }', $mod, 'Replace position:fixed with position:absolute (1)');
        $mod = \rcube_utils::mod_css_styles('.test { position:/**/fixed; }', 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; }', $mod, 'Replace position:fixed with position:absolute (2)');

        // position: fixed (#6898)
        $mod = \rcube_utils::mod_css_styles('.test { position : fixed; top: 0; }', 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; top: 0; }', $mod, 'Replace position:fixed with position:absolute (3)');
        $mod = \rcube_utils::mod_css_styles('.test { position/**/: fixed; top: 0; }', 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; top: 0; }', $mod, 'Replace position:fixed with position:absolute (4)');
        $mod = \rcube_utils::mod_css_styles(".test { position\n: fixed; top: 0; }", 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; top: 0; }', $mod, 'Replace position:fixed with position:absolute (5)');

        // missing closing brace
        $mod = \rcube_utils::mod_css_styles('.test { position: fixed; top: 0;', 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; top: 0; }', $mod, 'Replace position:fixed with position:absolute (6)');

        $mod = \rcube_utils::mod_css_styles('.test { position: fixed !important; }', 'rcmbody');
        $this->assertSame('#rcmbody .test { position: absolute; }', $mod, 'Replace position:fixed with position:absolute (7)');

        // allow data URIs with images (#5580)
        $mod = \rcube_utils::mod_css_styles('body { background-image: url(data:image/png;base64,123); }', 'rcmbody');
        $this->assertStringContainsString('#rcmbody { background-image: url("data:image/png;base64,123");', $mod, 'Data URIs in url() allowed [1]');
        $mod = \rcube_utils::mod_css_styles('body { background-image: url(data:image/png;base64,123); }', 'rcmbody', true);
        $this->assertStringContainsString('#rcmbody { background-image: url("data:image/png;base64,123");', $mod, 'Data URIs in url() allowed [2]');

        // Allow strict url()
        $mod = \rcube_utils::mod_css_styles('body { background-image: url(http://example.com); }', 'rcmbody', true);
        $this->assertStringContainsString('#rcmbody { background-image: url("http://example.com");', $mod, 'Strict URIs in url() allowed with $allow_remote=true');

        // XSS issue, HTML in 'content' property, "<" and ">" are written as CSS escapes
        $style = "body { content: '</style><img src onerror=\"alert(\\'hello\\');\">'; color: red; }";
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('#rcmbody { content: "\3c /style\3e \3c img src onerror=\"alert(\'hello\');\"\3e "; color: red; }', $mod);

        $style = "body { content: '< page: ;/style>< page: ;img src onerror=\"alert(\\'hello\\');\">'; color: red; }";
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('#rcmbody { content: "\3c  page: ;/style\3e \3c  page: ;img src onerror=\"alert(\'hello\');\"\3e "; color: red; }', $mod);

        // Removing page: property
        $style = 'body { page: test; color: red }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('#rcmbody { color: red; }', $mod);

        $style = 'body { background:url(alert(&#039;URL!&#039;)); }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('', $mod);

        // CSS comments and nesting
        $mod = \rcube_utils::mod_css_styles('/* b { content: "*/* {background-color: silver;}', 'rcmbody', true);
        $this->assertSame('#rcmbody * { background-color: silver; }', $mod);
        $mod = \rcube_utils::mod_css_styles('//* test */* {background-color: silver;}', 'rcmbody', true);
        $this->assertSame('', $mod);

        $mod = \rcube_utils::mod_css_styles('-->* { color:red; }-->p { color: blue; }', 'rcmbody', true);
        $this->assertSame('#rcmbody * { color: red; } #rcmbody p { color: blue; }', $mod);

        // CSS at-rules
        $style = '@layer a; div { display: none; }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('#rcmbody div { display: none; }', $mod);
        $style = '@layer a, b; div { display: none; }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('#rcmbody div { display: none; }', $mod);
        $style = '@layer a { div { display: none; } }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('', $mod);
        $style = '@media screen { @layer a; div { display: none; } }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('@media screen { #rcmbody div { display: none; } }', $mod);
        $style = '::before { color: red; }';
        $mod = \rcube_utils::mod_css_styles($style, 'rcmbody', true);
        $this->assertSame('#rcmbody ::before { color: red; }', $mod);
    }

    /**
     * rcube_utils::mod_css_styles()'s prefix argument handling
     */
    public function test_mod_css_styles_prefix()
    {
        $css = '
            .one { font-size: 10pt; }
            .three.four { font-weight: bold; }
            #id1 { color: red; }
            #id2.class:focus { color: white; }
            .five:not(.test) { background: transparent; }
            div .six { position: absolute; }
            p > i { font-size: 120%; }
            div#some { color: yellow; }
            @media screen and (max-width: 699px) and (min-width: 520px) {
                li a.button { padding-left: 30px; }
            }
            :root * { color: red; }
            :root > * { top: 0; }
        ';
        $mod = \rcube_utils::mod_css_styles($css, 'rc', true, 'test');

        $this->assertStringContainsString('#rc .testone', $mod);
        $this->assertStringContainsString('#rc .testthree.testfour', $mod);
        $this->assertStringContainsString('#rc #testid1', $mod);
        $this->assertStringContainsString('#rc #testid2.testclass:focus', $mod);
        $this->assertStringContainsString('#rc .testfive:not(.testtest)', $mod);
        $this->assertStringContainsString('#rc div .testsix', $mod);
        $this->assertStringContainsString('#rc p > i ', $mod);
        $this->assertStringContainsString('#rc div#testsome', $mod);
        $this->assertStringContainsString('#rc li a.testbutton', $mod);
        $this->assertStringNotContainsString(':root', $mod);
        $this->assertStringContainsString('#rc * ', $mod);
        $this->assertStringContainsString('#rc > * ', $mod);
    }

    public function test_xss_entity_decode()
    {
        // @phpstan-ignore-next-line
        $mod = \rcube_utils::xss_entity_decode('&lt;img/src=x onerror=alert(1)// </b>');
        $this->assertStringNotContainsString('<img', $mod, 'Strip (encoded) tags from style node');

        // @phpstan-ignore-next-line
        $mod = \rcube_utils::xss_entity_decode('#foo:after{content:"\003Cimg/src=x onerror=alert(2)>";}');
        $this->assertStringNotContainsString('<img', $mod, 'Strip (encoded) tags from content property');

        // @phpstan-ignore-next-line
        $mod = \rcube_utils::xss_entity_decode("background: u\\r\\00006c('/images/img.png')");
        $this->assertStringContainsString('url(', $mod, 'Escape sequences resolving');

        // #5747
        // @phpstan-ignore-next-line
        $mod = \rcube_utils::xss_entity_decode('<!-- #foo { content:css; } -->');
        $this->assertStringContainsString('#foo', $mod, 'Strip HTML comments from content, but not the content');
    }

    /**
     * rcube_utils::sanitize_css_block(), deprecated
     */
    public function test_sanitize_css_block()
    {
        // @phpstan-ignore-next-line
        $this->assertSame('color: red;', \rcube_utils::sanitize_css_block('color: red; background: url(a.png)'));
    }

    /**
     * Test parse_css_block()
     *
     * @dataProvider provide_parse_css_block_cases
     */
    #[DataProvider('provide_parse_css_block_cases')]
    public function test_parse_css_block($input, $output)
    {
        $this->assertSame($output, \rcube_utils::parse_css_block($input));
    }

    /**
     * Test-Cases for parse_css_block() test
     */
    public static function provide_parse_css_block_cases(): iterable
    {
        return [
            [
                'test:test2',
                [['test', 'test2']],
            ],
            [
                'Test :teSt2 ;',
                [['test', 'teSt2']],
            ],
            [
                'test : test2 test3;',
                [['test', 'test2 test3']],
            ],
            [
                '/* : */ test : val /* ; */ ;',
                [['test', 'val']],
            ],
            [
                '/* test : val */ ;',
                [],
            ],
            [
                'test :"test1\"test2" ;',
                [['test', '"test1\"test2"']],
            ],
            [
                "test : 'test5 \\'test6';",
                [['test', "'test5 \\'test6'"]],
            ],
            [
                "test: test8\ntest6;",
                [['test', 'test8 test6']],
            ],
            [
                "PRop: val1; prop-two: 'val2: '",
                [['prop', 'val1'], ['prop-two', "'val2: '"]],
            ],
            [
                'prop: val1; prop-two :',
                [['prop', 'val1']],
            ],
            [
                'prop: val1; prop-two :;',
                [['prop', 'val1']],
            ],
            [
                'background: url(data:image/png;base64,test)',
                [['background', 'url(data:image/png;base64,test)']],
            ],
            [
                "background:url('data:image/png;base64,test')",
                [['background', "url('data:image/png;base64,test')"]],
            ],
            [
                'background: url("data:image/png;base64,test")',
                [['background', 'url("data:image/png;base64,test")']],
            ],
            [
                'font-family:"新細明體","serif";color:red',
                [['font-family', '"新細明體","serif"'], ['color', 'red']],
            ],
            [
                'text-align: center; ;      background-color: #C83232; color: #ffffff; ;  display: inline-block;',
                [['text-align', 'center'], ['background-color', '#C83232'], ['color', '#ffffff'], ['display', 'inline-block']],
            ],
        ];
    }

    /**
     * Check rcube_utils::explode_quoted_string()
     */
    public function test_explode_quoted_string()
    {
        $data = [
            '"a,b"' => ['"a,b"'],
            '"a,b","c,d"' => ['"a,b"', '"c,d"'],
            '"a,\"b",d' => ['"a,\"b"', 'd'],
            'a,' => ['a', ''],
            '"a,' => ['"a,'],
            '"a,\\' => ['"a,\\'],
        ];

        foreach ($data as $text => $res) {
            $result = \rcube_utils::explode_quoted_string(',', $text);
            $this->assertSame($res, $result);
        }
    }

    /**
     * Check rcube_utils::explode_quoted_string() compat. with explode()
     */
    public function test_explode_quoted_string_compat()
    {
        $data = ['', 'a,b,c', 'a', ',', ',a'];

        foreach ($data as $text) {
            $result = \rcube_utils::explode_quoted_string(',', $text);
            $this->assertSame(explode(',', $text), $result);
        }
    }

    /**
     * Check rcube_utils::explode_quoted_string() with multibyte delimiter
     */
    public function test_explode_quoted_string_multibyte_delimiter()
    {
        $data = [
            "a\nb" => ['a', 'b'],
            "a\r\nb" => ['a', 'b'],
            "a\r\n\nb" => ['a', 'b'],
            "\"a\n\\\"\n\"\nb" => ["\"a\n\\\"\n\"", 'b'],
        ];

        foreach ($data as $text => $res) {
            $result = \rcube_utils::explode_quoted_string('[\n\r]+', $text);
            $this->assertSame($res, $result);
        }
    }

    /**
     * rcube_utils::get_boolean()
     */
    public function test_get_boolean()
    {
        $input = [
            false, 'false', '0', 'no', 'off', 'nein', 'FALSE', '', null,
        ];

        foreach ($input as $idx => $value) {
            $this->assertFalse(\rcube_utils::get_boolean($value), "Invalid result for {$idx} test item");
        }

        $input = [
            true, 'true', '1', 1, 'yes', 'anything', 1000,
        ];

        foreach ($input as $idx => $value) {
            $this->assertTrue(\rcube_utils::get_boolean($value), "Invalid result for {$idx} test item");
        }
    }

    /**
     * rcube_utils::get_input_string()
     */
    public function test_get_input_string()
    {
        $_GET = [];
        $this->assertSame('', \rcube_utils::get_input_string('test', \rcube_utils::INPUT_GET));

        $_GET = ['test' => 'val'];
        $this->assertSame('val', \rcube_utils::get_input_string('test', \rcube_utils::INPUT_GET));

        $_GET = ['test' => ['val1', 'val2']];
        $this->assertSame('', \rcube_utils::get_input_string('test', \rcube_utils::INPUT_GET));
    }

    /**
     * rcube_utils::is_simple_string()
     */
    public function test_is_simple_string()
    {
        $this->assertTrue(\rcube_utils::is_simple_string('some-thing.123_'));
        $this->assertTrue(\rcube_utils::is_simple_string('AAAA.BBBB-cccc_ddd'));
        $this->assertFalse(\rcube_utils::is_simple_string("test\n"));
        $this->assertFalse(\rcube_utils::is_simple_string(''));
        $this->assertFalse(\rcube_utils::is_simple_string(' '));
        $this->assertFalse(\rcube_utils::is_simple_string('some–thing'));
        $this->assertFalse(\rcube_utils::is_simple_string('some=thing'));
        $this->assertFalse(\rcube_utils::is_simple_string('some thing'));
        $this->assertFalse(\rcube_utils::is_simple_string('some!thing'));
        $this->assertFalse(\rcube_utils::is_simple_string('%20'));
        $this->assertFalse(\rcube_utils::is_simple_string('\0000'));
        $this->assertFalse(\rcube_utils::is_simple_string(1));
        $this->assertFalse(\rcube_utils::is_simple_string(new \stdClass()));
        $this->assertFalse(\rcube_utils::is_simple_string(null));
    }

    /**
     * rcube:utils::file2class()
     */
    public function test_file2class()
    {
        $test = [
            ['', '', 'unknown'],
            ['text', 'text', 'text'],
            ['image/png', 'image.png', 'image png'],
        ];

        foreach ($test as $v) {
            $result = \rcube_utils::file2class($v[0], $v[1]);
            $this->assertSame($v[2], $result);
        }
    }

    /**
     * Test is_local_url()
     *
     * @dataProvider provide_is_local_url_cases
     */
    #[DataProvider('provide_is_local_url_cases')]
    public function test_is_local_url($input, $output)
    {
        $this->assertSame($output, \rcube_utils::is_local_url($input));
    }

    /**
     * Test-Cases for is_local_url() test
     */
    public static function provide_is_local_url_cases(): iterable
    {
        return [
            // Local hosts
            ['https://127.0.0.1', true],
            ['https://10.1.1.1', true],
            ['https://172.16.0.1', true],
            ['https://192.168.0.100', true],
            ['https://169.254.0.200', true],
            ['http://[fc00::1]', true],
            ['ftp://[::1]:8080', true],
            ['//127.0.0.1', true],
            ['http://localhost', true],
            ['http://localhost.localdomain', true],
            ['http://localhost.:8080/', true],
            ['http://2130706433:8080', true],
            ['http://0x7f000001:8080', true],
            ['http://0177.0.0.1:8080', true],
            ['http://127.1:8080', true],
            ['http://0.0.0.0:8080', true],
            ['http://[::ffff:127.0.0.1]:8080', true],
            ['http://127.0.0.1.nip.io', true],
            ['http://fc00--1.nip.io', true],
            ['http://--1.nip.io', true],
            ['http://127-0-0-1.nip.io', true],
            ['http://127-0-0-1.nip.io.', true],
            ['http://7F000001.nip.io/', true],
            ['http://127.0.0.1.2.nip.io', true], // 127.0.0.1
            ['http://0.0.0.0.0.ffff.7f00.1.backname.io', true],
            ['http://x.127.0.0.1.nip.io', true],
            ['http://x.0a000001.nip.io/', true],
            ['http://x.c0a80101.nip.io/', true],
            ['http://x.a9fea9fe.nip.io/', true],
            ['http://x.0-0-0-0-0-0-0-0-1.sslip.io/', true],
            ['http://0-0-0-0-0-0-0-0-1.sslip.io/', true],
            ['http://metadata.google.internal', true],
            ['http://127.0.0.1.sslip.io/', true],
            ['http://[0:0:0:0:0:ffff:127.0.0.1]/', true],
            ['http://0/', true],
            ['http://100.64.0.1', true],
            ['http://[fe80::1]', true],
            ['http://[::ffff:7f00:1]/', true],
            ['http://[0:0:0:0:0:ffff:7f00:1]/', true],
            ['http://[::ffff:a9fe:a9fe]/', true],
            ['http://[::]/', true],
            ['http://[64:ff9b::]/', true],
            ['http://[64:ff9b:1::]/', true],
            ['http://[64:ff9b::a9fe:a9fe]/', true],
            ['http://[64:ff9b::7f00:1]/', true],
            ['http://[2002:a9fe:a9fe::]/', true],
            ['http://[2002:7f00:1::]/', true],
            // Non-local hosts
            ['http://[2001:470::76:0:0:0:2]', false],
            ['http://domain.tld', false],
            ['http://20.0.0.1.nip.io', false],
            ['http://20.0.0.1.nip.io.', false],
            ['http://www-20-0-0-1.nip.io', false],
            ['http://40b01609.nip.io/', false],
        ];
    }

    /**
     * rcube:utils::strtotime()
     */
    public function test_strtotime()
    {
        // Make sure this does not depend on the system timezone being UTC
        date_default_timezone_set('Europe/Warsaw');

        $test = [
            '1' => 1,
            '' => 0,
            'abc-555' => 0,
            '2013-04-22' => 1366588800,
            '2013/04/22' => 1366588800,
            '2013.04.22' => 1366588800,
            '22-04-2013' => 1366588800,
            '22/04/2013' => 1366588800,
            '22.04.2013' => 1366588800,
            '22.4.2013' => 1366588800,
            '20130422' => 1366588800,
            '2013/06/21 12:00:00 UTC' => 1371816000,
            '2013/06/21 12:00:00 Europe/Berlin' => 1371808800,
            '17-Jul-1996 02:44:25 -0700' => 837596665, // RFC-3501
            'Wed, 02 Oct 2002 08:00:00 -0700' => 1033570800, // RFC-822
        ];

        foreach ($test as $datetime => $ts) {
            $result = \rcube_utils::strtotime($datetime);
            $this->assertSame($ts, $result, "Error parsing date: {$datetime}");
        }
    }

    /**
     * rcube:utils::anytodatetime()
     */
    public function test_anytodatetime()
    {
        $test = [
            '2013-04-22' => '2013-04-22',
            '2013/04/22' => '2013-04-22',
            '2013.04.22' => '2013-04-22',
            '22-04-2013' => '2013-04-22',
            '22/04/2013' => '2013-04-22',
            '22.04.2013' => '2013-04-22',
            '04/22/2013' => '2013-04-22',
            '22.4.2013' => '2013-04-22',
            '20130422' => '2013-04-22',
            '1900-10-10' => '1900-10-10',
            '01-01-1900' => '1900-01-01',
            '01/30/1960' => '1960-01-30',
            '1960.12.11 01:02:00' => '1960-12-11',
        ];

        foreach ($test as $datetime => $ts) {
            $result = \rcube_utils::anytodatetime($datetime);
            $this->assertSame($ts, $result ? $result->format('Y-m-d') : false, "Error parsing date: {$datetime}");
        }

        $test = [
            '12/11/2013 01:02:00' => '2013-11-12 01:02:00',
            '1960.12.11 01:02:00' => '1960-12-11 01:02:00',
        ];

        foreach ($test as $datetime => $ts) {
            $result = \rcube_utils::anytodatetime($datetime);
            $this->assertSame($ts, $result ? $result->format('Y-m-d H:i:s') : false, "Error parsing date: {$datetime}");
        }

        $test = [
            'Sun, 4 Mar 2018 03:32:08 +0300 (MSK)' => '2018-03-04 03:32:08 +0300',
        ];

        foreach ($test as $datetime => $ts) {
            $result = \rcube_utils::anytodatetime($datetime);
            $this->assertSame($ts, $result ? $result->format('Y-m-d H:i:s O') : false, "Error parsing date: {$datetime}");
        }
    }

    /**
     * rcube:utils::anytodatetime()
     */
    public function test_anytodatetime_timezone()
    {
        date_default_timezone_set('America/New_York');

        $tz = new \DateTimeZone('Europe/Helsinki');
        $test = [
            'Jan 1st 2014 +0800' => '2014-01-01 00:00 +08:00',
            'Jan 1st 14 45:42' => '2013-12-31 22:00 +00:00', // force fallback to rcube_utils::strtotime()
            'Jan 1st 2014 UK' => '2013-12-31 22:00 +00:00',
            '2026-05-12 13:14:15.000000 Europe/Warsaw' => '2026-05-12 13:14 Europe/Warsaw',
            '1520587800' => '2018-03-09 09:30 +00:00', // unix timestamp conversion
            'Invalid date' => false,
        ];

        foreach ($test as $datetime => $expected) {
            $result = \rcube_utils::anytodatetime($datetime, $tz);
            $this->assertSame($expected, $result ? $result->format('Y-m-d H:i e') : false, "Error parsing date: {$datetime}");
        }
    }

    /**
     * rcube:utils::format_datestr()
     */
    public function test_format_datestr()
    {
        $test = [
            ['abc-555', 'abc', 'abc-555'],
            ['2013-04-22', 'Y-m-d', '2013-04-22'],
            ['22/04/2013', 'd/m/Y', '2013-04-22'],
            ['4.22.2013', 'm.d.Y', '2013-04-22'],
        ];

        foreach ($test as $data) {
            $result = \rcube_utils::format_datestr($data[0], $data[1]);
            $this->assertSame($data[2], $result, 'Error formatting date: ' . $data[0]);
        }
    }

    /**
     * rcube:utils::tokenize_string()
     */
    public function test_tokenize_string()
    {
        $test = [
            '' => [],
            'abc d' => ['abc'],
            'abc de' => ['abc', 'de'],
            'äàé;êöü-xyz' => ['äàé', 'êöü', 'xyz'],
            '日期格式' => ['日期格式'],
        ];

        foreach ($test as $input => $output) {
            $result = \rcube_utils::tokenize_string($input);
            $this->assertSame($output, $result);
        }
    }

    /**
     * rcube:utils::normalize_string()
     */
    public function test_normalize_string()
    {
        $test = [
            '' => '',
            'abc def' => 'abc def',
            'ÇçäâàåæéêëèïîìÅÉöôòüûùÿøØáíóúñÑÁÂÀãÃÊËÈÍÎÏÓÔõÕÚÛÙýÝ' => 'ccaaaaaeeeeiiiaeooouuuyooaiounnaaaaaeeeiiioooouuuyy',
            'ąáâäćçčéęëěíîłľĺńňóôöŕřśšşťţůúűüźžżýĄŚŻŹĆ' => 'aaaaccceeeeiilllnnooorrsssttuuuuzzzyaszzc',
            'ßs' => 'sss',
            'Xae' => 'xa',
            'Xoe' => 'xo',
            'Xue' => 'xu',
            '项目' => '项目',
            'ß' => '',
            '日' => '',
        ];

        foreach ($test as $input => $output) {
            $result = \rcube_utils::normalize_string($input);
            $this->assertSame($output, $result, "Error normalizing '{$input}'");
        }
    }

    /**
     * rcube_utils::words_match()
     */
    public function test_words_match()
    {
        $bin = base64_decode('R0lGODlhDwAPAIAAAMDAwAAAACH5BAEAAAAALAAAAAAPAA8AQAINhI+py+0Po5y02otnAQA7', false);
        $test = [
            ['', 'test', false],
            ['test', 'test', true],
            ['test', 'none', false],
            ['test', 'test xyz', false],
            ['test xyz', 'test xyz', true],
            ['this is test', 'test', true],
            // try some binary content
            ['this is test ' . $bin, 'test', true],
            ['this is test ' . $bin, 'none', false],
        ];

        foreach ($test as $idx => $params) {
            $result = \rcube_utils::words_match($params[0], $params[1]);
            $this->assertSame($params[2], $result, "words_match() at index {$idx}");
        }
    }

    /**
     * rcube:utils::is_absolute_path()
     */
    public function test_is_absolute_path()
    {
        if (strtoupper(substr(\PHP_OS, 0, 3)) == 'WIN') {
            $test = [
                '' => false,
                'C:\\' => true,
                'some/path' => false,
            ];
        } else {
            $test = [
                '' => false,
                '/path' => true,
                'some/path' => false,
            ];
        }

        foreach ($test as $input => $output) {
            $result = \rcube_utils::is_absolute_path($input);
            $this->assertSame($output, $result);
        }
    }

    /**
     * rcube:utils::random_bytes()
     */
    public function test_random_bytes()
    {
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{15}$/', \rcube_utils::random_bytes(15));
        $this->assertSame(15, strlen(\rcube_utils::random_bytes(15, true)));
        $this->assertSame(1, strlen(\rcube_utils::random_bytes(1)));
        $this->assertSame(0, strlen(\rcube_utils::random_bytes(0)));
        $this->assertSame(0, strlen(\rcube_utils::random_bytes(-1)));
    }

    /**
     * Test idn_to_ascii
     *
     * @param string $decoded Decoded email address
     * @param string $encoded Encoded email address
     *
     * @dataProvider provide_idn_convert_cases
     */
    #[DataProvider('provide_idn_convert_cases')]
    public function test_idn_to_ascii($decoded, $encoded)
    {
        $this->assertSame(\rcube_utils::idn_to_ascii($decoded), $encoded);
    }

    /**
     * Test idn_to_utf8
     *
     * @param string $decoded Decoded email address
     * @param string $encoded Encoded email address
     *
     * @dataProvider provide_idn_convert_cases
     */
    #[DataProvider('provide_idn_convert_cases')]
    public function test_idn_to_utf8($decoded, $encoded)
    {
        $this->assertSame(\rcube_utils::idn_to_utf8($encoded), $decoded);
    }

    /**
     * Test-Cases for IDN to ASCII and IDN to UTF-8
     */
    public static function provide_idn_convert_cases(): iterable
    {
        /*
         * Check https://en.wikipedia.org/wiki/List_of_Internet_top-level_domains#Internationalized_brand_top-level_domains
         * and https://github.com/true/php-punycode/blob/master/tests/PunycodeTest.php for more Test-Data
         */

        return [
            ['test@vermögensberater', 'test@xn--vermgensberater-ctb'],
            ['test@vermögensberatung', 'test@xn--vermgensberatung-pwb'],
            ['test@グーグル', 'test@xn--qcka1pmc'],
            ['test@谷歌', 'test@xn--flw351e'],
            ['test@中信', 'test@xn--fiq64b'],
            ['test@рф.ru', 'test@xn--p1ai.ru'],
            ['test@δοκιμή.gr', 'test@xn--jxalpdlp.gr'],
            ['test@gwóźdź.pl', 'test@xn--gwd-hna98db.pl'],
            ['рф.ru@рф.ru', 'рф.ru@xn--p1ai.ru'],
            ['vermögensberater', 'xn--vermgensberater-ctb'],
            ['vermögensberatung', 'xn--vermgensberatung-pwb'],
            ['グーグル', 'xn--qcka1pmc'],
            ['谷歌', 'xn--flw351e'],
            ['中信', 'xn--fiq64b'],
            ['рф.ru', 'xn--p1ai.ru'],
            ['δοκιμή.gr', 'xn--jxalpdlp.gr'],
            ['gwóźdź.pl', 'xn--gwd-hna98db.pl'],
            ['fußball.de', 'xn--fuball-cta.de'],
        ];
    }

    /**
     * Test idn_to_ascii with non-domain input (#6224)
     */
    public function test_idn_to_ascii_special()
    {
        $this->assertSame(\rcube_utils::idn_to_ascii('H.S'), 'H.S');
        $this->assertSame(\rcube_utils::idn_to_ascii('d.-h.lastname'), 'd.-h.lastname');
    }

    /**
     * Test parse_host()
     *
     * @dataProvider provide_parse_host_cases
     */
    #[DataProvider('provide_parse_host_cases')]
    public function test_parse_host($name, $host, $result)
    {
        $this->assertSame(\rcube_utils::parse_host($name, $host), $result);
    }

    /**
     * Test-Cases for test_parse_host()
     */
    public static function provide_parse_host_cases(): iterable
    {
        return [
            ['%z', 'hostname', 'hostname'],
            ['%z', 'domain.tld', 'domain.tld'],
            ['%z', 'host.domain.tld', 'domain.tld'],
            ['%z', 'host1.host2.domain.tld', 'host2.domain.tld'],
        ];
    }

    /**
     * Test parse_host_uri()
     *
     * @dataProvider provide_parse_host_uri_cases
     */
    #[DataProvider('provide_parse_host_uri_cases')]
    public function test_parse_host_uri($args, $result)
    {
        $this->assertSame($result, call_user_func_array('rcube_utils::parse_host_uri', $args));
    }

    /**
     * Test-Cases for test_parse_host_uri()
     */
    public static function provide_parse_host_uri_cases(): iterable
    {
        return [
            [['hostname', null, null], ['hostname', null, null]],
            [['hostname:143', null, null], ['hostname', null, 143]],
            [['hostname:143', 123, 345], ['hostname', null, 143]],
            [['tls://host.domain.tld', 143, 993], ['host.domain.tld', 'tls', 143]],
            [['ssl://host.domain.tld', 143, 993], ['host.domain.tld', 'ssl', 993]],
            [['imaps://host.domain.tld', 143, 993], ['host.domain.tld', 'imaps', 993]],
            [['tls://host.domain.tld:123', 143, 993], ['host.domain.tld', 'tls', 123]],
            [['ssl://host.domain.tld:123', 143, 993], ['host.domain.tld', 'ssl', 123]],
            [['imaps://host.domain.tld:123', 143, 993], ['host.domain.tld', 'imaps', 123]],
            [['unix:///var/run/dovecot/imap', null, null], ['unix:///var/run/dovecot/imap', 'unix', -1]],
            [['ldapi:///var/run/ldap.sock', 123, 123], ['ldapi:///var/run/ldap.sock', 'ldapi', -1]],
            [['ldapi://', 123, 123], ['ldapi://', 'ldapi', -1]],
        ];
    }

    /**
     * Test temp_filename()
     */
    public function test_temp_filename()
    {
        if (\PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('File permissions are not supported on Windows');
        }

        $umask = umask(0022);
        $file = \rcube_utils::temp_filename('tests');
        umask($umask);

        $perms = sprintf('%o', fileperms($file) & 0777);
        @unlink($file);

        $this->assertSame('600', $perms);
    }

    /**
     * Test remove_subject_prefix
     *
     * @dataProvider provide_remove_subject_prefix_cases
     */
    #[DataProvider('provide_remove_subject_prefix_cases')]
    public function test_remove_subject_prefix($mode, $subject, $result)
    {
        $this->assertSame(\rcube_utils::remove_subject_prefix($subject, $mode), $result);
    }

    /**
     * Test-Cases for test_remove_subject_prefix()
     */
    public static function provide_remove_subject_prefix_cases(): iterable
    {
        return [
            ['both', 'Fwd: Re: Test subject both', 'Test subject both'],
            ['both', 'Re: Fwd: Test subject both', 'Test subject both'],
            ['reply', 'Fwd: Re: Test subject reply', 'Fwd: Re: Test subject reply'],
            ['reply', 'Re: Fwd: Test subject reply', 'Fwd: Test subject reply'],
            ['reply', 'Re: Fwd: Test subject reply (was: other test)', 'Fwd: Test subject reply'],
            ['forward', 'Re: Fwd: Test subject forward', 'Re: Fwd: Test subject forward'],
            ['forward', 'Fwd: Re: Test subject forward', 'Re: Test subject forward'],
            ['forward', 'Fw: Re: Test subject forward', 'Re: Test subject forward'],
        ];
    }

    /**
     * Test resolve_url()
     */
    public function test_resolve_url()
    {
        $config = \rcube::get_instance()->config;
        $config->set('request_url', null);
        $config->set('use_https', false);
        $config->set('proxy_whitelist', []);

        $_SERVER['REMOTE_ADDR'] = '';
        $_SERVER['HTTP_HOST'] = '';
        $_SERVER['SERVER_PORT'] = '';
        $_SERVER['HTTP_X_FORWARDED_PORT'] = '';
        $_SERVER['HTTPS'] = 'off';

        $this->assertSame('http://this.host', \rcube_utils::resolve_url('http://this.host'));
        $this->assertSame('https://this.host', \rcube_utils::resolve_url('https://this.host'));

        $_SERVER['HTTP_HOST'] = 'localhost';

        $this->assertSame('http://localhost/test', \rcube_utils::resolve_url('test'));
        $this->assertSame('http://localhost/test', \rcube_utils::resolve_url('/test'));

        $_SERVER['HTTP_HOST'] = 'localhost:8080';
        $_SERVER['SERVER_PORT'] = 443;

        $this->assertSame('http://localhost:8080/test/1', \rcube_utils::resolve_url('test/1'));

        $_SERVER['HTTPS'] = 'on';
        $_SERVER['SERVER_PORT'] = '';

        $this->assertSame('https://localhost:8080/test/1', \rcube_utils::resolve_url('test/1'));

        $_SERVER['HTTP_HOST'] = 'test.tld';
        $_SERVER['HTTPS'] = 'off';

        $this->assertSame('http://test.tld/test/1', \rcube_utils::resolve_url('test/1'));

        $_SERVER['HTTP_HOST'] = 'test.tld:888';
        $_SERVER['SERVER_PORT'] = 1443;

        $this->assertSame('http://test.tld:888/test/1', \rcube_utils::resolve_url('test/1'));

        $_SERVER['HTTP_HOST'] = 'test.tld';
        $_SERVER['SERVER_PORT'] = 1443;

        $this->assertSame('http://test.tld:1443/test/1', \rcube_utils::resolve_url('test/1'));

        $_SERVER['HTTP_X_FORWARDED_PORT'] = 888;

        $this->assertSame('http://test.tld:1443/test/1', \rcube_utils::resolve_url('test/1'));

        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $config->set('proxy_whitelist', ['127.0.0.1']);

        $this->assertSame('http://test.tld:888/test/1', \rcube_utils::resolve_url('test/1'));

        $config->set('request_url', 'https://config.host:8080');
        $config->set('proxy_whitelist', []);

        $this->assertSame('https://config.host:8080/test/1', \rcube_utils::resolve_url('test/1'));
    }

    /**
     * Test server_name()
     */
    public function test_server_name()
    {
        $this->assertSame('localhost', \rcube_utils::server_name('test'));

        $_SERVER['test'] = 'test.com:843';
        $this->assertSame('test.com', \rcube_utils::server_name('test'));

        $_SERVER['test'] = 'test.com';
        $this->assertSame('test.com', \rcube_utils::server_name('test'));
    }

    /**
     * Test server_name() with trusted_host_patterns
     */
    public function test_server_name_trusted_host_patterns()
    {
        $_SERVER['test'] = 'test.com';

        $rcube = \rcube::get_instance();
        $rcube->config->set('trusted_host_patterns', ['my.domain.tld']);

        StderrMock::start();
        $this->assertSame('localhost', \rcube_utils::server_name('test'));
        StderrMock::stop();
        $this->assertSame("ERROR: Specified host is not trusted. Using 'localhost'.", trim(StderrMock::$output));

        $rcube->config->set('trusted_host_patterns', ['test.com']);

        StderrMock::start();
        $this->assertSame('test.com', \rcube_utils::server_name('test'));
        StderrMock::stop();

        $_SERVER['test'] = 'subdomain.test.com';

        StderrMock::start();
        $this->assertSame('localhost', \rcube_utils::server_name('test'));
        StderrMock::stop();

        $rcube->config->set('trusted_host_patterns', ['^test.com$']);
        $_SERVER['test'] = '^test.com$';

        StderrMock::start();
        $this->assertSame('localhost', \rcube_utils::server_name('test'));
        StderrMock::stop();
    }
}
