<?php

declare(strict_types=1);

namespace App\Records;

use PDO;
use PDOException;

/**
 * 利用者が書いた SQL を、読み取り専用で実行する（docs/screens/SCR-05_records.md 6章）。
 *
 * 守りの本体は、SELECT しかできないユーザー（learning_reader）であること。
 * SELECT として包むのは、行数を DB 側で絞るためと、SELECT 以外の文を構文エラーにするための補助（6.3）。
 */
final class ReadOnlyQueryRunner
{
    public function __construct(private ReaderSession $session) {}

    /** SQL がないか空白だけなら null（実行しない） */
    public function run(string $sql): QueryResult|QueryError|null
    {
        $sql = rtrim(trim($sql), "; \t\n\r\0\x0B");
        if ($sql === '') {
            return null;
        }

        $maxLength = config()->integer('learning.records.max_length');
        if (mb_strlen($sql) > $maxLength) {
            return new QueryError(__('records.too_long', ['max' => $maxLength]), executed: false);
        }

        try {
            return $this->session->run(fn (PDO $pdo): QueryResult => $this->execute($pdo, $sql));
        } catch (ReaderUnavailable|UnsafeReaderConnection $e) {
            return new QueryError($e->getMessage(), executed: false);
        } catch (PDOException $e) {
            return $this->error($e);
        }
    }

    private function execute(PDO $pdo, string $sql): QueryResult
    {
        $maxRows = config()->integer('learning.records.max_rows');
        // 前後の改行は、末尾が -- のコメントのとき、後ろの ) と LIMIT が飲み込まれないようにするため（6.2 の 5）
        $wrapped = "SELECT * FROM (\n{$sql}\n) AS user_query LIMIT ".($maxRows + 1);

        $started = hrtime(true);
        $statement = $pdo->prepare($wrapped);
        $statement->execute();
        $milliseconds = intdiv(hrtime(true) - $started, 1_000_000);

        $columns = [];
        for ($i = 0; $i < $statement->columnCount(); $i++) {
            $meta = $statement->getColumnMeta($i);
            $columns[] = $meta === false ? '' : $meta['name'];
        }

        $rows = [];
        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $rows[] = array_map($this->format(...), $row);
        }

        $truncated = count($rows) > $maxRows;

        return new QueryResult($columns, array_slice($rows, 0, $maxRows), $truncated, $milliseconds);
    }

    /** 表示用の文字列にする。NULL は null のまま（画面で薄い色の NULL にする） */
    private function format(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => get_debug_type($value),
        };
    }

    /**
     * PostgreSQL のエラーの文言だけを表示する（6.4）。
     * 例外の文言全体には接続先や包んだ後の SQL が含まれるため、errorInfo のメッセージだけを使う
     */
    private function error(PDOException $e): QueryError
    {
        $state = $e->errorInfo[0] ?? null;
        $message = $e->errorInfo[2] ?? null;
        $message = is_string($message) && $message !== '' ? $message : (is_string($state) ? "SQLSTATE {$state}" : $e->getCode());

        $notes = [];
        $note = match ($state) {
            '25006', '42501' => __('records.notes.read_only'),
            '57014' => __('records.notes.timeout', ['seconds' => (string) round(config()->integer('learning.records.timeout_ms') / 1000, 1)]),
            '42601' => __('records.notes.syntax'),
            default => null,
        };
        if ($note !== null) {
            $notes[] = $note;
        }
        if (preg_match('/^LINE \d+:/m', (string) $message) === 1) {
            $notes[] = __('records.notes.line');
        }

        return new QueryError((string) $message, $notes);
    }
}
