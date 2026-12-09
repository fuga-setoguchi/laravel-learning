<?php

declare(strict_types=1);

namespace App\Search;

use App\Support\Markdown;
use Illuminate\Support\HtmlString;

/**
 * 検索の抜き出しと強調（docs/screens/SCR-06_search.md 4.2）。DB を使わない純粋なクラス。
 *
 * 強調は、文を「キーワードに一致する部分」と「それ以外」に分け、それぞれをエスケープしてから
 * 一致する部分だけを <mark> で囲む（利用者の入力と教材の文を、HTML として解釈させないため）。
 */
final class SnippetBuilder
{
    /** キーワードの前に残す文字数 */
    public const int BEFORE = 30;

    /** キーワードの後に残す文字数 */
    public const int AFTER = 50;

    /** 抜き出す最大の数 */
    public const int MAX_SNIPPETS = 3;

    private const string ELLIPSIS = '…';

    /** 本文の Markdown から、記号を取り除き、空白を1つにまとめた「本文の文字」を作る */
    public function plainText(string $markdown): string
    {
        $text = html_entity_decode(strip_tags(Markdown::toHtml($markdown)->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * キーワードが現れた数と、前後を抜き出して強調した文（最大3か所）
     *
     * @param  list<string>  $keywords
     * @return array{count: int, snippets: list<HtmlString>}
     */
    public function snippets(string $text, array $keywords): array
    {
        $matches = $this->matches($text, $keywords);
        $length = mb_strlen($text);

        // キーワードの前後の範囲を作り、重なる範囲は1つにまとめる
        $ranges = [];
        foreach ($matches as [$start, $matchLength]) {
            $from = max(0, $start - self::BEFORE);
            $to = min($length, $start + $matchLength + self::AFTER);

            $last = array_key_last($ranges);
            if ($last !== null && $from <= $ranges[$last][1]) {
                $ranges[$last][1] = max($ranges[$last][1], $to);
            } else {
                $ranges[] = [$from, $to];
            }
        }

        $snippets = [];
        foreach (array_slice($ranges, 0, self::MAX_SNIPPETS) as [$from, $to]) {
            $html = $this->highlight(mb_substr($text, $from, $to - $from), $keywords)->toHtml();
            $snippets[] = new HtmlString(
                ($from > 0 ? self::ELLIPSIS : '').$html.($to < $length ? self::ELLIPSIS : '')
            );
        }

        return ['count' => count($matches), 'snippets' => $snippets];
    }

    /**
     * キーワードを <mark> で囲む。大文字・小文字を区別せず、元の文字のまま囲む
     *
     * @param  list<string>  $keywords
     */
    public function highlight(string $text, array $keywords): HtmlString
    {
        if ($keywords === []) {
            return new HtmlString(e($text));
        }

        // 長いキーワードを先に試し、短いキーワードがその一部だけを強調しないようにする
        usort($keywords, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $pattern = '/('.implode('|', array_map(static fn (string $keyword): string => preg_quote($keyword, '/'), $keywords)).')/iu';

        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return new HtmlString(e($text));
        }

        $html = '';
        foreach ($parts as $index => $part) {
            // preg_split の区切り（キーワードに一致した部分）は奇数番目に入る
            $html .= $index % 2 === 1 ? '<mark>'.e($part).'</mark>' : e($part);
        }

        return new HtmlString($html);
    }

    /**
     * キーワードが現れた位置（文字単位）と長さを、前から順に返す
     *
     * @param  list<string>  $keywords
     * @return list<array{0: int, 1: int}>
     */
    private function matches(string $text, array $keywords): array
    {
        $matches = [];
        foreach ($keywords as $keyword) {
            $keywordLength = mb_strlen($keyword);
            $offset = 0;
            while (($position = mb_stripos($text, $keyword, $offset)) !== false) {
                $matches[] = [$position, $keywordLength];
                $offset = $position + $keywordLength;
            }
        }

        usort($matches, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $matches;
    }
}
