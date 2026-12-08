<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Search\LessonSearcher;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SCR-06 検索（docs/screens/SCR-06_search.md）。
 * 検索は状態を変えないため GET で受け取る（?q=）。探すのは App\Search に任せる。
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, LessonSearcher $searcher): View
    {
        $query = $request->query('q');
        // 前後の空白（全角を含む）を取り除く
        $query = is_string($query) ? mb_trim($query) : '';

        $hits = null;
        $error = null;
        if (mb_strlen($query) > LessonSearcher::MAX_LENGTH) {
            $error = __('search.too_long', ['max' => LessonSearcher::MAX_LENGTH]);
        } elseif ($query !== '') {
            $hits = $searcher->search($searcher->keywords($query));
        }

        return view('search', [
            'query' => $query,
            'hits' => $hits,
            'error' => $error,
            'maxLength' => LessonSearcher::MAX_LENGTH,
        ]);
    }
}
