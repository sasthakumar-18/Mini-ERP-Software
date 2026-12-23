<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function listView(Request $request, string $indexView, string $resultsView, array $data): View
    {
        if ($request->ajax() || $request->headers->get('X-List-Partial') === '1') {
            return view($resultsView, $data);
        }

        return view($indexView, $data);
    }
}
