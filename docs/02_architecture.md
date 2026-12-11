# 方式設計書

作成日: 2026-11-16
ステータス: 確定（2026-11-16）
参照: [プロジェクト計画書](00_project-plan.md) / [要件定義書](01_requirements.md)

## 1. システム構成

```
┌──────────── ローカルPC ──────────────────────────────────────────┐
│                                                                 │
│  ブラウザ ──HTTP──▶ php artisan serve（Laravel / Blade）           │
│                          │                                       │
│                          │ Eloquent（127.0.0.1:5432）             │
│                          ▼                                       │
│                  ┌─ Docker: db（PostgreSQL）──────────────┐       │
│                  │  learning（学習用）                     │       │
│                  │  learning_dev（開発用） / testing（テスト用）│       │
│                  └─ 外部ボリューム laravel-learning-pgdata ─┘       │
│                                                                 │
│  content/*.md ──php artisan lessons:import──▶ learning           │
└─────────────────────────────────────────────────────────────────┘
```

- Laravelアプリ（PHPはローカルで実行）と、DockerのPostgreSQLの2つで構成する。キュー・スケジューラ・Node.jsは使わない
- PHPまでコンテナに入れない理由: 毎日の起動の手間を最小にし、PHPの実行環境を1つにするため（DBだけをDockerにする）
- リポジトリのルートがLaravelのプロジェクトルート。設計書は `docs/`、教材は `content/` に置く

## 2. 技術スタック

環境構築時（2026-11-16）に確定したバージョン。

| 領域 | 採用技術 | バージョン | 用途 |
| --- | --- | --- | --- |
| 言語 | PHP | 8.4（ローカルの版に合わせる。CIも8.4） | |
| フレームワーク | Laravel | 13.x（13.46） | |
| DB | PostgreSQL（Docker、`postgres:18`） | 18.x | 学習用・開発用・テスト用でデータベースを分ける（4章） |
| コンテナ | Docker Compose | | DBのみ（`compose.yaml`） |
| 画面 | Blade + Bladeコンポーネント | Laravel同梱 | |
| CSS | Pico CSS（classless版、`public/vendor/pico/` に同梱） | 2.1.1 | Node.jsなしで最低限の見た目を整える。Pico で足りない調整だけを `public/css/app.css` に書く |
| Markdown | league/commonmark（`Str::markdown`） | Laravel同梱 | 本文・問題文の表示 |
| front matter | league/commonmark の FrontMatterExtension + symfony/yaml（`composer require symfony/yaml` が必要） | | 教材ファイルの解析 |
| ハイライト | highlight.js（common ビルドと github / github-dark の配色。`public/vendor/highlight/` に同梱） | 11.11.1 | 本文中のコード表示 |
| コピー | 自作の小さなスクリプト（`public/js/records-copy.js`）。ブラウザの Clipboard API を使う | | 学習記録の画面（SCR-05）で、テーブル名・列名・参照先をクリックでコピーする。読み込むのはこの画面だけ |
| 静的解析 | Larastan | 3.x（level max） | `parseModelCastsMethod: true`（モデルの `casts()` の中身を読み、Enum・日付のキャスト後の型で解析する。既定では戻り値の型 `array` しか見ず、キャストが無視される） |
| 整形 | Laravel Pint | `laravel` プリセット + `declare_strict_types` | |
| テスト | Pest | 5.x | |
| CI | GitHub Actions | | |

Pico CSS と highlight.js は、バージョンを固定したファイルを公式の配布物からダウンロードして `public/vendor/` に置き、gitで管理する（Node.js不要・オフラインでも動く・CDNの改ざんの影響を受けない）。

## 3. 方式設計

### 3.1 ディレクトリ構成

Laravel標準の構成に、以下を追加する。各クラスの置き場所の判断理由も学習対象とするため、理由を併記する。

```
app/
├── Console/Commands/ImportLessonsCommand.php   # CMD-01。入出力のみ。処理は Content に委譲
├── Console/Commands/CheckLessonSourcesCommand.php  # CMD-02。入出力のみ。処理は Content に委譲
├── Console/Concerns/WritesStatusMessages.php  # コマンドの ERROR / WARN 表示。日本語の文末に「.」を足さない
├── Content/                                    # 教材の取り込み（ファイル → DB）
│   ├── ContentLoader.php                       # 教材フォルダから chapters.yaml と chNN/lNN.md を集める
│   ├── LessonFileParser.php                    # Markdown → front matter の配列 + 本文
│   ├── LessonFileValidator.php                 # 配列の検証（Laravel の Validator を使う）
│   ├── LessonFileParseException.php            # front matter を解析できない
│   ├── ContentImporter.php                     # 検証済みの教材をトランザクションでDBへ反映
│   ├── ImportResult.php / ImportCounts.php / ImportStatus.php  # 追加・更新・変更なし・引退・復活の件数と警告
│   ├── ContentValidationException.php          # 検証エラーの一覧（ファイルごと）を持つ例外
│   ├── SourceLinkChecker.php                   # 出典URLのページとアンカーの実在確認（CMD-02。DB不使用）
│   ├── SourceCheckResult.php                   # 実在確認の結果（エラー・警告・件数）
│   └── Data/ParsedLesson.php ほか              # 検証済みの教材を表す readonly クラス（ContentSet にまとめる）
├── Review/                                     # 復習のドメインロジック
│   ├── ReviewScheduler.php                     # 段階と次回の復習日の計算（純粋なクラス、DB不使用）
│   ├── ScheduledState.php / Candidate.php      # 計算結果・出題候補（readonly）
│   ├── NextQuestionPicker.php                  # 候補から次の1問を選ぶ（純粋なクラス、DB不使用）
│   ├── ReviewQueue.php                         # DBから候補を集めて NextQuestionPicker に渡す
│   ├── ReviewItem.php / RemainingCount.php     # 次に出す問題（出題の種類つき）、残り件数
│   └── ChoiceShuffler.php                      # 選択肢の決定的シャッフル
├── Actions/
│   ├── CompleteLesson.php / CompleteLessonResult.php      # レッスン完了 + 復習への登録
│   ├── RecordReviewAnswer.php / Recorded.php / Rejected.php # 回答の検証・記録・段階の更新
│   └── SubmittedAnswer.php / RejectionReason.php           # 送信された回答、記録しなかった理由
├── ValueObjects/PreQuestion.php / Choice.php   # lessons.pre_question のキャスト先
├── Casts/PreQuestionCast.php                  # PreQuestion ⇔ jsonb
├── Rules/LaravelDocsUrl.php                   # 出典URLの検証規則
├── Enums/
│   ├── QuestionType.php                        # recall / choice / code_review
│   ├── ReviewResult.php                        # remembered / vague / forgot / correct / incorrect
│   ├── Grade.php                               # pass / hold / fail（ReviewResult から変換）
│   └── ReviewMode.php                          # scheduled / practice
├── Http/
│   ├── Middleware/EnsureLocalHost.php          # Host が 127.0.0.1 / localhost でなければ 400（6章）
│   ├── Controllers/                            # HomeController, CurriculumController,
│   │                                           # LessonController, ReviewController, RecordsController, SearchController
│   └── Requests/SubmitReviewAnswerRequest.php
├── Records/                                    # 学習記録（SQL）（SCR-05）
│   ├── ReaderSession.php                       # 読み取り専用の接続で、トランザクション・時間の上限・接続先の確認・ロールバックを行う
│   ├── ReadOnlyQueryRunner.php                 # 利用者の SQL を包んで、ReaderSession の中で実行する
│   ├── QueryResult.php / QueryError.php        # 実行の結果（列名・行・上限を超えたか・時間）、エラー（SQLSTATE・文言）
│   ├── UnsafeReaderConnection.php / ReaderUnavailable.php  # 接続先がスーパーユーザー・別の DB だった、接続につなげなかった
│   ├── SchemaReader.php / TableSchema.php / ColumnSchema.php  # テーブルと列の一覧（information_schema・pg_constraint）
│   └── SampleQueries.php / SampleQuery.php     # サンプルのクエリ（見出しと SQL）
├── Search/                                     # 検索（SCR-06）
│   ├── LessonSearcher.php                      # キーワードを分け、DB で候補を絞り、PHP で確かめ直す
│   ├── SnippetBuilder.php                      # 本文の文字を作り、キーワードの前後を抜き出して強調する（純粋なクラス）
│   ├── HtmlHighlighter.php                     # 読むだけの画面で、本文の HTML の文字の部分のキーワードを <mark> で囲む（純粋なクラス）
│   └── SearchHit.php                           # 1件の結果
├── View/
│   ├── MenuItem.php                            # メニュー項目（メニュー名・ルート名・アイコン名・選択中にするルート名）
│   └── Components/Sidebar.php / Icon.php       # 左のメニュー（項目の一覧を持つ）、インラインSVGのアイコン（LAYOUT）
├── Models/                                     # Chapter, Lesson, LessonSource, Question,
│                                               # QuestionChoice, LessonProgress, ReviewState, ReviewLog
└── Support/
    ├── Markdown.php                            # Str::markdown の安全な設定をまとめる
    └── TypedArray.php                          # 配列（検証済みの教材、DBの行）から型を確かめて値を取り出す
resources/views/
├── layouts/app.blade.php                       # 共通レイアウト（左のメニュー + 本文。docs/screens/LAYOUT_common.md）
├── components/                                 # lesson-header（レッスンの見出しと段階）、markdown、lesson-sources（対象バージョンと出典）、code-block（コード）、review-question-source（出題中の問題のレッスン）、sidebar（左のメニュー）、icon（アイコン）
├── home.blade.php / curriculum.blade.php / records.blade.php / search.blade.php
├── lessons/{pre-question,read,recall,completed,view}.blade.php
└── review/{question,result,done}.blade.php
content/
├── chapters.yaml
└── ch01/l01.md ...
```

責務の分け方：

| 層 | 責務 | 置かないもの |
| --- | --- | --- |
| Controller | リクエストを受け、Action / ReviewQueue を呼び、ビューを返すかリダイレクトする | 段階の計算、出題順の決定、DBの更新処理 |
| FormRequest | 入力の形式の検証（値が存在するか、列挙値か） | 「今その問題に回答してよいか」の判定（DBの状態に依存するため Action で行う） |
| Action | 1つのユースケース（完了、回答）をトランザクションで実行する | HTTPに依存する処理（リダイレクト、フラッシュメッセージ） |
| Review/ の純粋なクラス | 日付と段階の計算、候補からの選択 | DBアクセス、`now()` の呼び出し（今日の日付は引数で受け取る） |
| Model | リレーション、キャスト、スコープ（`active()` など） | ユースケースの手順 |

### 3.2 ルーティング

| メソッド | パス | 名前 | 画面・処理 |
| --- | --- | --- | --- |
| GET | `/` | `home` | SCR-01 |
| GET | `/curriculum` | `curriculum` | SCR-02 |
| GET | `/lessons/{lesson}` | `lessons.show` | SCR-03 段階1 事前の問い |
| GET | `/lessons/{lesson}/read` | `lessons.read` | SCR-03 段階2 本文（`?answer=` で事前の問いの正誤を表示） |
| GET | `/lessons/{lesson}/recall` | `lessons.recall` | SCR-03 段階3 その場で思い出す |
| POST | `/lessons/{lesson}/complete` | `lessons.complete` | 完了処理 → `lessons.completed` へリダイレクト |
| GET | `/lessons/{lesson}/completed` | `lessons.completed` | SCR-03 段階4 完了 |
| GET | `/review` | `review.show` | SCR-04 次の問題 / 完了 |
| POST | `/review/answers` | `review.answers.store` | 回答の記録 → 選択式は `review.answers.show`、想起カードは `review.show` へ |
| GET | `/review/answers/{reviewLog}` | `review.answers.show` | SCR-04 正誤と解説 |
| GET | `/records` | `records` | SCR-05 学習記録（SQL）（`?sql=` で実行） |
| GET | `/search` | `search` | SCR-06 検索（`?q=` で検索） |
| GET | `/lessons/{lesson}/view` | `lessons.view` | SCR-03 読むだけの画面（検索から開く。何も記録しない） |

- `{lesson}` は文字列の教材id（`ch03-l02`）で暗黙の結合を行う。引退したレッスンは404とする（ルートモデル結合で `active()` スコープを適用する）
- 想定外のパス・存在しないidは404。Laravel標準のエラー画面を使う

### 3.3 画面の作り方

- 1操作1画面遷移。状態を変える送信はPOSTで行い、処理後はリダイレクトする（PRG）
- 状態を変えない送信（事前の問いの回答）はGETフォームとする
- 答えの開閉は `<details>` / `<summary>` で行う
- フラッシュメッセージ（`session('status')`）で、記録しなかった送信の理由などを1回だけ表示する
- CSRF対策はLaravel標準（`@csrf`）を使う

### 3.4 Markdownの表示

`App\Support\Markdown::toHtml(string): HtmlString` に集約し、以下の設定で `Str::markdown` を呼ぶ。

| 設定 | 値 | 理由 |
| --- | --- | --- |
| `html_input` | `escape` | 教材中のHTMLをそのまま出力しない（XSS防止） |
| `allow_unsafe_links` | `false` | `javascript:` などのリンクを無効化 |

本文中のフェンス付きコードブロック（```` ```php ````）は `<pre><code class="language-php">` で出力され、highlight.jsが色付けする。ハイライトが読み込めない場合もコードはそのまま読める。

### 3.5 日付と時刻

- `config/app.php` の `timezone` を `Asia/Tokyo` にする。DBの日時もAsia/Tokyoで保存する
- 日付・時刻は `CarbonImmutable` を使う（`AppServiceProvider` で `Date::use(CarbonImmutable::class)`）
- 「今日」は `today()` で取得し、Controller / Action から純粋なクラスへ引数で渡す
- テストでは `$this->travelTo()` / `freezeTime()` で時刻を固定する

### 3.6 エラー処理

| 場面 | 扱い |
| --- | --- |
| 存在しない・引退したレッスン / 回答履歴 | 404 |
| フォームの形式不正（列挙値外など） | FormRequest で 422 相当 → 直前の画面へ戻りエラー表示（通常の操作では起こらない） |
| 記録しない送信（期限前・二重送信・対象外の練習） | 記録せず `review.show` へリダイレクトし、フラッシュメッセージで理由を表示する。エラーではない |
| 取り込みの検証エラー | コマンドがファイル名・項目・理由を一覧表示し、終了コード1で終わる |

## 4. 環境とデータベース

学習記録を消さないため、1つのPostgreSQLの中で、用途ごとにデータベースを分ける。

| 用途 | 起動方法 | 環境ファイル | データベース |
| --- | --- | --- | --- |
| 学習（毎日使う） | `make start`（`docker compose up -d --wait` → `php artisan serve`） | `.env`（`APP_ENV=local`） | `learning` |
| 開発中の動作確認 | `make serve-dev`（`APP_ENV=dev php artisan serve --port=8001`）。Artisanコマンドは `--env=dev` を付ける | `.env.dev` | `learning_dev` |
| 自動テスト | `composer test` | `phpunit.xml`（`DB_CONNECTION=pgsql`、`DB_DATABASE=testing` を `force` で固定） | `testing` |

### 4.1 Docker（compose.yaml）

| 項目 | 内容 |
| --- | --- |
| サービス | `db` のみ。イメージ `postgres:18`（メジャーバージョンを固定） |
| ポート | `127.0.0.1:${FORWARD_DB_PORT:-5432}:5432`（外部から接続させない。他のプロジェクトと重なる場合は `FORWARD_DB_PORT` で変える） |
| ユーザー | `app` / `secret`（ローカル専用・外部に公開しないため固定値でよい） |
| データベースの作成 | `learning` は `POSTGRES_DB` で作る。`learning_dev` と `testing` は `docker/postgres/init/` の初期化SQLで作る（データが空の初回起動時だけ実行される） |
| データの保存先 | 外部ボリューム `laravel-learning-pgdata` を `/var/lib/postgresql` にマウントする（PostgreSQL 18 のイメージの推奨） |
| ヘルスチェック | `pg_isready` |

外部ボリューム（`external: true`）にする理由: Composeが作るボリュームは `docker compose down -v` で削除され、学習記録が消える。外部ボリュームはComposeの管理外なので、`down -v` でも削除されない。ボリュームは `composer setup` で `docker volume create laravel-learning-pgdata` により作成する（同名が既にあれば何もしない）。

### 4.2 学習用DBの保護

- アプリ固有の設定は `config/learning.php` にまとめる（`content_path`、`db_protected`）
- `.env` に `LEARNING_DB_PROTECTED=true` を設定し、`AppServiceProvider` で `DB::prohibitDestructiveCommands(config('learning.db_protected'))` を呼ぶ。これにより `migrate:fresh`・`migrate:refresh`・`migrate:reset`・`migrate:rollback`・`db:wipe` が学習用DBでは実行できない（Laravel 13.42 のソースで確認済み。テスト ENV-T01 で担保）。`config/learning.php` の既定値は `true` とし、設定漏れでも保護される側に倒す。`migrate`（追加のみ）は実行できる
- `.env.dev` と `phpunit.xml` では `LEARNING_DB_PROTECTED=false`
- `docker compose down -v`、`docker volume rm laravel-learning-pgdata`、`docker volume prune -a` を実行しない（外部ボリュームで `down -v` からは守られるが、ボリュームを直接消す操作は防げない）
- `php artisan config:cache` は使わない。設定がキャッシュされていると、テスト実行時に `phpunit.xml` の `DB_DATABASE=testing` が効かず、学習用DBに対してテストが走り記録が消える。`tests/TestCase.php` の `createApplication()` で、接続先が `pgsql` の `testing` でなければテストを中断する安全装置を入れる（`setUp()` では `RefreshDatabase` が先に動くため、アプリ生成の直後に確認する）
- `APP_ENV=dev php artisan serve` では、`serve` が子プロセスに `APP_ENV` を渡し（`ServeCommand::$passthroughVariables`）、子プロセスが `.env.dev` を読み込む（ソースで確認済み。実際の起動確認は `.env.dev` 作成後に行う）

### 4.3 バックアップ

- 手順: `docker compose exec -T db pg_dump -U app -Fc learning > <バックアップ先>/learning-YYYYMMDD.dump`（カスタム形式。DBを止めずに一貫した内容で書き出せる）
- 復元: `docker compose exec -T db pg_restore -U app -d learning --clean --if-exists < <バックアップファイル>`
- 頻度: 週1回と、`migrate` の実行前・教材の取り込み前。`make backup` で行い、`make import` は取り込みの前に自動で `make backup` を実行する
- バックアップ先: リポジトリの外（iCloud Drive など）
- 手順はREADMEに記載する

### 4.4 読み取り専用の接続（学習記録の SQL）

学習記録の画面（SCR-05）で利用者が書いた SQL は、ふだんの接続（`pgsql`、ユーザー `app`）ではなく、読み取り専用のユーザーの接続で実行する。

| 項目 | 内容 |
| --- | --- |
| 接続名 | `pgsql_reader`（`config/database.php`） |
| 接続先 | `pgsql` と同じホスト・ポート・データベース（`DB_DATABASE`）。学習用・開発用・テスト用のどれでも、その環境の DB を読む |
| ユーザー | `learning_reader`（`DB_READER_USERNAME`、`DB_READER_PASSWORD` で変えられる）。権限は [DB設計書](03_database.md) 6章 |
| 使う場所 | `App\Records` のクラスだけ。ほかの処理は `pgsql` を使う |

- テストでは、`pgsql_reader` の接続先も `testing` であることを、`tests/TestCase.php` の安全装置で確かめる（4.2）
- 既存の学習用DB・開発用DBには、`make backup` の後に `php artisan migrate`（開発用は `--env=dev`）を1回実行して、ユーザーを作る

## 5. CI（GitHub Actions）

URL短縮サービスの `ci.yml` を元に、MySQLをPostgreSQL（`postgres:18` のサービスコンテナ、データベース `testing`）に置き換え、フロントエンド・OpenAPIのジョブを除いた1ジョブとする。

| ステップ | コマンド |
| --- | --- |
| 依存関係のインストール | `composer install` |
| 依存関係の脆弱性確認 | `composer audit` |
| 整形チェック | `composer lint`（`pint --test`） |
| 静的解析 | `composer analyse`（`phpstan analyse`） |
| テスト | `composer test`（`pest`） |
| 教材の検証 | `php artisan migrate --force && php artisan lessons:import --dry-run`（`DB_DATABASE=testing`。CIの `.env` は保護が有効なため `migrate:fresh` は使えない） |

- 権限は `contents: read` のみ。actions はコミットハッシュで固定する
- 出典リンクの実在確認（CMD-02）は、外部への通信の失敗を上の結果と混ぜないよう、別のワークフロー（`sources.yml`）にする。`content/**` や確認の仕組みを変えた PR と、週1回の定期実行で動かす（詳細は [CMD-02](commands/CMD-02_lessons-check-sources.md) 6章）
- Larastanの対象は `app`、`config`、`database`、`routes`、`bootstrap/app.php`

## 6. セキュリティ設計

ローカル専用・1人利用のため、外部公開を前提とした対策（認証、レート制限、セキュリティヘッダー）は行わない。以下のみ行う。

| 対象 | 対策 |
| --- | --- |
| 教材の本文・問題文 | `html_input: escape`、`allow_unsafe_links: false`（3.4） |
| 出典URL | `https://laravel.com/docs/{version}/` で始まることを取り込み時に検証。リンクは `rel="noopener noreferrer"` で新しいタブに開く |
| Bladeの出力 | `{{ }}` でエスケープ。`{!! !!}` は `Markdown::toHtml` の戻り値（`HtmlString`）にのみ使う |
| フォーム | CSRFトークン（Laravel標準） |
| 起動 | `php artisan serve` は `127.0.0.1` でのみ待ち受ける（`--host` を変えない） |
| ホスト名 | リクエストの Host が `127.0.0.1` か `localhost`（ポートは問わない）でなければ 400 にする（`App\Http\Middleware\EnsureLocalHost`、すべての画面に適用。許可するホスト名は `config/learning.php` の `allowed_hosts`）。DNS リバインディング（外部のサイトのドメインを 127.0.0.1 に向け直し、ブラウザ経由で画面の内容を読む手口）を防ぐ。Laravel の `trustHosts()` は `APP_ENV=local` では効かない（`TrustHosts::shouldSpecifyTrustedHosts()`）ため、自前のミドルウェアにする |
| 外部ファイル | CSS・JSは同梱し、外部から読み込まない |
| 学習記録の SQL | SELECT しかできない専用のユーザー（`learning_reader`）・読み取り専用のトランザクション・必ずロールバック・1回に1文・時間の上限で実行する（[SCR-05](screens/SCR-05_records.md) 6.3） |

## 7. 実装の順序

計画書 10章の「実装」を以下の順で行う。各ステップでテストとLarastanを通してから次へ進む。

1. 環境構築: Laravelプロジェクト作成、Pint・Larastan・Pest・CI設定、Docker（PostgreSQL）、データベースの分離と保護（4章）
2. DB: マイグレーション、モデル、ファクトリ
3. 教材の取り込み: CMD-01（パーサ → 検証 → 取り込み）とテスト用の教材フィクスチャ
4. 復習ロジック: ReviewScheduler、NextQuestionPicker、ChoiceShuffler（単体テスト）
5. レッスン受講: SCR-03、CompleteLesson
6. 復習: SCR-04、ReviewQueue、RecordReviewAnswer
7. ホーム・カリキュラム: SCR-01、SCR-02
8. 第1章の教材を生成して取り込み、学習を始める
