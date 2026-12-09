<?php

declare(strict_types=1);

use App\Search\SnippetBuilder;

// docs/tests/SCR-06_test.md（抜き出しと強調）

it('SCR-06-T17 本文の文字は、Markdown の記号を除き、空白を1つにまとめる', function (): void {
    expect((new SnippetBuilder)->plainText("## 見出し\n\n**太字**の サービスコンテナ"))->toBe('見出し 太字の サービスコンテナ');
});

it('SCR-06-T18 キーワードの前30文字・後50文字を抜き出し、切った側に「…」を付ける', function (): void {
    $builder = new SnippetBuilder;
    $text = str_repeat('あ', 40).'鍵'.str_repeat('い', 60);

    $snippet = $builder->snippets($text, ['鍵'])['snippets'][0]->toHtml();

    expect($snippet)->toBe('…'.str_repeat('あ', 30).'<mark>鍵</mark>'.str_repeat('い', 50).'…');

    // 本文の先頭・末尾まで届いたときは、その側に「…」を付けない
    expect($builder->snippets('あ鍵い', ['鍵'])['snippets'][0]->toHtml())->toBe('あ<mark>鍵</mark>い');
});

it('SCR-06-T19 近い一致は1つにまとめ、抜き出しは最大3か所、数はすべて数える', function (): void {
    $gap = str_repeat('。', 100);
    $text = '鍵と鍵'.$gap.'鍵'.$gap.'鍵'.$gap.'鍵';

    $result = (new SnippetBuilder)->snippets($text, ['鍵']);

    expect($result['count'])->toBe(5)
        ->and($result['snippets'])->toHaveCount(3)
        ->and($result['snippets'][0]->toHtml())->toStartWith('<mark>鍵</mark>と<mark>鍵</mark>');
});

it('SCR-06-T20 すべてのキーワードを、大文字・小文字を区別せず、元の文字のまま強調する', function (): void {
    expect((new SnippetBuilder)->highlight('Route と Container', ['route', 'CONTAINER'])->toHtml())
        ->toBe('<mark>Route</mark> と <mark>Container</mark>');
});

it('SCR-06-T21 強調の外も中も、エスケープして表示する', function (): void {
    expect((new SnippetBuilder)->highlight('<b>A&B</b> の <i>', ['<i>'])->toHtml())
        ->toBe('&lt;b&gt;A&amp;B&lt;/b&gt; の <mark>&lt;i&gt;</mark>');
});
