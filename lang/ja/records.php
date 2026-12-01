<?php

declare(strict_types=1);

// 学習記録（SQL）の画面の文言（docs/screens/SCR-05_records.md 4章・6.4）
return [
    'too_long' => 'SQL が長すぎます（:max 文字まで）。',
    'unsafe_connection' => '読み取り専用の接続の設定が正しくないため、実行しませんでした。',
    'unavailable' => '読み取り専用の接続につなげませんでした。DB が起動しているか、php artisan migrate を実行したかを確かめてください。',
    'notes' => [
        'read_only' => '読み取り専用のため、データの変更はできません。',
        'timeout' => ':seconds 秒以内に終わらなかったため、中止しました。',
        'syntax' => 'SELECT などの読み取りの文を、1つだけ書いてください。',
        'line' => '行番号は、入力した SQL の行より 1 つ大きくなります。',
    ],
    'truncated' => ':max 行を超えたため、最初の :max 行だけ表示しています。',
];
