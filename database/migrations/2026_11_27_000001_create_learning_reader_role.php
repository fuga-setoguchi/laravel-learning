<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 学習記録の SQL を実行する、読み取り専用のユーザー（docs/03_database.md 6章）。
 *
 * PostgreSQL のユーザーは PostgreSQL 全体で1つ。学習用・開発用・テスト用のどの DB の
 * マイグレーションでも作ろうとするため、なければ作り、あれば属性とパスワードをそろえる。
 * 権限はデータベースごとなので、このマイグレーションを実行した DB に付ける。
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = $this->role();
        $password = DB::connection()->getPdo()->quote(config()->string('database.connections.pgsql_reader.password'));
        $attributes = 'LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS CONNECTION LIMIT 20';

        $exists = DB::selectOne('SELECT 1 FROM pg_roles WHERE rolname = ?', [config()->string('database.connections.pgsql_reader.username')]) !== null;

        // DDL ではバインドが使えないため、パスワードは PDO の quote() でエスケープして埋め込む
        DB::statement(($exists ? "ALTER ROLE {$role} WITH" : "CREATE ROLE {$role}")." {$attributes} PASSWORD {$password}");

        // アプリの設定を誤っても、読み取り専用・時間の上限が効くようにする
        DB::statement("ALTER ROLE {$role} SET default_transaction_read_only = on");
        DB::statement("ALTER ROLE {$role} SET statement_timeout = '5s'");

        // SELECT だけ。これから作るテーブルにも付ける（マイグレーションを実行するユーザーが作るテーブル）
        DB::statement("GRANT USAGE ON SCHEMA public TO {$role}");
        DB::statement("GRANT SELECT ON ALL TABLES IN SCHEMA public TO {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT ON TABLES TO {$role}");
    }

    public function down(): void
    {
        // ユーザーは、ほかの DB で使っているため消さない。この DB の権限だけを取り消す
        $role = $this->role();

        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE SELECT ON TABLES FROM {$role}");
        DB::statement("REVOKE SELECT ON ALL TABLES IN SCHEMA public FROM {$role}");
        DB::statement("REVOKE USAGE ON SCHEMA public FROM {$role}");
    }

    /** SQL に埋め込むユーザー名（識別子として引用符で囲む） */
    private function role(): string
    {
        $name = config()->string('database.connections.pgsql_reader.username');

        if (preg_match('/\A[a-z_][a-z0-9_]*\z/', $name) !== 1) {
            throw new InvalidArgumentException("読み取り専用のユーザー名「{$name}」は、英小文字・数字・_ で書いてください。");
        }

        return "\"{$name}\"";
    }
};
