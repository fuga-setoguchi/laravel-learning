# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Laravel学習アプリ（ローカル専用・1人利用）。Laravel 13 / PHP 8.4 / Blade / PostgreSQL 18（Docker、DBのみ）/ Pest / Larastan。Node.js は使わない。

## 必ず守ること

- 作業の前に [docs/00_project-plan.md](docs/00_project-plan.md) と、関係する設計書（`docs/`）を読む
- 設計書にない実装をしない。実装中に設計を変える場合は、先に設計書を更新する
- 設計書のID（SCR-01、CMD-01、FR-01、テストID など）をコード・テストのコメントや `it()` の説明文で引き継ぐ
- 全PHPファイルに `declare(strict_types=1)` と型宣言。Larastan は level max で、`@phpstan-ignore` やベースラインで黙らせない
- 作業の完了前に `composer lint`、`composer analyse`、`composer test` をすべて通す

## コマンド

```bash
make up                 # DB（PostgreSQL）を起動。テストの前に必要
make check              # composer lint → composer analyse → composer test
composer format         # Pint で整形（lint は pint --test）
php artisan test --filter='SCR-04-T01'           # 1つのテスト（it() の説明文の先頭がテストID）
php artisan test tests/Feature/Screens/...Test.php  # 1ファイル
php artisan test --testsuite=Environment         # Unit / Feature / Environment
make serve-dev          # 開発用DB（learning_dev）で動作確認（:8001）
make import-check       # 教材を testing DB で検証（lessons:import --dry-run）
php artisan lessons:check-sources  # 出典URLの実在確認（CMD-02、外部通信あり）
```

- `composer test` は `config:clear` してから `artisan test` を実行する。テストDBは `phpunit.xml` が `testing` に固定し、`tests/TestCase.php` の `createApplication()` が接続先を確かめる
- `make import` は学習用DB（`learning`）を変更する（バックアップしてから取り込む）。利用者が実行するもので、勝手に実行しない

## Gitの運用

- `main` に直接コミットしない。`main` から作業ブランチ（例: `feature/lessons-import`、`chore/...`、`docs/...`）を切ってコミットし、PRを作成してマージする
- プッシュとマージは利用者が行う
- CI: `.github/workflows/ci.yml`（audit・lint・analyse・test）、`sources.yml`（`content/` などの変更時と週1回、出典リンクを確認）

## 学習用DBを守る

- PostgreSQL のデータベース `learning` は学習記録そのもの。消す・作り直す操作をしない
- `migrate:fresh` などは、開発用DB（`learning_dev`、`--env=dev`）かテスト（`testing`）でのみ使う。`LEARNING_DB_PROTECTED`（`config/learning.php`、既定 true）で `AppServiceProvider` が `DB::prohibitDestructiveCommands()` を有効にしている
- `docker compose down -v`、`docker volume rm laravel-learning-pgdata`、`docker volume prune -a` を実行しない
- `php artisan config:cache` を実行しない（テストが学習用DBに向く）
- `.env` / `.env.dev` は読まない・書き換えない（変更が必要なら利用者に依頼する）

## 構成

- 処理の置き場所は [docs/02_architecture.md](docs/02_architecture.md) 3.1 に従う（Controller は薄く、ユースケースは `app/Actions`、復習の計算は `app/Review` の純粋なクラス）
  - `app/Review` の純粋なクラスは DB に触れず、`now()` も呼ばない（今日の日付は引数で受け取る）
  - 「今その問題に回答してよいか」など DB の状態に依存する判定は FormRequest ではなく Action で行う
- 画面は Blade のみ。JavaScript は、コードのハイライトと、学習記録の画面（SCR-05）のテーブル名・列名のコピー以外に使わない。状態を変える操作は POST → リダイレクト（PRG）
- 教材の流れ: `content/`（`chapters.yaml` と `chNN/lNN.md`、形式は [docs/04_content-format.md](docs/04_content-format.md)）→ `lessons:import`（CMD-01）が `app/Content` で読み込み・検証・トランザクションで DB に反映。コマンドは入出力のみで、処理は `app/Content` に置く
- 学習記録の画面（SCR-05）は利用者の SQL を、読み取り専用の接続 `pgsql_reader` で `app/Records` の `ReaderSession` 越しに実行する
- `EnsureLocalHost` ミドルウェアが Host を `127.0.0.1` / `localhost` に限る
- 設計書の対応: 画面 `docs/screens/SCR-*.md`・`LAYOUT_common.md`、コマンド `docs/commands/CMD-*.md`、DB `docs/03_database.md`、復習ロジック `docs/05_review-logic.md`、テスト `docs/tests/*_test.md`

## テスト

- 方針は [docs/tests/README.md](docs/tests/README.md)。テストIDは `{設計書ID}-T{連番2桁}`（`LOGIC-T01`、`DB-T01` など）で、`it()` の説明文の先頭に書く
- `RefreshDatabase` を使う。ただし `tests/Environment/` は `migrate:fresh` を実際に実行するため使わない
- 時刻は `travelTo()` で固定する。復習のデータは `tests/Support/ReviewFixture.php`、教材の取り込みは `tests/Fixtures/content/` と `tests/Support/ContentFixture.php` を使う
- DB の制約違反を確かめるときは、失敗する処理を `DB::transaction()`（セーブポイント）の中で実行する
