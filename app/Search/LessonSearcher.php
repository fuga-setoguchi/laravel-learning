<?php

declare(strict_types=1);

namespace App\Search;

use App\Models\Lesson;
use Illuminate\Database\Eloquent\Builder;

/**
 * レッスンのタイトルと本文の検索（docs/screens/SCR-06_search.md 6章）。
 *
 * DB の部分一致（ILIKE）で候補を絞り、PHP で「本文の文字」に対して確かめ直す。
 * 日本語は PostgreSQL の全文検索で単語に分けられないため使わない。
 */
final class LessonSearcher
{
    public const int MAX_LENGTH = 100;

    public function __construct(private SnippetBuilder $snippets) {}

    /**
     * 入力をキーワードに分ける（半角・全角の空白で区切り、同じものは1つにまとめる）
     *
     * @return list<string>
     */
    public function keywords(string $query): array
    {
        $parts = preg_split('/[\s　]+/u', $query, -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : array_values(array_unique($parts));
    }

    /**
     * すべてのキーワードを含むレッスンを、カリキュラムの順に返す
     *
     * @param  list<string>  $keywords
     * @return list<SearchHit>
     */
    public function search(array $keywords): array
    {
        if ($keywords === []) {
            return [];
        }

        $query = Lesson::query()
            ->active()
            ->whereHas('chapter', static fn (Builder $chapter) => $chapter->whereNull('retired_at'))
            ->with(['chapter', 'progress'])
            ->inCurriculumOrder();

        foreach ($keywords as $keyword) {
            $pattern = '%'.self::escapeLike($keyword).'%';
            $query->where(static fn (Builder $lesson) => $lesson->where('title', 'ilike', $pattern)->orWhere('body', 'ilike', $pattern));
        }

        $hits = [];
        foreach ($query->get() as $lesson) {
            $hit = $this->hit($lesson, $keywords);
            if ($hit !== null) {
                $hits[] = $hit;
            }
        }

        return $hits;
    }

    /**
     * 本文の Markdown の記号やリンクの URL の中だけで一致したものを除くため、本文の文字で確かめ直す（6.2 の 3）
     *
     * @param  list<string>  $keywords
     */
    private function hit(Lesson $lesson, array $keywords): ?SearchHit
    {
        $text = $this->snippets->plainText($lesson->body);
        $inBody = [];

        foreach ($keywords as $keyword) {
            $foundInBody = mb_stripos($text, $keyword) !== false;
            if (! $foundInBody && mb_stripos($lesson->title, $keyword) === false) {
                return null;
            }
            if ($foundInBody) {
                $inBody[] = $keyword;
            }
        }

        ['count' => $count, 'snippets' => $snippets] = $this->snippets->snippets($text, $keywords);

        // 読むだけの画面から検索結果に戻れるよう、キーワードも渡す（SCR-03 7章）
        $url = route('lessons.view', ['lesson' => $lesson, 'q' => implode(' ', $keywords)]);
        // 本文で一致したら、読むだけの画面の本文の最初の一致まで移る（SCR-03 7.1）
        if ($inBody !== []) {
            $url .= '#'.HtmlHighlighter::FIRST_HIT_ID;
        }

        return new SearchHit(
            $lesson,
            $this->snippets->highlight($lesson->title, $keywords),
            $count,
            $snippets,
            $lesson->progress !== null,
            $url,
        );
    }

    /** ILIKE のワイルドカード（% と _）と、エスケープ文字（\）を、ふつうの文字として扱う */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
