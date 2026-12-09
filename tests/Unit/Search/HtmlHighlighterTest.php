<?php

declare(strict_types=1);

use App\Search\HtmlHighlighter;
use Illuminate\Support\HtmlString;

// docs/tests/SCR-06_test.md（読むだけの画面の強調）

function highlightHtml(string $html, array $keywords): string
{
    return (new HtmlHighlighter)->highlight(new HtmlString($html), $keywords)->toHtml();
}

it('SCR-06-T22 本文の文字の一致をすべて元の文字のまま強調し、最初の一致にだけ id を付ける', function (): void {
    expect(highlightHtml('<p>Route と route</p>', ['ROUTE']))
        ->toBe('<p><mark id="search-hit">Route</mark> と <mark>route</mark></p>');
});

it('SCR-06-T23 リンクの URL は変えず、リンクの文字だけを強調する', function (): void {
    expect(highlightHtml('<p><a href="https://example.com/container">container</a></p>', ['container']))
        ->toBe('<p><a href="https://example.com/container"><mark id="search-hit">container</mark></a></p>');
});

it('SCR-06-T24 コードブロックの中は強調せず、文中のコードは強調する', function (): void {
    expect(highlightHtml('<pre><code>bind()</code></pre><p><code>bind()</code> を使う</p>', ['bind']))
        ->toBe('<pre><code>bind()</code></pre><p><code><mark id="search-hit">bind</mark>()</code> を使う</p>');
});

it('SCR-06-T25 強調の前後でエスケープを保つ', function (): void {
    expect(highlightHtml('<p>&lt;b&gt; A &amp; B</p>', ['A']))
        ->toBe('<p>&lt;b&gt; <mark id="search-hit">A</mark> &amp; B</p>');
});

it('SCR-06-T26 キーワードが本文になければ、HTML は変わらない', function (): void {
    expect(highlightHtml('<p>本文</p>', ['ない']))->toBe('<p>本文</p>');
});
