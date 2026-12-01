<?php

declare(strict_types=1);

use App\Enums\ReviewResult;
use App\Records\SampleQueries;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

// docs/tests/SCR-05_test.md
// テストの行は RefreshDatabase のトランザクションの中で作られ、読み取り専用の接続からは見えないため、
// テーブルの行を使わずに確かめられる SQL を使う

afterEach(function (): void {
    DB::purge('pgsql_reader');
});

function runSql(string $sql): TestResponse
{
    return test()->get(route('records', ['sql' => $sql]))->assertOk();
}

/**
 * 結果の表から、列名と値を取り出す
 *
 * @return array{columns: list<string>, rows: list<list<string>>}
 */
function resultTable(TestResponse $response): array
{
    $document = HTMLDocument::createFromString($response->getContent() ?: '', LIBXML_NOERROR);
    $columns = [];
    foreach ($document->querySelectorAll('section[aria-label="結果"] thead th') as $th) {
        $columns[] = $th->textContent;
    }
    $rows = [];
    foreach ($document->querySelectorAll('section[aria-label="結果"] tbody tr') as $tr) {
        $cells = [];
        foreach ($tr->querySelectorAll('td') as $td) {
            $cells[] = $td->textContent;
        }
        $rows[] = $cells;
    }

    return ['columns' => $columns, 'rows' => $rows];
}

/** テーブルと列の一覧の HTML 要素を取り出す */
function schemaPanel(TestResponse $response): Element
{
    $document = HTMLDocument::createFromString($response->getContent() ?: '', LIBXML_NOERROR);
    $panel = $document->querySelector('section[aria-labelledby="records-schema-title"]');
    expect($panel)->not->toBeNull();

    return $panel;
}

it('SCR-05-T01 sql がなければ、入力欄・サンプルのクエリ・テーブルと列を表示し、結果は表示しない', function (): void {
    $this->get(route('records'))
        ->assertOk()
        ->assertSee('<textarea', false)
        ->assertSee('実行する')
        ->assertSee('<details open class="records-samples">', false)
        ->assertSee('サンプルのクエリ')
        ->assertSee('テーブルと列')
        ->assertDontSee('aria-label="結果"', false);
});

it('SCR-05-T02 SELECT の列名と値と行数を表示する', function (): void {
    $response = runSql("SELECT 1 AS a, 'x' AS b");

    expect(resultTable($response))->toBe(['columns' => ['a', 'b'], 'rows' => [['1', 'x']]]);
    $response->assertSee('1 行');
});

it('SCR-05-T03 0行でも列名を表示する', function (): void {
    $response = runSql('SELECT 1 AS a WHERE false');

    expect(resultTable($response))->toBe(['columns' => ['a'], 'rows' => []]);
    $response->assertSee('0 行');
});

it('SCR-05-T04 同じ名前の列も両方表示する', function (): void {
    expect(resultTable(runSql('SELECT 1 AS id, 2 AS id')))->toBe(['columns' => ['id', 'id'], 'rows' => [['1', '2']]]);
});

it('SCR-05-T05 NULL と真偽値を表示する', function (): void {
    $response = runSql('SELECT NULL AS n, true AS t, false AS f');

    expect(resultTable($response)['rows'])->toBe([['NULL', 'true', 'false']]);
    $response->assertSee('class="records-null"', false);
});

it('SCR-05-T06 上限を超えた行は 500 行だけ表示し、終わりのない SELECT もすぐ返る', function (string $sql): void {
    $started = microtime(true);
    $response = runSql($sql);

    expect(resultTable($response)['rows'])->toHaveCount(500)
        ->and(microtime(true) - $started)->toBeLessThan(4.0);
    $response->assertSee('500 行を超えたため、最初の 500 行だけ表示しています。');
})->with([
    '600行' => ['SELECT g FROM generate_series(1, 600) AS g'],
    '終わりのない SELECT' => ['WITH RECURSIVE t(n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM t) SELECT n FROM t'],
]);

it('SCR-05-T07 末尾の ; や -- コメントがあっても実行できる', function (string $sql): void {
    expect(resultTable(runSql($sql))['rows'])->toBe([['1']]);
})->with([
    '末尾の ;' => ["SELECT 1 AS a;\n"],
    '末尾のコメント' => ['SELECT 1 AS a -- コメント'],
]);

it('SCR-05-T08 実行後も、入力欄に実行した SQL が入っている', function (): void {
    runSql('SELECT 1 AS a')->assertSee('>SELECT 1 AS a</textarea>', false);
});

it('SCR-05-T09 SELECT 以外の文はエラーになり、テーブルは変わらない', function (string $sql): void {
    runSql($sql)
        ->assertSee('role="alert"', false)
        ->assertSee('SELECT などの読み取りの文を、1つだけ書いてください。');

    expect(Schema::hasTable('review_logs'))->toBeTrue()
        ->and(Schema::hasTable('t'))->toBeFalse();
})->with([
    "INSERT INTO chapters (id, title) VALUES (99, 'x')",
    "UPDATE chapters SET title = 'x'",
    'DELETE FROM review_logs',
    'TRUNCATE review_logs',
    'DROP TABLE review_logs',
    'CREATE TABLE t (id int)',
    'SET statement_timeout = 0',
    'COMMIT',
    'DO $$ BEGIN END $$',
]);

it('SCR-05-T10 複数の文はエラーになる', function (): void {
    runSql('SELECT 1; DELETE FROM review_logs')->assertSee('role="alert"', false);

    expect(Schema::hasTable('review_logs'))->toBeTrue();
});

it('SCR-05-T11 サーバー上のファイルは読めない', function (): void {
    runSql("SELECT pg_read_file('/etc/passwd')")
        ->assertSee('permission denied')
        ->assertSee('読み取り専用のため、データの変更はできません。');
});

it('SCR-05-T12 読み取り専用のユーザーで実行され、スーパーユーザーではない', function (): void {
    $response = runSql('SELECT current_user AS u, r.rolsuper AS s FROM pg_roles r WHERE r.rolname = current_user');

    expect(resultTable($response)['rows'])->toBe([['learning_reader', 'false']]);
});

it('SCR-05-T13 時間の上限を超えると中止する', function (): void {
    config(['learning.records.timeout_ms' => 200]);

    runSql('SELECT pg_sleep(1)')
        ->assertSee('canceling statement due to statement timeout')
        ->assertSee('0.2 秒以内に終わらなかったため、中止しました。');
});

it('SCR-05-T14 長すぎる SQL は実行しない', function (): void {
    runSql('SELECT '.str_repeat('1', 3994))
        ->assertSee('SQL が長すぎます（4000 文字まで）。')
        ->assertDontSee('<table', false);
});

it('SCR-05-T15 構文の誤りは PostgreSQL の文言を表示し、接続先の情報は表示しない', function (): void {
    runSql('SELEC 1')
        ->assertSee('syntax error')
        ->assertDontSee('learning_reader')
        ->assertDontSee(config()->string('database.connections.pgsql_reader.password'))
        ->assertDontSee('user_query');
});

it('SCR-05-T16 列名と値をエスケープして表示する', function (): void {
    runSql("SELECT '<script>alert(1)</script>' AS \"<b>x</b>\"")
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<b>x</b>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('SCR-05-T17 サンプルのクエリはすべて実行でき、見出しが実行のリンクになっている', function (): void {
    $page = $this->get(route('records'));

    foreach (SampleQueries::all() as $sample) {
        $page->assertSee(e(route('records', ['sql' => $sample->sql])), false)
            ->assertSee($sample->title);

        runSql($sample->sql)->assertDontSee('role="alert"', false);
    }
});

it('SCR-05-T18 テーブルと列を、学習記録のテーブルを先にして、短い型名で表示する', function (): void {
    $text = schemaPanel($this->get(route('records')))->textContent;

    expect($text)->toContain('review_logs')
        ->toContain('answered_on date')
        ->toContain('question_id varchar')
        ->not->toContain('migrations')
        ->and(strpos($text, 'review_logs'))->toBeLessThan(strpos($text, 'chapters'));
});

it('SCR-05-T19 外部キーの列に参照先を表示する', function (): void {
    expect(schemaPanel($this->get(route('records')))->textContent)->toContain('→ questions.id');
});

it('SCR-05-T20 列挙値の列に取りうる値を表示する', function (): void {
    expect(schemaPanel($this->get(route('records')))->textContent)->toContain(implode(' | ', ReviewResult::values()));
});

it('SCR-05-T21 実行した後の画面にも、テーブルと列を表示する', function (): void {
    expect(schemaPanel(runSql('SELECT 1 AS a'))->textContent)->toContain('review_logs');
});

it('SCR-05-T22 読み取り専用のユーザー自体に、書き込みや危険な操作の権限がない', function (string $sql): void {
    $reader = DB::connection('pgsql_reader');
    // 読み取り専用のトランザクションのエラーで、権限の誤りが隠れないようにする
    $reader->statement('SET SESSION CHARACTERISTICS AS TRANSACTION READ WRITE');
    $reader->statement('SET default_transaction_read_only = off');

    try {
        $reader->statement($sql);
        $this->fail("権限のエラーになりませんでした: {$sql}");
    } catch (QueryException $e) {
        expect($e->errorInfo[0] ?? null)->toBe('42501');
    }

    expect(Schema::hasTable('review_logs'))->toBeTrue()
        ->and(Schema::hasTable('t'))->toBeFalse();
})->with([
    "INSERT INTO chapters (id, title) VALUES (99, 'x')",
    "UPDATE chapters SET title = 'x'",
    'DELETE FROM review_logs',
    'TRUNCATE review_logs',
    'CREATE TABLE t (id int)',
    'DROP TABLE review_logs',
    "COPY (SELECT 1) TO PROGRAM 'true'",
    "SELECT pg_read_file('/etc/hostname')",
]);

it('SCR-05-T23 接続の設定がスーパーユーザーや別の DB なら、実行しない', function (string $case): void {
    config($case === 'superuser'
        ? [
            'database.connections.pgsql_reader.username' => config('database.connections.pgsql.username'),
            'database.connections.pgsql_reader.password' => config('database.connections.pgsql.password'),
        ]
        : ['database.connections.pgsql_reader.database' => 'postgres']);

    runSql('SELECT 1 AS a')
        ->assertSee('読み取り専用の接続の設定が正しくないため、実行しませんでした。')
        ->assertDontSee('<table', false);
})->with(['superuser', 'database']);

it('SCR-05-T24 行番号が出るエラーには、1つずれる旨を添える', function (): void {
    runSql("SELECT 1 AS a\nFROM no_such_table")
        ->assertSee('LINE 3')
        ->assertSee('行番号は、入力した SQL の行より 1 つ大きくなります。');
});

it('SCR-05-T25 テーブルごとにたためて、学習記録のテーブルだけ最初から開いている', function (): void {
    $panel = schemaPanel($this->get(route('records')));
    $open = [];
    foreach ($panel->querySelectorAll('details') as $details) {
        $summary = $details->querySelector('summary')?->textContent ?? '';
        $open[$summary] = $details->hasAttribute('open');
    }

    expect($open)->toMatchArray([
        'review_logs（11）' => true,
        'review_states（6）' => true,
        'lesson_progress（4）' => true,
        'chapters（5）' => false,
        'questions（12）' => false,
    ]);
});

it('SCR-05-T26 名前だけでは意味が分からない列に、説明を表示する', function (): void {
    $panel = schemaPanel($this->get(route('records')));

    expect($panel->textContent)->toContain('段階（1〜6）。次の復習まで 1・3・7・14・30・60 日');

    // 説明のない列（review_logs.id）には、説明の行がない
    foreach ($panel->querySelectorAll('li') as $item) {
        if (str_starts_with(trim($item->textContent), 'id integer')) {
            expect($item->querySelector('.records-column-description'))->toBeNull();
        }
    }
});

it('SCR-05-T27 段階ごとの問題数は、段階1〜6 と次の復習までの日数を、問題がない段階も含めて返す', function (): void {
    $sample = collect(SampleQueries::all())->firstOrFail(fn ($sample): bool => str_starts_with($sample->title, '段階'));

    expect(resultTable(runSql($sample->sql)))->toBe([
        'columns' => ['段階', '次の復習まで（日）', '問題数'],
        'rows' => [['1', '1', '0'], ['2', '3', '0'], ['3', '7', '0'], ['4', '14', '0'], ['5', '30', '0'], ['6', '60', '0']],
    ]);
});

it('SCR-05-T28 テーブル名・列名・参照先は、クリックでコピーするボタンになっている', function (): void {
    $response = $this->get(route('records'));
    $panel = schemaPanel($response);
    $copies = [];
    foreach ($panel->querySelectorAll('button[data-copy]') as $button) {
        $copies[] = $button->getAttribute('data-copy');
    }

    expect($copies)->toContain('review_logs', 'answered_on', 'questions.id')
        ->not->toContain('date', 'varchar');

    $response->assertSee(asset('js/records-copy.js'), false)
        ->assertSee('id="records-copy-status"', false)
        ->assertSee('role="status"', false);

    // ほかの画面では、コピーのスクリプトを読み込まない
    $this->get(route('home'))->assertDontSee('records-copy.js');
});

it('SCR-05-T29 SQL を実行したときは、実行した時刻を表示する', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:15:30', 'Asia/Tokyo'));

    runSql('SELECT 1 AS a')->assertSee('09:15:30 に実行しました');
    runSql('SELEC 1')->assertSee('09:15:30 に実行しました');

    $this->get(route('records'))->assertDontSee('に実行しました');
    runSql('SELECT '.str_repeat('1', 3994))->assertDontSee('に実行しました');
});

it('SCR-05-T30 読み取り専用の接続につなげないときも、画面はエラーにせず、理由だけを表示する', function (): void {
    config(['database.connections.pgsql_reader.password' => 'wrong-password']);

    foreach ([$this->get(route('records')), runSql('SELECT 1 AS a')] as $response) {
        $response->assertOk()
            ->assertSee('読み取り専用の接続につなげませんでした。')
            ->assertDontSee('learning_reader')
            ->assertDontSee('に実行しました');
    }
});
