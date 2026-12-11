# Laravel学習アプリ

[![CI](https://github.com/stgcfg/laravel-learning/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/stgcfg/laravel-learning/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13.46-FF2D20?logo=laravel&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-18-4169E1?logo=postgresql&logoColor=white)
![Pest](https://img.shields.io/badge/Pest-5.3-F472B6)
![Larastan](https://img.shields.io/badge/Larastan-level%20max-2563EB)

Laravelの概念・設計判断・ベストプラクティスを、想起練習と分散学習で身につけるための自分専用の教材アプリ。ローカル環境でのみ使う。

- 計画・設計: [docs/](docs/)（[プロジェクト計画書](docs/00_project-plan.md)から読む）
- 教材: `content/`（[教材フォーマット仕様書](docs/04_content-format.md)）

> [!WARNING]
> `content/` の教材は、Claude Code（AI）が生成した個人の学習用のものです。誤りや古い情報を含む可能性があり、正確さは保証しません。正しい情報は、各レッスンの出典に書いた [Laravel 公式ドキュメント](https://laravel.com/docs) で確かめてください。

## 必要なもの

PHP 8.4 以上（pdo_pgsql）、Composer、Docker（DBの PostgreSQL のみ）。Node.js は不要。

## 使い方

```bash
composer setup   # 初回のみ。依存関係、.env、DBの起動、マイグレーション
make start       # DBを起動して、サーバーを起動する → http://127.0.0.1:8000
make check       # 整形チェック・静的解析・テスト（DBの起動が必要）
make             # コマンドの一覧
```

開発中の動作確認は、開発用DB（`learning_dev`）を使う `make serve-dev`（:8001）で行う。初回の準備:

```bash
cp .env.dev.example .env.dev && php artisan key:generate --env=dev && php artisan migrate --env=dev
```

## 学習記録を守る

学習記録は、PostgreSQL のデータベース `learning` にある。次のコマンドは記録を消すため実行しない。

- `docker compose down -v`、`docker volume rm laravel-learning-pgdata`、`docker volume prune -a`
- 学習用DBでの `migrate:fresh` などの作り直し（`LEARNING_DB_PROTECTED=true` で禁止している）
- `php artisan config:cache`（テストが学習用DBに向く）

バックアップは `make backup`（週1回と `migrate` の前）。DBの分け方・復元の手順は [方式設計書 4章](docs/02_architecture.md) を参照。

## ライセンス

[MIT License](LICENSE)
