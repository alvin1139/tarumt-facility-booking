<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests;

use App\Http\Responses\XmlMessage;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    /**
     * Adds assertions on the XML <response> document a module web service answers with. They read a field by its
     * dot path, as assertJsonPath does: $response->assertXmlPath('data.bookings.0.startsAt', '...').
     */
    protected function setUp(): void
    {
        parent::setUp();

        TestResponse::macro('xml', function (?string $path = null): mixed {
            $fields = XmlMessage::readResponse((string) $this->getContent());
            Assert::assertIsArray($fields, 'The response is not an XML <response> document.');

            return $path === null ? $fields : data_get($fields, $path);
        });
        TestResponse::macro('assertXmlPath', function (string $path, mixed $expected): TestResponse {
            Assert::assertSame($expected, $this->xml($path), "The XML field {$path} is not the expected value.");

            return $this;
        });
        TestResponse::macro('assertXmlHas', function (string ...$paths): TestResponse {
            foreach ($paths as $path) {
                Assert::assertTrue(Arr::has($this->xml(), $path), "The XML response has no {$path} field.");
            }

            return $this;
        });
        TestResponse::macro('assertXmlMissing', function (string $path): TestResponse {
            Assert::assertFalse(Arr::has($this->xml(), $path), "The XML response should not have a {$path} field.");

            return $this;
        });
        TestResponse::macro('assertXmlCount', function (int $count, string $path): TestResponse {
            Assert::assertCount($count, $this->xml($path));

            return $this;
        });
    }

    /**
     * Calls a module web service with GET and asks for its XML answer.
     *
     * @param  array<string, string>  $headers
     */
    protected function getXml(string $uri, array $headers = []): TestResponse
    {
        return $this->get($uri, $headers + ['Accept' => XmlMessage::CONTENT_TYPE]);
    }

    /**
     * Posts an XML <request> document to a module web service, as another module does.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $headers
     */
    protected function postXml(string $uri, array $fields = [], array $headers = []): TestResponse
    {
        $server = $this->transformHeadersToServerVars($headers + [
            'Content-Type' => XmlMessage::CONTENT_TYPE,
            'Accept' => XmlMessage::CONTENT_TYPE,
        ]);

        return $this->call('POST', $uri, [], [], [], $server, XmlMessage::request($fields));
    }

    /**
     * A faked answer from another module's web service: an XML <response> document.
     *
     * @param  array<string, mixed>  $fields
     */
    protected static function xmlResponse(array $fields, int $status = 200): PromiseInterface
    {
        return Http::response(XmlMessage::response($fields), $status, ['Content-Type' => XmlMessage::CONTENT_TYPE]);
    }

    /**
     * The fields of the XML <request> document a module posted.
     *
     * @return array<array-key, mixed>
     */
    protected static function sentXml(ClientRequest $request): array
    {
        return XmlMessage::readRequest($request->body()) ?? [];
    }
}
