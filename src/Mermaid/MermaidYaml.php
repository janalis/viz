<?php

declare(strict_types=1);

namespace Janalis\Viz\Mermaid;

/**
 * JavaScript strings hold lone surrogates, which js-yaml decodes from their escapes and
 * symfony/yaml refuses from 8.2.3 on: they pass through the parser under a marker.
 */
final class MermaidYaml
{
    private const string LONE = '/\\\\(?:u[dD][89abAB][0-9a-fA-F]{2}\\\\u[dD][c-fC-F][0-9a-fA-F]{2}|(?:u|U0000)([dD][89a-fA-F][0-9a-fA-F]{2})|.)/s';

    /**
     * @param \Closure(string): mixed $parse
     *
     * @return mixed what $parse returns, its lone surrogates as WTF-8
     */
    public static function decode(string $yaml, \Closure $parse): mixed
    {
        if (1 !== \preg_match('/\\\\(?:u|U0000)[dD][89a-fA-F]/', $yaml)) {
            return $parse($yaml);
        }
        $marker = SequenceYamlSymbols::marker($yaml, stem: '__viz_surrogate_');

        return self::restore($parse(self::mask($yaml, $marker)), $marker);
    }

    /** Only double quotes decode escapes: everywhere else a backslash is text. */
    private static function mask(string $yaml, string $marker): string
    {
        $text = new MermaidConfigurationText();
        $text->advance("\n");
        $parts = [];
        $copied = 0;
        $length = \strlen($yaml);
        for ($offset = 0; $offset < $length; ++$offset) {
            $text->advance($yaml[$offset]);
            $quoted = [];
            if (!$text->opensQuote || 1 !== \preg_match('/\G"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+/s', $yaml, $quoted, offset: $offset)) {
                continue;
            }
            $parts[] = \substr($yaml, $copied, $offset - $copied);
            $parts[] =
                \preg_replace_callback(
                    self::LONE,
                    static fn (array $escape): string => '' === ($escape[1] ?? '') ? $escape[0] : $marker.\strtolower($escape[1]),
                    $quoted[0],
                ) ?? $quoted[0];
            $copied = $offset + \strlen($quoted[0]);
        }
        $parts[] = \substr($yaml, $copied);

        return \implode('', $parts);
    }

    private static function restore(mixed $value, string $marker): mixed
    {
        if (\is_string($value)) {
            return self::text($value, $marker);
        }
        if (!\is_array($value) && !$value instanceof \stdClass) {
            return $value;
        }
        $restored = [];
        // @mago-expect analysis:mixed-assignment -- Parsed values are restored whatever their type.
        foreach ((array) $value as $key => $item) {
            $restored[\is_string($key) ? self::text($key, $marker) : $key] = self::restore($item, $marker);
        }

        return \is_array($value) ? $restored : (object) $restored;
    }

    private static function text(string $text, string $marker): string
    {
        return \preg_replace_callback(
            '/'.\preg_quote($marker, delimiter: '/').'([0-9a-f]{4})/',
            static function (array $match): string {
                $unit = (int) \hexdec($match[1]);

                return "\xED".\chr(0x80 | (($unit >> 6) & 63)).\chr(0x80 | ($unit & 63));
            },
            $text,
        ) ?? $text;
    }
}
