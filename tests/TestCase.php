<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * 安全装置: 設定のキャッシュなどで接続先がテスト用DB（PostgreSQL の testing）でない場合、
     * 学習用DBの記録を消さないようテストを中断する（docs/02_architecture.md 4章）。
     *
     * setUp() では RefreshDatabase が先にDBを初期化してしまうため、
     * アプリケーションの生成直後（トレイトの準備より前）に確認する。
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $config = $app->make('config');
        $connection = $config->get('database.default');
        $database = $config->get("database.connections.{$connection}.database");

        // 学習記録の SQL を実行する読み取り専用の接続も、テスト用DBにつながっていること（ENV-T04）
        $readerDatabase = $config->get('database.connections.pgsql_reader.database');

        if ($connection !== 'pgsql' || $database !== 'testing' || $readerDatabase !== 'testing') {
            throw new RuntimeException(
                'テストの接続先がテスト用DB（pgsql の testing）ではありません（'.var_export($connection, true).' / '.var_export($database, true).' / pgsql_reader: '.var_export($readerDatabase, true).'）。'
                .'php artisan config:clear を実行してから、もう一度テストしてください。'
            );
        }

        return $app;
    }
}
