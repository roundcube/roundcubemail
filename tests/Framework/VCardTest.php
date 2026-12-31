<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for class rcube_vcard
 */
class VCardTest extends TestCase
{
    public function _srcpath($fn)
    {
        return realpath(__DIR__ . '/../src/' . $fn);
    }

    public function test_parse_one()
    {
        $vcard = new \rcube_vcard(file_get_contents($this->_srcpath('apple.vcf')));

        $this->assertTrue($vcard->business, 'Identify as business record');
        $this->assertSame('Apple Computer AG', $vcard->displayname, 'FN => displayname');
        $this->assertSame('', $vcard->firstname, 'No person name set');
    }

    public function test_parse_two()
    {
        $vcard = new \rcube_vcard(file_get_contents($this->_srcpath('johndoe.vcf')), null);

        $this->assertFalse($vcard->business, 'Identify as private record');
        $this->assertSame('John Doë', $vcard->displayname, 'Decode according to charset attribute');
        $this->assertSame('roundcube.net', $vcard->organization, 'Test organization field');
        $this->assertCount(2, $vcard->email, 'List two e-mail addresses');
        $this->assertSame('roundcube@gmail.com', $vcard->email[0], 'Use PREF e-mail as primary');

        $contact = $vcard->get_assoc();
        $this->assertSame('The notes...', $contact['notes'][0]);
    }

    /**
     * Make sure MOBILE phone is returned as CELL (as specified in standard)
     */
    public function test_parse_three()
    {
        $vcard = new \rcube_vcard(file_get_contents($this->_srcpath('johndoe.vcf')), null);

        $vcf = $vcard->export();
        $this->assertMatchesRegularExpression('/TEL;CELL:\+987654321/', $vcf, 'Return CELL instead of MOBILE (import)');

        $vcard = new \rcube_vcard();
        $vcard->set('phone', '+987654321', 'MOBILE');

        $vcf = $vcard->export();
        $this->assertMatchesRegularExpression('/TEL;TYPE=cell:\+987654321/', $vcf, 'Return CELL instead of MOBILE (set)');
    }

    /**
     * Backslash escaping test (#1488896)
     */
    public function test_parse_four()
    {
        $vcard = "BEGIN:VCARD\nVERSION:3.0\nN:last\\;;first\\\\;middle\\\\\\;\\\\;prefix;\nFN:test\nEND:VCARD";
        $vcard = new \rcube_vcard($vcard, null);
        $vcard = $vcard->get_assoc();

        $this->assertSame('last;', $vcard['surname'], 'Decode backslash character');
        $this->assertSame('first\\', $vcard['firstname'], 'Decode backslash character');
        $this->assertSame('middle\;\\', $vcard['middlename'], 'Decode backslash character');
        $this->assertSame('prefix', $vcard['prefix'], 'Decode backslash character');
    }

    /**
     * Backslash parsing test (#1489085)
     */
    public function test_parse_five()
    {
        $vcard = "BEGIN:VCARD\nVERSION:3.0\nN:last\\\\\\a;fir\\nst\nURL:http\\://domain.tld\nEND:VCARD";
        $vcard = new \rcube_vcard($vcard, null);
        $vcard = $vcard->get_assoc();

        $this->assertSame('last\a', $vcard['surname'], 'Decode dummy backslash character');
        $this->assertSame("fir\nst", $vcard['firstname'], 'Decode backslash character');
        $this->assertSame('http://domain.tld', $vcard['website:other'][0], 'Decode dummy backslash character');
    }

    /**
     * A single backslash at the end of a value has nothing to escape
     */
    public function test_parse_trailing_backslash()
    {
        $input = "BEGIN:VCARD\nVERSION:3.0\nN:last;first\\\nFN:test\\\nNOTE:a\\\\\\\nURL:http://domain.tld\\\nEND:VCARD\n";

        $vcards = \rcube_vcard::import($input);

        $this->assertCount(1, $vcards, 'Detected 1 vcard');

        $vcard = $vcards[0]->get_assoc();

        $this->assertSame('test', $vcard['name'], 'Drop trailing backslash');
        $this->assertSame('first', $vcard['firstname'], 'Drop trailing backslash');
        $this->assertSame('a\\', $vcard['notes'][0], 'Decode backslash character, drop trailing backslash');
        $this->assertSame('http://domain.tld', $vcard['website:other'][0], 'Drop trailing backslash');

        $vcard = new \rcube_vcard($input);

        $this->assertSame($vcards[0]->get_assoc(), $vcard->get_assoc());
    }

    /**
     * The first line of a folded N property may have no semicolon
     */
    public function test_parse_folded_name()
    {
        $surname = 'Müller-Lüdenscheidt von und zu Hohenstein-Burgwedel zu Sachsen-Coburg und Gotha';

        $vcard = new \rcube_vcard();
        $vcard->set('name', 'Anna Müller');
        $vcard->set('firstname', 'Anna');
        $vcard->set('surname', $surname);

        $vcards = \rcube_vcard::import($vcard->export());

        $this->assertCount(1, $vcards, 'Detected 1 vcard');

        $vcard = $vcards[0]->get_assoc();

        $this->assertSame('Anna', $vcard['firstname']);
        $this->assertSame($surname, $vcard['surname']);
        $this->assertArrayNotHasKey('suffix', $vcard);

        // no semicolons at all
        $vcards = \rcube_vcard::import("BEGIN:VCARD\nVERSION:3.0\nN:Mül\n ler\nFN:Müller\nEND:VCARD\n");
        $vcard = $vcards[0]->get_assoc();

        $this->assertSame('Müller', $vcard['surname']);
        $this->assertArrayNotHasKey('firstname', $vcard);
    }

    /**
     * Some Apple vCard quirks (#1489993)
     */
    public function test_parse_six()
    {
        $vcard = new \rcube_vcard("BEGIN:VCARD\n"
            . "VERSION:3.0\n"
            . "N:;;;;\n"
            . "FN:Apple Computer AG\n"
            . "ITEM1.ADR;type=WORK;type=pref:;;Birgistrasse 4a;Wallisellen-Zürich;;8304;Switzerland\n"
            . "PHOTO;ENCODING=B:aHR0cDovL3Rlc3QuY29t\n"
            . 'END:VCARD'
        );

        $result = $vcard->get_assoc();

        $this->assertCount(1, $result['address:work'], 'ITEM1.-prefixed entry');
    }

    /**
     * RFC 6350 allows any group name as a 'group.' prefix on properties
     * (e.g. HOME.EMAIL or group1.TEL), not only the Apple-style 'item\d.'
     * prefix. Such grouped properties must be parsed, not silently dropped.
     */
    public function test_parse_group_prefix()
    {
        $vcard = new \rcube_vcard("BEGIN:VCARD\n"
            . "VERSION:3.0\n"
            . "N:Doe;Jane;;;\n"
            . "FN:Jane Doe\n"
            . "HOME.EMAIL:jane@example.com\n"
            . "group1.TEL:+1234567890\n"
            . 'END:VCARD'
        );

        $this->assertSame('jane@example.com', $vcard->email[0], 'Parse group-prefixed EMAIL');

        $result = $vcard->get_assoc();

        $this->assertSame('jane@example.com', $result['email:other'][0], 'Group-prefixed EMAIL in assoc data');
        $this->assertSame('+1234567890', $result['phone:other'][0], 'Group-prefixed TEL in assoc data');
    }

    /**
     * Extra whitespace at start of continuation line (#9593/1).
     */
    public function test_parse_continuation_line_with_initial_whitespace()
    {
        $vcard_string = <<<'EOF'
            BEGIN:VCARD
            VERSION:3.0
            N:Doe;Jane;;;
            FN:Jane Doe
            NOTE:an
              example
            END:VCARD
            EOF;

        $vcard = new \rcube_vcard(str_replace("\n", "\r\n", $vcard_string) . "\r\n");

        $result = $vcard->get_assoc();

        $this->assertSame('an example', $result['notes'][0]);
    }

    /**
     * vCard 2.1 unfolds a CRLF followed by a whitespace to that whitespace
     * (RFC 822), i.e. the folding whitespace is kept - unlike vCard 3.0/4.0
     * (RFC 2425) which drops it entirely. See #9647.
     */
    public function test_parse_v21_continuation_line_keeps_whitespace()
    {
        $vcard_string = "BEGIN:VCARD\r\n"
            . "VERSION:2.1\r\n"
            . "N:Doe;Jane;;;\r\n"
            . "FN:Jane Doe\r\n"
            . "NOTE:an\r\n"
            . " example\r\n"
            . "END:VCARD\r\n";

        $vcard = new \rcube_vcard($vcard_string);

        $result = $vcard->get_assoc();

        $this->assertSame('an example', $result['notes'][0]);
    }

    public function test_import()
    {
        $input = file_get_contents($this->_srcpath('apple.vcf'));
        $input .= file_get_contents($this->_srcpath('johndoe.vcf'));

        $vcards = \rcube_vcard::import($input);

        $this->assertCount(2, $vcards, 'Detected 2 vcards');
        $this->assertSame('Apple Computer AG', $vcards[0]->displayname, 'FN => displayname');
        $this->assertSame('John Doë', $vcards[1]->displayname, 'Displayname with correct charset');

        // https://github.com/roundcube/roundcubemail/issues/1934
        $vcards2 = \rcube_vcard::import(file_get_contents($this->_srcpath('thebat.vcf')));
        $this->assertSame('Iksi=F1ski', quoted_printable_encode($vcards2[0]->surname));

        $vcards[0]->reset();
        // TODO: Test reset() method
    }

    public function test_import_photo_encoding()
    {
        $input = file_get_contents($this->_srcpath('photo.vcf'));

        $vcards = \rcube_vcard::import($input);

        $this->assertCount(1, $vcards, 'Detected 1 vcard');

        $vcard = $vcards[0]->get_assoc();

        // ENCODING=b case (#1488683)
        $this->assertSame('/9j/4AAQSkZJRgABAQA', substr(base64_encode($vcard['photo']), 0, 19), 'Photo decoding');
        $this->assertSame('Müller', $vcard['surname'], 'Unicode characters');

        $input = str_replace('ENCODING=b:', 'ENCODING=base64;jpeg:', $input);

        $vcards = \rcube_vcard::import($input);
        $vcard = $vcards[0]->get_assoc();

        // ENCODING=base64 case (#1489977)
        $this->assertSame('/9j/4AAQSkZJRgABAQA', substr(base64_encode($vcard['photo']), 0, 19), 'Photo decoding');

        $input = str_replace('PHOTO;ENCODING=base64;jpeg:', 'PHOTO:data:image/jpeg;base64,', $input);

        $vcards = \rcube_vcard::import($input);
        $vcard = $vcards[0]->get_assoc();

        // vcard4.0 "PHOTO:data:image/jpeg;base64," case (#1489977)
        $this->assertSame('/9j/4AAQSkZJRgABAQA', substr(base64_encode($vcard['photo']), 0, 19), 'Photo decoding');
    }

    public function test_encodings()
    {
        $input = file_get_contents($this->_srcpath('utf-16_sample.vcf'));

        $vcards = \rcube_vcard::import($input);
        $this->assertSame('Ǽgean ĽdaMonté', $vcards[0]->displayname, 'Decoded from UTF-16');
    }

    /**
     * Skipping empty values (#6564)
     */
    public function test_parse_skip_empty()
    {
        $vcard = new \rcube_vcard("BEGIN:VCARD\n"
            . "VERSION:3.0\n"
            . "N:;;;;\n"
            . "FN:Test\n"
            . "TEL;TYPE=home:67890\n"
            . "TEL;TYPE=CELL:\n"
            . "ADR;TYPE=home:;;street;city;state;zip;country\n"
            . 'END:VCARD'
        );

        $result = $vcard->get_assoc();

        $this->assertCount(1, $result['phone:home'], 'TYPE=home entry exists');
        $this->assertTrue(!isset($result['phone:mobile']), 'TYPE=CELL entry ignored');
        $this->assertCount(5, $result['address:home'][0], 'ADR with some fields missing');
        $this->assertSame($result['address:home'][0]['zipcode'], 'zip', 'ADR with some fields missing (1)');
        $this->assertSame($result['address:home'][0]['street'], 'street', 'ADR with some fields missing (2)');
    }

    /**
     * Support BDAT in YYYYMMRR format
     */
    public function test_bday_v4()
    {
        $vcard = "BEGIN:VCARD\nVERSION:4.0\nN:last\\;;first\\\\;middle\\\\\\;\\\\;prefix;\nFN:test\nBDAY:19800202\nEND:VCARD";
        $vcard = new \rcube_vcard($vcard, null);
        $vcard = $vcard->get_assoc();

        $this->assertSame('1980-02-02', $vcard['birthday'][0]);
    }

    /**
     * Test required fields in output (#8771)
     */
    public function test_required_fields()
    {
        $vcard = new \rcube_vcard();
        $result = $vcard->export();

        $this->assertSame($result, "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:\r\nN:;;;;\r\nEND:VCARD");
    }

    /**
     * A folded continuation line whose content equals END:VCARD (or surrounding
     * whitespace around the real boundary) must not break block detection (#9593)
     */
    public function test_import_continuation_endvcard()
    {
        // The NOTE value is folded (RFC 2426) so its continuation line starts
        // with a space and reads " END:VCARD". It must not end the first card,
        // and the following card must still be detected.
        $input = "BEGIN:VCARD\r\n"
            . "VERSION:3.0\r\n"
            . "FN:First Card\r\n"
            . "N:Card;First;;;\r\n"
            . "NOTE:This note folds onto a line reading\r\n"
            . " END:VCARD\r\n"
            . "EMAIL:first@example.com\r\n"
            . "END:VCARD\r\n"
            . "BEGIN:VCARD\r\n"
            . "VERSION:3.0\r\n"
            . "FN:Second Card\r\n"
            . "N:Card;Second;;;\r\n"
            . "END:VCARD\r\n";

        $vcards = \rcube_vcard::import($input);

        $this->assertCount(2, $vcards, 'Both vcards detected despite folded END:VCARD');
        $this->assertSame('First Card', $vcards[0]->displayname, 'First card parsed fully');
        $this->assertSame('Second Card', $vcards[1]->displayname, 'Second card still detected');

        $assoc = $vcards[0]->get_assoc();
        // The folded line is unfolded (RFC 2426 strips the single leading space).
        $this->assertSame('This note folds onto a line readingEND:VCARD', $assoc['notes'][0], 'Folded NOTE value preserved');
        $this->assertSame('first@example.com', $assoc['email:other'][0], 'EMAIL after folded line preserved');
    }

    /**
     * Apple item labels (itemN.X-ABLabel) become the type of the itemN property
     * before them, X-ABRELATEDNAMES becomes an X-<label> property (#10423)
     */
    public function test_cleanup_item_labels()
    {
        $input = "BEGIN:VCARD\n"
            . "VERSION:3.0\n"
            . "N:Doe;Jane;;;\n"
            . "FN:Jane Doe\n"
            . "item1.TEL;type=pref:+49 1** 0000001\n"
            . "item2.EMAIL;type=INTERNET:jane@example.com\n"
            . "item1.X-ABLabel:_\$!<Mobile>!\$_\n"
            . "item3.Url:http\\://example.com\n"
            . "item4.TEL:+49 1** 0000004\n"
            . "ITEM3.x-ablabel:blog\n"
            . "item5.X-ABLabel:early\n"
            . "item5.TEL:+49 1** 0000005\n"
            . "item10.TEL:+49 1** 0000010\n"
            . "item6.TEL:+49 1** 0000006\n"
            . "item6.X-ABLabel:first\n"
            . "item6.TEL:+49 1** 0000007\n"
            . "item6.X-ABLabel:second\n"
            . "item7.EMAIL:a@example.com\n"
            . "item7.EMAIL:b@example.com\n"
            . "item7.X-ABLabel:work\n"
            . "item8.X-ABRELATEDNAMES;type=pref:Bob Doe\n"
            . "item8.X-ABLabel:_\$!<Spouse>!\$_\n"
            . "item9.X-ABRELATEDNAMES:Ann Doe\n"
            . "END:VCARD\n";

        $expected = "BEGIN:VCARD\n"
            . "VERSION:3.0\n"
            . "N:Doe;Jane;;;\n"
            . "FN:Jane Doe\n"
            . "TEL;type=Mobile;type=pref:+49 1** 0000001\n"
            . "EMAIL;type=INTERNET:jane@example.com\n"
            . "Url;type=blog:http\\://example.com\n"
            . "TEL:+49 1** 0000004\n"
            . "TEL:+49 1** 0000005\n"
            . "TEL:+49 1** 0000010\n"
            . "TEL;type=first:+49 1** 0000006\n"
            . "TEL;type=second:+49 1** 0000007\n"
            . "EMAIL;type=work:a@example.com\n"
            . "EMAIL:b@example.com\n"
            . "X-SPOUSE;type=pref:Bob Doe\n"
            . "END:VCARD\n";

        $this->assertSame($expected, \rcube_vcard::cleanup($input));
        $this->assertSame(str_replace("\n", "\r\n", $expected), \rcube_vcard::cleanup(str_replace("\n", "\r\n", $input)));

        $result = (new \rcube_vcard($input))->get_assoc();

        $this->assertSame(['+49 1** 0000001'], $result['phone:mobile']);
        $this->assertSame(['+49 1** 0000004', '+49 1** 0000005', '+49 1** 0000010'], $result['phone:other']);
        $this->assertSame(['+49 1** 0000006'], $result['phone:first']);
        $this->assertSame(['+49 1** 0000007'], $result['phone:second']);
        $this->assertSame(['http://example.com'], $result['website:blog']);
        $this->assertSame(['a@example.com'], $result['email:work']);
        $this->assertSame(['jane@example.com', 'b@example.com'], $result['email:other']);
        $this->assertSame(['Bob Doe'], $result['spouse:pref']);
    }

    /**
     * Many itemN properties without a label are kept as they are (#10423)
     */
    public function test_parse_unlabeled_items()
    {
        $phones = [];
        $input = "BEGIN:VCARD\nVERSION:3.0\nN:Doe;Jane;;;\nFN:Jane Doe\n";

        for ($i = 1; $i <= 50; $i++) {
            $phones[] = sprintf('+49 1** %07d', $i);
            $input .= 'item1.TEL:' . end($phones) . "\n";
        }

        $input .= "item1.X-ABRELATEDNAMES:Ann Doe\n"
            . "item2.EMAIL:jane@example.com\n"
            . "item2.X-ABLabel:_\$!<Work>!\$_\n"
            . "END:VCARD\n";

        $result = (new \rcube_vcard($input))->get_assoc();

        $this->assertSame($phones, $result['phone:other']);
        $this->assertSame(['jane@example.com'], $result['email:work']);
        $this->assertSame(['name', 'firstname', 'surname', 'phone:other', 'email:work'], array_keys($result));
    }

    /**
     * Subtypes of phone numbers and e-mail addresses with more than one TYPE
     */
    #[DataProvider('provide_parse_types_cases')]
    public function test_parse_types($property, $expected)
    {
        $vcard = new \rcube_vcard("BEGIN:VCARD\nVERSION:3.0\nN:Doe;Jane;;;\nFN:Jane Doe\n{$property}:test\nEND:VCARD");
        $result = $vcard->get_assoc();

        $this->assertSame(['name', 'firstname', 'surname', $expected], array_keys($result));
        $this->assertSame(['test'], $result[$expected]);
    }

    public static function provide_parse_types_cases(): iterable
    {
        return [
            ['TEL;type=CELL;type=VOICE;type=pref', 'phone:mobile'],
            ['TEL;type=IPHONE;type=CELL;type=VOICE;type=pref', 'phone:mobile'],
            ['TEL;TYPE=voice,cell', 'phone:mobile'],
            ['TEL;TYPE=VOICE,WORK', 'phone:work'],
            ['TEL;TYPE=WORK,FAX', 'phone:workfax'],
            ['TEL;TYPE=FAX,WORK', 'phone:workfax'],
            ['TEL;TYPE=FAX,HOME', 'phone:homefax'],
            ['TEL;TYPE=VOICE', 'phone:other'],
            ['TEL;TYPE=pref', 'phone:main'],
            ['TEL;TYPE=pref,home', 'phone:home'],
            ['TEL;CELL;VOICE', 'phone:mobile'],
            ['TEL;WORK;FAX', 'phone:workfax'],
            ['TEL;PREF', 'phone:other'],
            ['EMAIL;TYPE=INTERNET', 'email:other'],
            ['EMAIL;TYPE=INTERNET,pref', 'email:other'],
            ['EMAIL;TYPE=INTERNET,HOME,pref', 'email:home'],
        ];
    }
}
