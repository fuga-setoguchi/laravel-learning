<?php

declare(strict_types=1);

namespace App\Search;

use App\Models\Lesson;
use Illuminate\Support\HtmlString;

/** 検索の1件の結果（docs/screens/SCR-06_search.md 4.1） */
final readonly class SearchHit
{
    /**
     * @param  HtmlString  $title  キーワードを強調したタイトル
     * @param  int  $count  本文の中でキーワードが現れた数（タイトルだけで一致したときは 0）
     * @param  list<HtmlString>  $snippets  前後を抜き出して強調した文（最大3か所）
     * @param  string  $url  読むだけの画面の URL（本文で一致したときはテキストフラグメント付き）
     */
    public function __construct(
        public Lesson $lesson,
        public HtmlString $title,
        public int $count,
        public array $snippets,
        public bool $completed,
        public string $url,
    ) {}
}
