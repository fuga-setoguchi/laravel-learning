<?php

declare(strict_types=1);

namespace App\Records;

use App\Enums\QuestionType;
use App\Enums\ReviewMode;
use App\Enums\ReviewResult;
use App\Enums\SourceKind;
use App\Review\ReviewScheduler;
use PDO;

/**
 * 学習記録の画面に表示する、テーブルと列の一覧（docs/screens/SCR-05_records.md 4.1・6.5）。
 * 利用者の SQL と同じく、読み取り専用の接続で読む。
 */
final class SchemaReader
{
    /** 並び順。学習記録を先に、教材を後にする。ここにないテーブルは最後に名前順 */
    private const array ORDER = [
        'review_logs', 'review_states', 'lesson_progress',
        'chapters', 'lessons', 'questions', 'question_choices', 'lesson_sources',
    ];

    /** 最初から開いておくテーブル（学習記録） */
    private const array OPEN = ['review_logs', 'review_states', 'lesson_progress'];

    /** 表示しないテーブル */
    private const array HIDDEN = ['migrations'];

    /** 型の短い名前 */
    private const array SHORT_TYPES = [
        'character varying' => 'varchar',
        'character' => 'char',
        'timestamp without time zone' => 'timestamp',
        'timestamp with time zone' => 'timestamptz',
        'time without time zone' => 'time',
        'double precision' => 'float8',
    ];

    public function __construct(private ReaderSession $session) {}

    /**
     * @return list<TableSchema>
     *
     * @throws ReaderUnavailable
     * @throws UnsafeReaderConnection
     */
    public function tables(): array
    {
        [$columns, $references] = $this->session->run(fn (PDO $pdo): array => [
            $this->fetchAll($pdo, <<<'SQL'
                SELECT table_name, column_name, data_type
                FROM information_schema.columns
                WHERE table_schema = 'public'
                ORDER BY table_name, ordinal_position
                SQL),
            // information_schema の制約のビューは、所有者でないユーザーには中身を見せないため pg_catalog から読む（6.5）
            $this->fetchAll($pdo, <<<'SQL'
                SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name,
                       c.confrelid::regclass::text AS ref_table, af.attname AS ref_column
                FROM pg_constraint c
                JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
                JOIN pg_attribute af ON af.attrelid = c.confrelid AND af.attnum = c.confkey[1]
                WHERE c.contype = 'f' AND c.connamespace = 'public'::regnamespace
                SQL),
        ]);

        $referenceOf = [];
        foreach ($references as $row) {
            $referenceOf["{$row['table_name']}.{$row['column_name']}"] = "{$row['ref_table']}.{$row['ref_column']}";
        }

        $values = self::enumValues();
        $descriptions = self::descriptions();
        $byTable = [];
        foreach ($columns as $row) {
            if (in_array($row['table_name'], self::HIDDEN, true)) {
                continue;
            }
            $key = "{$row['table_name']}.{$row['column_name']}";
            $byTable[$row['table_name']][] = new ColumnSchema(
                $row['column_name'],
                self::SHORT_TYPES[$row['data_type']] ?? $row['data_type'],
                $referenceOf[$key] ?? null,
                $values[$key] ?? [],
                $descriptions[$key] ?? null,
            );
        }

        uksort($byTable, self::compareTables(...));

        $tables = [];
        foreach ($byTable as $name => $tableColumns) {
            $tables[] = new TableSchema((string) $name, $tableColumns, in_array($name, self::OPEN, true));
        }

        return $tables;
    }

    /**
     * 列挙値の列の取りうる値。DB の CHECK 制約と同じく、PHP の Enum から取る（6.5）
     *
     * @return array<string, list<string>>
     */
    private static function enumValues(): array
    {
        return [
            'questions.type' => QuestionType::values(),
            'review_logs.mode' => ReviewMode::values(),
            'review_logs.result' => ReviewResult::values(),
            'lesson_sources.kind' => SourceKind::values(),
        ];
    }

    /**
     * 名前だけでは意味が分からない列の説明（6.5）
     *
     * @return array<string, string>
     */
    private static function descriptions(): array
    {
        $retired = '教材から消えた日時。NULL なら有効';

        return [
            'review_states.stage' => '段階（1〜6）。次の復習まで '.implode('・', ReviewScheduler::INTERVALS).' 日。正解で1つ上がり、不正解で1に戻る',
            'review_states.next_review_on' => '次の復習日。この日以降に出題する',
            'review_states.last_reviewed_at' => '最後に段階を更新した日時（再出題の回答は含まない）',
            'review_logs.mode' => 'scheduled: 期限が来て出題 / practice: その日に間違えた問題の再出題',
            'review_logs.result' => 'correct・remembered が正解。vague は「あいまい」',
            'review_logs.choice_key' => '選んだ選択肢の記号（想起カードは NULL）',
            'review_logs.stage_before' => '回答前の段階（再出題は NULL）',
            'review_logs.stage_after' => '回答後の段階（再出題は NULL）',
            'review_logs.answered_on' => '回答した日（answered_at の日付。日ごとの集計に使う）',
            'lesson_progress.completed_at' => '初めて完了した日時（受け直しても変わらない）',
            'questions.type' => 'recall: 想起カード / choice: 選択式 / code_review: AIコードレビュー問題',
            'question_choices.key' => '選択肢の記号（a〜f）。回答履歴の choice_key と対応する',
            'lesson_sources.kind' => 'source: 出典 / reference: 補足資料',
            'chapters.retired_at' => $retired,
            'lessons.retired_at' => $retired,
            'questions.retired_at' => $retired,
        ];
    }

    private static function compareTables(string|int $a, string|int $b): int
    {
        $rank = static function (string $name): int {
            $position = array_search($name, self::ORDER, true);

            return $position === false ? count(self::ORDER) : $position;
        };

        return [$rank((string) $a), (string) $a] <=> [$rank((string) $b), (string) $b];
    }

    /**
     * 行ごとに、列名 => 値（文字列）の配列を返す
     *
     * @return list<array<string>>
     */
    private function fetchAll(PDO $pdo, string $sql): array
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            return [];
        }

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (is_array($row)) {
                $rows[] = array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $row);
            }
        }

        return $rows;
    }
}
