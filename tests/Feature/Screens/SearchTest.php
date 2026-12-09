<?php

declare(strict_types=1);

use App\Models\Chapter;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\ValueObjects\Choice;
use App\ValueObjects\PreQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// docs/tests/SCR-06_test.md（画面）
// キーワードは、ファクトリが作る英語の文と重ならない日本語にする

/** 章 $chapter の $position 番目に、タイトルと本文を指定したレッスンを作る */
function searchLesson(int $chapter, int $position, string $title, string $body, bool $completed = true): Lesson
{
    $chapterModel = Chapter::query()->find($chapter) ?? Chapter::factory()->create(['id' => $chapter, 'title' => "第{$chapter}章のタイトル"]);
    $lesson = Lesson::factory()->for($chapterModel)->create(['position' => $position, 'title' => $title, 'body' => $body]);
    if ($completed) {
        LessonProgress::factory()->for($lesson)->create();
    }

    return $lesson;
}

function search(string $query): TestResponse
{
    return test()->get(route('search', ['q' => $query]))->assertOk();
}

/**
 * 結果のボックスのリンク先（並び順のまま）
 *
 * @return list<string>
 */
function resultLinks(TestResponse $response): array
{
    preg_match_all('/<a href="([^"]+)" class="search-result">/', $response->getContent() ?: '', $matches);

    return array_map(static fn (string $href): string => html_entity_decode($href), $matches[1]);
}

it('SCR-06-T01 キーワードがなければ、入力欄だけを表示する', function (string $query): void {
    $this->get(route('search', $query === '' ? [] : ['q' => $query]))
        ->assertOk()
        ->assertSee('type="search"', false)
        ->assertSee('<button type="submit">検索</button>', false)
        ->assertDontSee('件のレッスン')
        ->assertDontSee('class="search-result"', false);
})->with(['', ' 　 ']);

it('SCR-06-T02 本文にキーワードを含むレッスンだけを表示する', function (): void {
    $hit = searchLesson(1, 1, 'レッスン甲', '本文に結合の話がある。');
    searchLesson(1, 2, 'レッスン乙', '関係のない本文。');

    $response = search('結合')
        ->assertSee('「結合」 1 件のレッスン')
        ->assertSee('value="結合"', false)
        ->assertSee('<mark>結合</mark>', false);

    expect(resultLinks($response))->toHaveCount(1)
        ->and(resultLinks($response)[0])->toStartWith(route('lessons.view', $hit));
});

it('SCR-06-T03 タイトルだけに一致したら、タイトルを強調し、か所と抜き出しは出さない', function (): void {
    searchLesson(1, 1, '依存の注入とは', '関係のない本文。');

    search('注入')
        ->assertSee('依存の<mark>注入</mark>とは', false)
        ->assertDontSee('か所')
        ->assertDontSee('class="search-result-snippet"', false);
});

it('SCR-06-T04 大文字・小文字を区別しない', function (): void {
    searchLesson(1, 1, 'ルーティング', "```php\nRoute::get('/', fn () => 'x');\n```");

    expect(resultLinks(search('route')))->toHaveCount(1);
});

it('SCR-06-T05 空白で区切ったキーワードは、すべてを含むレッスンだけ', function (): void {
    $both = searchLesson(1, 1, '両方', '結合と解決の話。');
    searchLesson(1, 2, '片方', '結合だけの話。');

    foreach (['結合 解決', '結合　解決'] as $query) {
        $links = resultLinks(search($query));
        expect($links)->toHaveCount(1)
            ->and($links[0])->toStartWith(route('lessons.view', $both));
    }
});

it('SCR-06-T06 カリキュラムの順に並べる', function (): void {
    $third = searchLesson(3, 1, '三', '共通語');
    $first = searchLesson(1, 2, '一', '共通語');
    $second = searchLesson(2, 1, '二', '共通語');

    $links = array_map(static fn (string $url): string => explode('?', $url)[0], resultLinks(search('共通語')));

    expect($links)->toBe([route('lessons.view', $first), route('lessons.view', $second), route('lessons.view', $third)]);
});

it('SCR-06-T07 章のタイトル・想起カード・問題・事前の問いは検索しない', function (): void {
    $lesson = searchLesson(1, 1, 'レッスン', '関係のない本文。');
    $lesson->chapter->update(['title' => '章だけの言葉']);
    Question::factory()->for($lesson)->create(['prompt' => '問題だけの言葉', 'answer' => '答えだけの言葉']);
    $lesson->update(['pre_question' => new PreQuestion('事前の問いだけの言葉', [new Choice('a', 'x'), new Choice('b', 'y')], 'a', '解説')]);

    foreach (['章だけの言葉', '問題だけの言葉', '答えだけの言葉', '事前の問いだけの言葉'] as $query) {
        expect(resultLinks(search($query)))->toBe([]);
    }
});

it('SCR-06-T08 引退したレッスンと、引退した章のレッスンは検索しない', function (): void {
    searchLesson(1, 1, '引退したレッスン', '引退語')->update(['retired_at' => now()]);
    searchLesson(2, 1, '引退した章のレッスン', '引退語')->chapter->update(['retired_at' => now()]);

    expect(resultLinks(search('引退語')))->toBe([]);
});

it('SCR-06-T09 Markdown の記号やリンクの URL の中だけの一致は、結果に出さない', function (): void {
    searchLesson(1, 1, 'リンクのあるレッスン', '[出典](https://laravel.com/docs/13.x/container) を読む。');

    expect(resultLinks(search('https')))->toBe([]);
});

it('SCR-06-T10 % と _ はワイルドカードにせず、文字として探す', function (): void {
    $percent = searchLesson(1, 1, '割合', '達成率は100%です。');
    searchLesson(1, 2, '数', '100点です。');
    $underscore = searchLesson(1, 3, '変数', '変数 a_b を使う。');
    searchLesson(1, 4, '別の変数', '変数 axb を使う。');

    expect(resultLinks(search('100%')))->toHaveCount(1)
        ->and(resultLinks(search('100%'))[0])->toStartWith(route('lessons.view', $percent))
        ->and(resultLinks(search('a_b')))->toHaveCount(1)
        ->and(resultLinks(search('a_b'))[0])->toStartWith(route('lessons.view', $underscore));
});

it('SCR-06-T11 未完了のレッスンにだけ「未受講」を表示する', function (): void {
    searchLesson(1, 1, '受講済み', '共通語');
    searchLesson(1, 2, '未完了', '共通語', completed: false);

    $content = search('共通語')->getContent() ?: '';

    expect(substr_count($content, '>未受講<'))->toBe(1)
        ->and(strpos($content, '未受講'))->toBeGreaterThan(strpos($content, '受講済み'));
});

it('SCR-06-T12 ボックスは読むだけの画面へのリンクで、本文で一致したら本文の最初の一致へ移る', function (): void {
    $body = searchLesson(1, 1, 'レッスン', '本文に a-b がある。');
    $title = searchLesson(1, 2, 'タイトルの a-b', '関係のない本文。');

    expect(resultLinks(search('a-b')))->toBe([
        route('lessons.view', ['lesson' => $body, 'q' => 'a-b']).'#search-hit',
        route('lessons.view', ['lesson' => $title, 'q' => 'a-b']),
    ]);
});

it('SCR-06-T13 一致がなければ、見つからなかったと表示する', function (): void {
    searchLesson(1, 1, 'レッスン', '本文。');

    search('存在しない言葉')->assertSee('「存在しない言葉」を含むレッスンは見つかりませんでした。');
});

it('SCR-06-T14 長すぎるキーワードは検索しない', function (): void {
    search(str_repeat('あ', 101))
        ->assertSee('キーワードが長すぎます（100 文字まで）。')
        ->assertDontSee('件のレッスン');
});

it('SCR-06-T15 キーワードと本文の HTML はエスケープする', function (): void {
    searchLesson(1, 1, 'レッスン', '本文に <script> と書く。');

    search('<script>')
        ->assertSee('<mark>&lt;script&gt;</mark>', false)
        // レイアウトにはハイライト用の <script> があるため、教材の文のまわりで確かめる
        ->assertDontSee('<mark><script></mark>', false)
        ->assertDontSee('本文に <script>', false)
        ->assertSee('value="&lt;script&gt;"', false);
});

it('SCR-06-T16 レッスンの件数によらず、クエリ数は一定', function (): void {
    $countQueries = function (int $lessons): int {
        foreach (range(1, $lessons) as $position) {
            searchLesson(9, $position, "レッスン{$position}", '共通語', completed: $position % 2 === 0);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        search('共通語');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        Lesson::query()->where('chapter_id', 9)->each(static function (Lesson $lesson): void {
            LessonProgress::query()->where('lesson_id', $lesson->id)->delete();
            $lesson->delete();
        });

        return $count;
    };

    expect($countQueries(2))->toBe($countQueries(5));
});
