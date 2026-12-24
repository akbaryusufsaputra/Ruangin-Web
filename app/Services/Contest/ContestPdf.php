<?php

namespace App\Services\Contest;

/**
 * Reads the text of a PDF made by the SketYuk! app (package `pdf` for Dart): plain objects,
 * FlateDecode content streams, one `[(word)]TJ` per word, WinAnsi text. Not a general PDF reader.
 *
 * `text` is all words in page order. Each drawn image leaves the mark \x01name\x02, so the
 * scorer can tell which room a photo belongs to.
 */
class ContestPdf
{
    /** A page of text inflates to a few hundred KB at most; more than this is not from the app. */
    private const MAX_STREAM_BYTES = 8_000_000;

    private const MAX_STREAMS = 400;

    private function __construct(
        public readonly bool $fromApp,
        public readonly string $text,
        public readonly int $distinctPhotos,
        public readonly int $strokes,
    ) {}

    public static function read(string $bytes): self
    {
        if (! str_starts_with($bytes, '%PDF-')) {
            return new self(false, '', 0, 0);
        }

        $text = '';
        $photos = [];
        $strokes = 0;
        $streams = 0;
        $at = 0;
        while (($at = strpos($bytes, 'stream', $at)) !== false) {
            $start = $at + 6;
            if (substr($bytes, $at - 3, 3) === 'end') {
                $at = $start;

                continue;
            }
            $start += $bytes[$start] === "\r" ? 2 : 1;
            $end = strpos($bytes, 'endstream', $start);
            if ($end === false || ++$streams > self::MAX_STREAMS) {
                break;
            }
            $dict = substr($bytes, max(0, $at - 600), min(600, $at));
            $dict = substr($dict, (int) strrpos($dict, ' obj'));

            if (str_contains($dict, '/Image')) {
                if (str_contains($dict, '/DCTDecode')) {
                    $photos[md5(substr($bytes, $start, $end - $start))] = true;
                }
            } elseif (str_contains($dict, '/FlateDecode')) {
                $content = @gzuncompress(substr($bytes, $start, $end - $start), self::MAX_STREAM_BYTES);
                if (is_string($content) && (str_contains($content, 'BT ') || str_contains($content, ' Do'))) {
                    $text .= ' '.self::words($content);
                    $strokes += preg_match_all('/ m [\d.\- ]+ l S\b/', $content);
                }
            }
            $at = $end + 9;
        }

        return new self(
            fromApp: str_contains($bytes, 'DavBfr/dart_pdf'),
            text: trim(preg_replace('/\s+/u', ' ', $text) ?? ''),
            distinctPhotos: count($photos),
            strokes: $strokes,
        );
    }

    private static function words(string $content): string
    {
        preg_match_all('/\[\(((?:[^()\\\\]|\\\\.)*)\)\]\s*TJ|\/(I\d+) Do/s', $content, $found, PREG_SET_ORDER);
        $words = array_map(fn (array $m) => isset($m[2]) ? "\x01{$m[2]}\x02" : self::unescape($m[1]), $found);

        return mb_convert_encoding(implode(' ', $words), 'UTF-8', 'Windows-1252');
    }

    private static function unescape(string $s): string
    {
        return preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', fn (array $m) => ctype_digit($m[1]) ? chr(octdec($m[1]) & 255) : $m[1], $s);
    }
}
