<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Unit;

use App\Http\Responses\XmlMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class XmlMessageTest extends TestCase
{
    public function test_a_document_reads_back_the_values_it_was_written_with(): void
    {
        $fields = [
            'status' => 'S',
            'requestId' => null,
            'data' => [
                'facilityId' => 3,
                'available' => true,
                'hasMore' => false,
                'rate' => 0.25,
                'reason' => 'Pipes & <wiring> "checked"',
                'note' => '',
                'bookings' => [
                    ['startsAt' => '2030-01-07T10:00:00+08:00', 'endsAt' => '2030-01-07T11:00:00+08:00'],
                ],
                'cancelled' => [],
                'byDate' => ['2030-01-07' => 2],
            ],
        ];

        $xml = XmlMessage::response($fields);

        $this->assertSame($fields, XmlMessage::readResponse($xml));
        $this->assertNull(XmlMessage::readRequest($xml), 'A response must not be read as a request.');
        $this->assertStringContainsString('<requestId nil="true"/>', $xml);
        $this->assertStringContainsString('<facilityId type="integer">3</facilityId>', $xml);
        $this->assertStringContainsString('<available type="boolean">true</available>', $xml);
        $this->assertStringContainsString('<reason>Pipes &amp; &lt;wiring&gt; &quot;checked&quot;</reason>', $xml);
        $this->assertStringContainsString("<bookings type=\"list\">\n      <booking>", $xml);
        $this->assertStringContainsString('<item key="2030-01-07" type="integer">2</item>', $xml);
    }

    public function test_a_document_type_declaration_is_refused_so_entities_cannot_read_files_or_expand(): void
    {
        $externalEntity = '<?xml version="1.0"?><!DOCTYPE request [<!ENTITY file SYSTEM "file:///etc/hosts">]>'
            .'<request><requestId>&file;</requestId></request>';
        $expandingEntity = '<?xml version="1.0"?><!DOCTYPE request [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;">]>'
            .'<request><requestId>&b;</requestId></request>';

        $this->assertNull(XmlMessage::readRequest($externalEntity));
        $this->assertNull(XmlMessage::readRequest($expandingEntity));
    }

    /** @return array<string, array{string}> */
    public static function documentsThatAreRefused(): array
    {
        return [
            'empty text' => [''],
            'not XML' => ['{"requestId": "json-1"}'],
            'unclosed element' => ['<request><requestId>r-1</request>'],
            'another root element' => ['<response><requestId>r-1</requestId></response>'],
            'a field twice' => ['<request><requestId>r-1</requestId><requestId>r-2</requestId></request>'],
            'an integer that is not one' => ['<request><bookingId type="integer">1.5</bookingId></request>'],
            'a boolean that is not one' => ['<request><processed type="boolean">yes</processed></request>'],
            'a type that does not exist' => ['<request><bookingId type="date">2030-01-07</bookingId></request>'],
            'text beside fields' => ['<request>loose text<requestId>r-1</requestId></request>'],
            'a typed field holding fields' => ['<request><bookingId type="integer"><id>1</id></bookingId></request>'],
        ];
    }

    #[DataProvider('documentsThatAreRefused')]
    public function test_a_malformed_or_ambiguous_document_is_refused(string $xml): void
    {
        $this->assertNull(XmlMessage::readRequest($xml));
    }

    public function test_text_that_xml_cannot_hold_is_replaced_so_the_document_stays_well_formed(): void
    {
        $xml = XmlMessage::request(['reason' => "Bell\x07 rang \xFF"]);

        $this->assertSame(['reason' => "Bell\u{FFFD} rang ?"], XmlMessage::readRequest($xml));
    }

    /** @return array<string, array{mixed}> */
    public static function valuesThatAreNotData(): array
    {
        return [
            'an object' => [new stdClass],
            'an infinite number' => [INF],
        ];
    }

    #[DataProvider('valuesThatAreNotData')]
    public function test_a_value_that_is_not_data_cannot_be_written(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        XmlMessage::response(['data' => ['value' => $value]]);
    }
}
