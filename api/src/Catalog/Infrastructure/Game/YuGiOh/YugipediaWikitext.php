<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Game\YuGiOh;

/**
 * Reads the parts of Yugipedia's wikitext the catalogue needs: the fields of a set page's infobox
 * ("{{Infobox set | fr_prefix = LDD-F | ...}}") and the entries of a card list page ("{{Set list|...
 * LDD-F001; Blue-Eyes White Dragon; Ultra Rare // options}}"). Pure functions, no network.
 */
final class YugipediaWikitext
{
    /**
     * The fields of the first "{{<template> ...}}" of the page: name => value, trimmed, HTML comments removed.
     * Links ("[[a|b]]") and nested templates keep their own "|". Empty when the template is missing or unclosed.
     *
     * @return array<string, string>
     */
    public static function infobox(string $wikitext, string $template = 'Infobox set'): array
    {
        $wikitext = self::withoutComments($wikitext);
        if (1 !== preg_match('/\{\{\s*'.preg_quote($template, '/').'\s*(?=[|}\n])/iu', $wikitext, $m, \PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $start = $m[0][1] + \strlen($m[0][0]);
        $length = \strlen($wikitext);
        $depth = 0; // nesting of {{ }} and [[ ]] inside the template
        $fields = [];
        $current = '';
        for ($i = $start; $i < $length; ++$i) {
            $pair = substr($wikitext, $i, 2);
            if ('{{' === $pair || '[[' === $pair) {
                ++$depth;
                $current .= $pair;
                ++$i;
                continue;
            }
            if ('}}' === $pair || ']]' === $pair) {
                if (0 === $depth) {
                    if ('}}' !== $pair) {
                        $current .= $pair;
                        ++$i;
                        continue;
                    }
                    $fields[] = $current;

                    return self::named($fields);
                }
                --$depth;
                $current .= $pair;
                ++$i;
                continue;
            }
            if ('|' === $wikitext[$i] && 0 === $depth) {
                $fields[] = $current;
                $current = '';
                continue;
            }
            $current .= $wikitext[$i];
        }

        return [];
    }

    /**
     * Every "{{<template> ...}}" of the page, in order: its named parameters (name => value, trimmed) and its unnamed
     * ones (as written). Links ("[[a|b]]") and nested templates keep their own "|"; HTML comments are removed. An
     * unclosed template ends the list.
     *
     * @return list<array{named: array<string, string>, unnamed: list<string>}>
     */
    public static function templates(string $wikitext, string $template): array
    {
        $wikitext = self::withoutComments($wikitext);
        $pattern = '/\{\{\s*'.preg_quote($template, '/').'\s*(?=[|}\n])/iu';
        $templates = [];
        $offset = 0;
        while (1 === preg_match($pattern, $wikitext, $m, \PREG_OFFSET_CAPTURE, $offset)) {
            $split = self::parameters($wikitext, $m[0][1] + \strlen($m[0][0]));
            if (null === $split) {
                break;
            }
            [$parts, $offset] = $split;
            $named = [];
            $unnamed = [];
            foreach ($parts as $index => $part) {
                if (0 === $index && '' === trim($part)) {
                    continue; // what stands between the name and the first "|"
                }
                if (1 === preg_match('/\A\s*([A-Za-z_][\w \/-]*?)\s*=(.*)\z/su', $part, $field)) {
                    $named[trim($field[1])] = trim($field[2]);
                } else {
                    $unnamed[] = $part;
                }
            }
            $templates[] = ['named' => $named, 'unnamed' => $unnamed];
        }

        return $templates;
    }

    /**
     * The entries of the card lists of the page, in order: code and name of each "<code>; <name>[; ...]" line.
     * The options after "//" are dropped; a line without a code (cards without a number) is skipped.
     *
     * @return list<array{code: string, name: string}>
     */
    public static function setList(string $wikitext): array
    {
        $entries = [];
        foreach (preg_split('/\R/u', self::withoutComments($wikitext)) ?: [] as $line) {
            $line = trim(explode('//', $line, 2)[0]);
            if (1 !== preg_match('/\A([A-Za-z0-9]+-[A-Za-z0-9]+)\s*;\s*([^;]+)/u', $line, $m)) {
                continue;
            }
            $name = trim($m[2]);
            if ('' !== $name) {
                $entries[] = ['code' => strtoupper($m[1]), 'name' => $name];
            }
        }

        return $entries;
    }

    /**
     * The pieces between the top-level "|" of a template whose parameters start at $start (the piece before the
     * first "|" included), and the offset after its closing "}}"; null when it is never closed.
     *
     * @return array{list<string>, int}|null
     */
    private static function parameters(string $wikitext, int $start): ?array
    {
        $length = \strlen($wikitext);
        $depth = 0;
        $parts = [];
        $current = '';
        for ($i = $start; $i < $length; ++$i) {
            $pair = substr($wikitext, $i, 2);
            if ('{{' === $pair || '[[' === $pair) {
                ++$depth;
                $current .= $pair;
                ++$i;
                continue;
            }
            if ('}}' === $pair || ']]' === $pair) {
                if (0 === $depth && '}}' === $pair) {
                    $parts[] = $current;

                    return [$parts, $i + 2];
                }
                $depth = max(0, $depth - 1);
                $current .= $pair;
                ++$i;
                continue;
            }
            if ('|' === $wikitext[$i] && 0 === $depth) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $wikitext[$i];
        }

        return null;
    }

    /**
     * @param list<string> $parts the pieces between the "|" of the template, its name excluded
     *
     * @return array<string, string>
     */
    private static function named(array $parts): array
    {
        $fields = [];
        foreach ($parts as $part) {
            $equals = strpos($part, '=');
            if (false === $equals) {
                continue;
            }
            $name = trim(substr($part, 0, $equals));
            if ('' !== $name) {
                $fields[$name] = trim(substr($part, $equals + 1));
            }
        }

        return $fields;
    }

    private static function withoutComments(string $wikitext): string
    {
        return (string) preg_replace('/<!--.*?(?:-->|\z)/su', '', $wikitext);
    }
}
