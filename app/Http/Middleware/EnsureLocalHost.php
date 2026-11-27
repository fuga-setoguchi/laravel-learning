<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Host が 127.0.0.1 / localhost でないリクエストを 400 にする（docs/02_architecture.md 6章）。
 *
 * DNS リバインディング（外部のサイトのドメインを 127.0.0.1 に向け直し、ブラウザ経由で
 * 画面の内容を読む手口）を防ぐ。Laravel の trustHosts() は APP_ENV=local では効かないため、自前で確かめる。
 */
final class EnsureLocalHost
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // ポートを除いたホスト名（getHost() は信頼するホストの設定がないと検証しないため、ヘッダーから読む）
        $host = strtolower((string) preg_replace('/:\d+\z/', '', (string) $request->headers->get('host')));

        /** @var list<string> $allowed */
        $allowed = config()->array('learning.allowed_hosts');

        abort_unless(in_array($host, $allowed, true), Response::HTTP_BAD_REQUEST);

        return $next($request);
    }
}
