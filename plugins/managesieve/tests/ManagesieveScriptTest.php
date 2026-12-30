<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ManagesieveScriptTest extends TestCase
{
    /**
     * Sieve script parsing
     *
     * @dataProvider provide_parser_cases
     */
    #[DataProvider('provide_parser_cases')]
    public function test_parser($input, $output, $message)
    {
        // get capabilities list from the script
        $caps = [];
        if (preg_match('/require \[([a-z0-9", ]+)\]/', $input, $m)) {
            foreach (explode(',', $m[1]) as $cap) {
                $caps[] = trim($cap, '" ');
            }
        }

        $script = new \rcube_sieve_script($input, $caps);
        $result = $script->as_text();

        $this->assertSame(trim($output), trim($result), $message);
    }

    /**
     * Data provider for test_parser()
     */
    public static function provide_parser_cases(): iterable
    {
        $dir_path = realpath(__DIR__ . '/src');
        $dir = opendir($dir_path);
        $result = [];

        while ($file = readdir($dir)) {
            if (preg_match('/^[a-z0-9_]+$/', $file)) {
                $input = file_get_contents($dir_path . '/' . $file);

                if (file_exists($dir_path . '/' . $file . '.out')) {
                    $output = file_get_contents($dir_path . '/' . $file . '.out');
                } else {
                    $output = $input;
                }

                $result[] = [
                    'input' => $input,
                    'output' => $output,
                    'message' => "Error in parsing '{$file}' file",
                ];
            }
        }

        return $result;
    }

    /**
     * Sieve script parsing
     */
    public function test_parser_bug9562()
    {
        // This is an obviously invalid script
        $input = "vacation :subject \"a\" :from \"b\"\n<a href=\"https://test.org/\">test</a>";
        $script = new \rcube_sieve_script($input);
        $result = $script->as_text();

        // The command is not terminated (the script is cut), so it is refused (#10506)
        $this->assertSame('', $result);
    }

    /**
     * Sieve script parsing - a string list in place of a test name (#10509)
     */
    public function test_parser_list_as_test_name()
    {
        // These are invalid scripts, the rule is ignored as for any unknown test
        foreach (['if ["a"] { keep; }', 'if not ["a"] { keep; }', 'if [[[[]]]] { keep; }'] as $input) {
            $script = new \rcube_sieve_script($input);
            $this->assertSame('', $script->as_text(), $input);
        }

        // A valid rule before the truncated one is kept
        $script = new \rcube_sieve_script("require \"fileinto\";\r\nif header :contains \"subject\" \"a\" { fileinto \"A\"; }\r\nif true { fileinto \";\"");
        $this->assertSame("require [\"fileinto\"];\r\nif header :contains \"subject\" \"a\"\r\n{\r\n\tfileinto \"A\";\r\n}\r\n", $script->as_text());
    }

    /**
     * Sieve script parsing - a valid script ending with a comment or spaces is not refused
     */
    public function test_parser_valid_script_trailing_comment()
    {
        $inputs = [
            "if true { keep; }\n# end",
            'if true { keep; } # end;',
            "if true { keep; }\n/* end */\n",
            'if true { keep; } /* a ; */ ',
            "if true { keep; }   \n  ",
        ];

        foreach ($inputs as $input) {
            $script = new \rcube_sieve_script($input);
            $this->assertSame("if true\r\n{\r\n\tkeep;\r\n}\r\n", $script->as_text(), $input);
        }
    }

    /**
     * Sieve script parsing - a script truncated in the middle of a command (#10506)
     */
    public function test_parser_truncated_script()
    {
        // These are invalid scripts, the rule is refused instead of being parsed as a different one
        $inputs = [
            'if size :over 1K { fileinto',
            'if true { fileinto',
            'if true { keep; fileinto',
            'if anyof (true, keep',
            'if header :comparator',
            'if header :index',
            'if true { redirect "a@example.com"',
            'if true { fileinto ";"',
            'if true { fileinto "{"',
            'if true { fileinto ";" # x;',
        ];

        foreach ($inputs as $input) {
            $script = new \rcube_sieve_script($input);
            $this->assertSame('', $script->as_text(), $input);
        }
    }

    /**
     * @dataProvider provide_tokenizer_cases
     */
    #[DataProvider('provide_tokenizer_cases')]
    public function test_tokenizer($num, $input, $output)
    {
        $res = json_encode(\rcube_sieve_script::tokenize($input, $num));

        $this->assertSame(trim($output), trim($res));
    }

    public static function provide_tokenizer_cases(): iterable
    {
        return [
            [1, "text: #test\nThis is test ; message;\nMulti line\n.\n;\n", '"This is test ; message;\nMulti line"'],
            [1, "text: #test\r\nThis is test ; message;\nMulti line\r\n.\r\n;", '"This is test ; message;\nMulti line"'],
            [0, '["test1","test2"]', '[["test1","test2"]]'],
            [1, '["test"]', '["test"]'],
            [1, '"te\"st"', '"te\"st"'],
            [0, 'test #comment', '["test"]'],
            [0, "text:\ntest\n.\ntext:\ntest\n.\n", '["test","test"]'],
            [0, "text:\r\ntest\r\n.\r\ntext:\r\ntest\r\n.\r\n", '["test","test"]'],
            [0, "text:\n..test\n...\n..\n.\nstop", '[".test\n..\n.","stop"]'],
            [0, "text:\r\n..test\r\n.\r\nstop", '[".test","stop"]'],
            [0, "text:\n\n..test\n.\nstop", '["\n.test","stop"]'],
            [0, "text:\n.\ntext:\ntest\n.\n", '["","test"]'],
            [0, "text:\r\n.\r\ntext:\r\ntest\r\n.\r\n", '["","test"]'],
            [1, '"\a\\\\\"a"', '"a\\\\\"a"'],
        ];
    }

    /**
     * An explicitly selected 'i;ascii-casemap' comparator must be preserved
     * on output and survive a round-trip (#9981).
     */
    public function test_explicit_ascii_casemap_comparator()
    {
        $input = "require [\"comparator-i;ascii-casemap\"];\r\n"
            . "if header :comparator \"i;ascii-casemap\" :contains \"Subject\" \"test\"\r\n{\r\n\tdiscard;\r\n}\r\n";

        $script = new \rcube_sieve_script($input, ['comparator-i;ascii-casemap']);
        $result = $script->as_text();

        // The explicit comparator must be emitted, not silently dropped
        $this->assertStringContainsString(':comparator "i;ascii-casemap"', $result);

        // And it must survive a round-trip (re-parse of the generated text)
        $script2 = new \rcube_sieve_script($result, ['comparator-i;ascii-casemap']);
        $this->assertStringContainsString(':comparator "i;ascii-casemap"', $script2->as_text());
    }

    /**
     * When no comparator is explicitly set, none is emitted (#9981).
     */
    public function test_default_comparator_not_emitted()
    {
        $input = "if header :contains \"Subject\" \"test\"\r\n{\r\n\tdiscard;\r\n}\r\n";

        $script = new \rcube_sieve_script($input);
        $result = $script->as_text();

        $this->assertStringNotContainsString(':comparator', $result);
    }

    public function test_escape_string()
    {
        $output = \rcube_sieve_script::escape_string([]);
        $this->assertSame('""', $output);
        $output = \rcube_sieve_script::escape_string(['"']);
        $this->assertSame('"\""', $output);
        $output = \rcube_sieve_script::escape_string('\a');
        $this->assertSame('"\\\a"', $output);
        $output = \rcube_sieve_script::escape_string(['"', 'b']);
        $this->assertSame('["\"","b"]', $output);

        // Multiline text
        $input = "line1\r\nline2\n.line3\r\nline4";
        $output = \rcube_sieve_script::escape_string($input);
        $this->assertSame("text:\r\nline1\r\nline2\r\n..line3\r\nline4\r\n.\r\n", $output);
    }

    /**
     * A multi-line text must not change when the script is read and saved
     */
    public function test_multiline_text_round_trip()
    {
        $script = "require [\"vacation\"];\r\n"
            . "# rule:[test]\r\n"
            . "if true\r\n"
            . "{\r\n"
            . "\tvacation :days 1 text:\r\n...on holiday\r\n..\r\nbye\r\n.\r\n;\r\n"
            . "}\r\n";

        $sieve = new \rcube_sieve_script($script, ['vacation']);

        $this->assertSame("..on holiday\r\n.\r\nbye", $sieve->content[0]['actions'][0]['reason']);
        $this->assertSame($script, $sieve->as_text());
    }
}
