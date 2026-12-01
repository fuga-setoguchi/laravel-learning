<?php

declare(strict_types=1);

namespace App\Records;

use Closure;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Throwable;

/**
 * 読み取り専用の接続で処理を行う（docs/screens/SCR-05_records.md 6.2・6.3）。
 *
 * 読み取り専用のトランザクションと時間の上限をかけ、接続先を確かめてから処理を渡す。
 * 処理が終わったら、成功しても失敗しても必ずロールバックし、接続を切る。
 */
final class ReaderSession
{
    /**
     * @template T
     *
     * @param  Closure(PDO): T  $callback
     * @return T
     *
     * @throws ReaderUnavailable 読み取り専用の接続につなげなかったとき
     * @throws UnsafeReaderConnection 接続先がスーパーユーザーか、別の DB のとき
     * @throws PDOException SQL の実行に失敗したとき（PDO はエラーを例外で返す設定）
     */
    public function run(Closure $callback): mixed
    {
        $name = config()->string('learning.records.connection');
        // 列名と行を自分で読むため、Laravel の select() ではなく PDO を使う（6.2）
        try {
            $pdo = DB::connection($name)->getPdo();
        } catch (PDOException $e) {
            DB::purge($name);

            throw new ReaderUnavailable(__('records.unavailable'), previous: $e);
        }

        try {
            $pdo->beginTransaction();
            $pdo->exec('SET TRANSACTION READ ONLY');
            $pdo->exec('SET LOCAL statement_timeout = '.config()->integer('learning.records.timeout_ms'));
            $this->ensureSafe($pdo);

            return $callback($pdo);
        } finally {
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (Throwable) {
                // 接続が切れているなどでロールバックできなくても、この後で接続を切る
            }

            // 接続を切り、接続の情報も捨てる（次の実行で新しくつなぐ。disconnect だけでは PDO が空のまま残る）
            DB::purge($name);
        }
    }

    /** スーパーユーザーでないこと、ふだんの接続（pgsql）と同じ DB であることを確かめる */
    private function ensureSafe(PDO $pdo): void
    {
        $statement = $pdo->query('SELECT current_database() AS database, r.rolsuper AS superuser FROM pg_roles r WHERE r.rolname = current_user');
        $row = $statement === false ? false : $statement->fetch(PDO::FETCH_ASSOC);

        $safe = is_array($row)
            && $row['superuser'] === false
            && $row['database'] === config()->string('database.connections.pgsql.database');

        if (! $safe) {
            throw new UnsafeReaderConnection(__('records.unsafe_connection'));
        }
    }
}
