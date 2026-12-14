<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonSerializable;
use SimpleXMLElement;
use UnexpectedValueException;
use XMLWriter;

/**
 * The XML format of every message the module web services exchange.
 *
 * A module sends a <request> document and the web service answers with a <response> document. Each field is an
 * element named after it. A field that is not text names its type in a type attribute (integer, float, boolean or
 * list), and a field with no value is written as nil="true", so the reader gets back the values that were written:
 *
 *     <response>
 *       <status>S</status>
 *       <timestamp>2030-01-07T02:00:00+00:00</timestamp>
 *       <requestId>facility-check-1</requestId>
 *       <data>
 *         <facilityId type="integer">3</facilityId>
 *         <bookings type="list">
 *           <booking>
 *             <startsAt>2030-01-07T10:00:00+08:00</startsAt>
 *             <endsAt>2030-01-07T11:00:00+08:00</endsAt>
 *           </booking>
 *         </bookings>
 *       </data>
 *     </response>
 *
 * XMLWriter writes the documents and SimpleXML reads them.
 */
final class XmlMessage
{
    public const CONTENT_TYPE = 'application/xml';

    /** The element names this format writes: a letter or underscore, then letters, digits, dots, hyphens or underscores. */
    private const ELEMENT_NAME = '/^[A-Za-z_][A-Za-z0-9._-]*$/D';

    /** Any character that XML 1.0 does not allow in a document. */
    private const NOT_XML_CHARACTER = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    /**
     * The XML document a module sends to another module's web service.
     *
     * @param  array<array-key, mixed>  $fields
     */
    public static function request(array $fields): string
    {
        return self::write('request', $fields);
    }

    /**
     * The XML document a web service answers with.
     *
     * @param  array<array-key, mixed>  $fields
     */
    public static function response(array $fields): string
    {
        return self::write('response', $fields);
    }

    /**
     * The fields of a <request> document.
     *
     * @return array<array-key, mixed>|null Null when the text is not a well-formed <request> document.
     */
    public static function readRequest(string $xml): ?array
    {
        return self::read($xml, 'request');
    }

    /**
     * The fields of a <response> document.
     *
     * @return array<array-key, mixed>|null Null when the text is not a well-formed <response> document.
     */
    public static function readResponse(string $xml): ?array
    {
        return self::read($xml, 'response');
    }

    /** @param array<array-key, mixed> $fields */
    private static function write(string $root, array $fields): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement($root);
        self::writeFields($writer, $fields);
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * Writes each field as an element named after it. A name that cannot be an element name, such as a date,
     * is written as <item key="2030-01-07">.
     *
     * @param  array<array-key, mixed>  $fields
     */
    private static function writeFields(XMLWriter $writer, array $fields): void
    {
        foreach ($fields as $name => $value) {
            $name = (string) $name;
            if (preg_match(self::ELEMENT_NAME, $name) === 1) {
                $writer->startElement($name);
            } else {
                $writer->startElement('item');
                $writer->writeAttribute('key', self::text($name));
            }

            self::writeValue($writer, $name, $value);
            $writer->endElement();
        }
    }

    private static function writeValue(XMLWriter $writer, string $name, mixed $value): void
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        } elseif ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();
        }

        if ($value === null) {
            $writer->writeAttribute('nil', 'true');
        } elseif (is_string($value)) {
            $writer->text(self::text($value));
        } elseif (is_bool($value)) {
            $writer->writeAttribute('type', 'boolean');
            $writer->text($value ? 'true' : 'false');
        } elseif (is_int($value)) {
            $writer->writeAttribute('type', 'integer');
            $writer->text((string) $value);
        } elseif (is_float($value) && is_finite($value)) {
            $writer->writeAttribute('type', 'float');
            $writer->text(var_export($value, true));
        } elseif (is_array($value) && array_is_list($value)) {
            self::writeList($writer, $name, $value);
        } elseif (is_array($value)) {
            self::writeFields($writer, $value);
        } else {
            throw new InvalidArgumentException("The field {$name} cannot be written as XML.");
        }
    }

    /**
     * Writes each item of a list as an element named after one item, so <bookings> holds <booking> elements.
     *
     * @param  list<mixed>  $items
     */
    private static function writeList(XMLWriter $writer, string $name, array $items): void
    {
        $itemName = Str::singular($name);
        if ($itemName === $name || preg_match(self::ELEMENT_NAME, $itemName) !== 1) {
            $itemName = 'item';
        }

        $writer->writeAttribute('type', 'list');
        foreach ($items as $item) {
            $writer->startElement($itemName);
            self::writeValue($writer, $itemName, $item);
            $writer->endElement();
        }
    }

    /** The text, with anything XML 1.0 cannot hold (invalid UTF-8 and most control characters) replaced. */
    private static function text(string $value): string
    {
        return (string) preg_replace(self::NOT_XML_CHARACTER, "\u{FFFD}", mb_scrub($value, 'UTF-8'));
    }

    /** @return array<array-key, mixed>|null */
    private static function read(string $xml, string $root): ?array
    {
        // A document type declaration is refused, so no entity can read a local file or expand without limit (XXE).
        if (trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }

        $previousSetting = libxml_use_internal_errors(true);
        try {
            $document = simplexml_load_string(trim($xml), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

            return $document !== false && $document->getName() === $root ? self::readFields($document) : null;
        } catch (UnexpectedValueException) {
            return null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousSetting);
        }
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws UnexpectedValueException When a field appears twice or the element also holds text.
     */
    private static function readFields(SimpleXMLElement $element): array
    {
        self::refuseText($element);

        $fields = [];
        foreach ($element->children() as $child) {
            $name = isset($child['key']) ? (string) $child['key'] : $child->getName();
            if (array_key_exists($name, $fields)) {
                throw new UnexpectedValueException("The field {$name} appears more than once.");
            }

            $fields[$name] = self::readValue($child);
        }

        return $fields;
    }

    /** @throws UnexpectedValueException When the value does not match its type attribute. */
    private static function readValue(SimpleXMLElement $element): mixed
    {
        if ((string) $element['nil'] === 'true') {
            return null;
        }

        $type = (string) $element['type'];
        if ($type === 'list') {
            self::refuseText($element);
            $items = [];
            foreach ($element->children() as $item) {
                $items[] = self::readValue($item);
            }

            return $items;
        }

        if ($element->count() > 0) {
            return $type === '' ? self::readFields($element) : throw new UnexpectedValueException("A {$type} field holds other fields.");
        }

        $text = (string) $element;

        return match ($type) {
            '' => $text,
            'integer' => filter_var($text, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)
                ?? throw new UnexpectedValueException("{$text} is not an integer."),
            'float' => is_numeric($text) ? (float) $text : throw new UnexpectedValueException("{$text} is not a number."),
            'boolean' => match ($text) {
                'true', '1' => true,
                'false', '0' => false,
                default => throw new UnexpectedValueException("{$text} is not a boolean."),
            },
            default => throw new UnexpectedValueException("{$type} is not a field type."),
        };
    }

    /** @throws UnexpectedValueException When an element that holds fields or list items also holds text. */
    private static function refuseText(SimpleXMLElement $element): void
    {
        if (trim((string) $element) !== '') {
            throw new UnexpectedValueException("The {$element->getName()} element holds both text and fields.");
        }
    }
}
