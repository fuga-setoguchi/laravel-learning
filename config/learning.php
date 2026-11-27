<?php

declare(strict_types=1);

return [

    /*
    | 教材フォルダ（docs/04_content-format.md）
    */
    'content_path' => base_path('content'),

    /*
    | 学習用DBの保護（docs/02_architecture.md 4章）
    | true のとき migrate:fresh などの記録を消すコマンドを禁止する。
    | 設定漏れで記録が消えないよう、既定は true（開発用・テスト用で明示的に false にする）。
    */
    'db_protected' => (bool) env('LEARNING_DB_PROTECTED', true),

    /*
    | 出典リンクの実在確認で読む、公式ドキュメントの原稿の場所（docs/commands/CMD-02_lessons-check-sources.md 3章）
    | この後ろに /{バージョン}/{ページ}.md を付けて取得する
    */
    'docs_source_base' => 'https://raw.githubusercontent.com/laravel/docs',

    /*
    | 学習記録（SQL）の上限（docs/screens/SCR-05_records.md 6章）
    */
    'records' => [
        'connection' => 'pgsql_reader',
        'timeout_ms' => 5000,
        'max_rows' => 500,
        'max_length' => 4000,
    ],

    /*
    | 受け付けるホスト名（docs/02_architecture.md 6章）。ポートは問わない。
    | これ以外の Host のリクエストは 400 にする（DNS リバインディング対策）
    */
    'allowed_hosts' => ['127.0.0.1', 'localhost'],

];
