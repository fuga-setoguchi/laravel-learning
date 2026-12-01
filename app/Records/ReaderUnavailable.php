<?php

declare(strict_types=1);

namespace App\Records;

use RuntimeException;

/**
 * 読み取り専用の接続につなげなかった（docs/screens/SCR-05_records.md 6.4）。
 * ユーザーを作るマイグレーションの前や、DB が止まっているときに起きる。
 * 接続のエラーの文言はホスト名・ユーザー名を含むため、画面には出さない
 */
final class ReaderUnavailable extends RuntimeException {}
