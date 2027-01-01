<?php

declare(strict_types=1);

namespace Janalis\Viz\Tests\Mermaid;

use Janalis\Viz\Mermaid\MermaidUtf16;
use Janalis\Viz\Mermaid\MermaidYaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class MermaidYamlTest extends TestCase
{
    /** @return iterable<string, array{string, mixed}> */
    public static function documents(): iterable
    {
        yield 'high' => ['"a\uD800b"', "a\xED\xA0\x80b"];
        yield 'low, in capitals' => ['"\uDFFF"', "\xED\xBF\xBF"];
        yield 'eight digits' => ['"\U0000d801"', "\xED\xA0\x81"];
        yield 'a high one before a pair' => ['"\uD83D\uD83D\uDE00"', "\xED\xA0\xBD😀"];
        yield 'an escaped backslash' => ['"\\\\uD800"', '\uD800'];
        yield 'single quotes' => ["'\\uD800'", '\uD800'];
        yield 'plain text' => ['\uD800', '\uD800'];
        yield 'a block scalar' => ["a: |\n  \"\\uD800\"\nb: \"\\uD800\"", ['a' => "\"\\uD800\"\n", 'b' => "\xED\xA0\x80"]];
        yield 'a key after a block scalar' => ["a: |\n  text\n\"\\uD800\": b", ['a' => "text\n", "\xED\xA0\x80" => 'b']];
        yield 'keys and nested values' => ['{"\uD800": ["\uD801", 1], "\uD801": {a: "\uD802"}}', ["\xED\xA0\x80" => ["\xED\xA0\x81", 1], "\xED\xA0\x81" => ['a' => "\xED\xA0\x82"]]];
        yield 'after an escaped quote' => ['["\"\uD800", "x"]', ["\"\xED\xA0\x80", 'x']];
        yield 'text like the marker' => ['["__viz_surrogate_d800", "\uD800"]', ['__viz_surrogate_d800', "\xED\xA0\x80"]];
    }

    #[DataProvider('documents')]
    public function testLoneSurrogatesDecodeInDoubleQuotesOnly(string $yaml, mixed $expected): void
    {
        $value = MermaidYaml::decode($yaml, Yaml::parse(...));
        // Before 8.2.3, symfony/yaml decodes a pair's halves apart.
        $this->assertSame($expected, \is_string($value) ? MermaidUtf16::pairs($value) : $value);
    }
}
