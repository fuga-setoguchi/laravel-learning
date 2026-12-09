<?php

declare(strict_types=1);

namespace App\Search;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Support\HtmlString;

/**
 * 読むだけの画面で、本文の HTML の中のキーワードを <mark> で囲む（docs/screens/SCR-03_lesson.md 7.1）。
 * DB を使わない純粋なクラス。
 *
 * HTML パーサーで読み、文字の部分（テキストノード）だけを <mark> の要素に置き換える。
 * タグや属性は変えず、文字列をつなげて HTML を作らないため、エスケープの誤りが起きない。
 */
final class HtmlHighlighter
{
    /** 本文の最初の一致に付ける id（検索結果のリンクの #search-hit で、ここまで移る） */
    public const string FIRST_HIT_ID = 'search-hit';

    /**
     * @param  list<string>  $keywords
     */
    public function highlight(HtmlString $html, array $keywords): HtmlString
    {
        $keywords = array_values(array_filter($keywords, static fn (string $keyword): bool => $keyword !== ''));
        if ($keywords === []) {
            return $html;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html->toHtml().'</body></html>', LIBXML_NOERROR);
        $body = $document->body;
        if ($body === null) {
            return $html;
        }

        // 長いキーワードを先に試し、短いキーワードがその一部だけを強調しないようにする
        usort($keywords, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $pattern = '/('.implode('|', array_map(static fn (string $keyword): string => preg_quote($keyword, '/'), $keywords)).')/iu';

        $first = true;
        foreach ($this->textNodes($body) as $text) {
            $parts = preg_split($pattern, $text->data, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($parts === false || count($parts) === 1) {
                continue;
            }

            $nodes = [];
            foreach ($parts as $index => $part) {
                if ($index % 2 === 0) {
                    if ($part !== '') {
                        $nodes[] = $document->createTextNode($part);
                    }

                    continue;
                }

                // preg_split の区切り（キーワードに一致した部分）は奇数番目に入る
                $mark = $document->createElement('mark');
                $mark->textContent = $part;
                if ($first) {
                    $mark->setAttribute('id', self::FIRST_HIT_ID);
                    $first = false;
                }
                $nodes[] = $mark;
            }

            $text->replaceWith(...$nodes);
        }

        return new HtmlString($body->innerHTML);
    }

    /**
     * 強調の対象にする文字の部分を、本文の順に集める。<pre> の中は対象にしない
     * （コードの色付けがブラウザでコードを作り直すときに <mark> を消してしまうため）
     *
     * @return list<Text>
     */
    private function textNodes(Node $node): array
    {
        $texts = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $texts[] = $child;
            } elseif ($child instanceof Element && $child->localName !== 'pre') {
                array_push($texts, ...$this->textNodes($child));
            }
        }

        return $texts;
    }
}
