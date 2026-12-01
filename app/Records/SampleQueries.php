<?php

declare(strict_types=1);

namespace App\Records;

use App\Review\ReviewScheduler;

/**
 * 学習記録の画面のサンプルのクエリ（docs/screens/SCR-05_records.md 5章）。
 * 今のテーブルの定義で実行できることを、テスト（SCR-05-T17）で確かめる。
 * 「今日」は Asia/Tokyo の日付で数える（DB のタイムゾーンによらないよう、now() から求める）
 */
final class SampleQueries
{
    /** @return list<SampleQuery> */
    public static function all(): array
    {
        // 段階と次の復習までの日数は、復習の計算と同じ値を使う（二重に書かない）
        $stages = implode(', ', array_map(
            static fn (int $stage, int $days): string => "({$stage}, {$days})",
            array_keys(ReviewScheduler::INTERVALS),
            ReviewScheduler::INTERVALS,
        ));

        // 列名は、結果の表で分かるよう日本語の別名を付ける（"..." で囲むと日本語も列名にできる）
        return [
            new SampleQuery('日ごとの回答数と正答率（直近14日）', <<<'SQL'
                SELECT answered_on AS "回答日",
                       count(*) AS "回答数",
                       round(100.0 * count(*) FILTER (WHERE result IN ('correct', 'remembered')) / count(*), 1) AS "正答率（%）"
                FROM review_logs
                WHERE answered_on >= (now() AT TIME ZONE 'Asia/Tokyo')::date - 13
                GROUP BY answered_on
                ORDER BY answered_on DESC
                SQL),
            new SampleQuery('問題の種類ごとの正答率', <<<'SQL'
                SELECT q.type AS "種類",
                       count(*) AS "回答数",
                       round(100.0 * count(*) FILTER (WHERE l.result IN ('correct', 'remembered')) / count(*), 1) AS "正答率（%）"
                FROM review_logs l
                JOIN questions q ON q.id = l.question_id
                GROUP BY q.type
                ORDER BY q.type
                SQL),
            new SampleQuery('よく間違える問題（上位10問）', <<<'SQL'
                SELECT q.id AS "問題",
                       q.lesson_id AS "レッスン",
                       left(q.prompt, 40) AS "問題文（先頭40文字）",
                       count(*) AS "間違えた回数"
                FROM review_logs l
                JOIN questions q ON q.id = l.question_id
                WHERE l.result IN ('incorrect', 'forgot')
                GROUP BY q.id, q.lesson_id, q.prompt
                ORDER BY count(*) DESC, q.id
                LIMIT 10
                SQL),
            new SampleQuery('段階（復習の間隔）ごとの問題数', <<<SQL
                SELECT s.stage AS "段階",
                       s.interval_days AS "次の復習まで（日）",
                       count(q.id) AS "問題数"
                FROM (VALUES {$stages}) AS s(stage, interval_days)
                LEFT JOIN review_states r ON r.stage = s.stage
                LEFT JOIN questions q ON q.id = r.question_id AND q.retired_at IS NULL
                    AND EXISTS (SELECT 1 FROM lessons l WHERE l.id = q.lesson_id AND l.retired_at IS NULL)
                GROUP BY s.stage, s.interval_days
                ORDER BY s.stage
                SQL),
            // 期限を過ぎた問題は今日の行にまとめる（ホームの「今日の復習」とそろえる）。再出題は予定ではないため含めない
            new SampleQuery('今後7日間の復習予定（期限を過ぎた分は今日に含める。再出題は含まない）', <<<'SQL'
                SELECT greatest(r.next_review_on, (now() AT TIME ZONE 'Asia/Tokyo')::date) AS "復習日",
                       count(*) AS "問題数"
                FROM review_states r
                JOIN questions q ON q.id = r.question_id AND q.retired_at IS NULL
                JOIN lessons l ON l.id = q.lesson_id AND l.retired_at IS NULL
                WHERE r.next_review_on <= (now() AT TIME ZONE 'Asia/Tokyo')::date + 6
                GROUP BY 1
                ORDER BY 1
                SQL),
            new SampleQuery('章ごとのレッスンの完了数', <<<'SQL'
                SELECT c.id AS "章",
                       c.title AS "章のタイトル",
                       count(l.id) AS "レッスン数",
                       count(p.lesson_id) AS "完了数"
                FROM chapters c
                LEFT JOIN lessons l ON l.chapter_id = c.id AND l.retired_at IS NULL
                LEFT JOIN lesson_progress p ON p.lesson_id = l.id
                WHERE c.retired_at IS NULL
                GROUP BY c.id, c.title
                ORDER BY c.id
                SQL),
        ];
    }
}
