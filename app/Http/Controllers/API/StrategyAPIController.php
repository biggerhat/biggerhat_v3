<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Strategy;
use Illuminate\Http\Request;

class StrategyAPIController extends Controller
{
    public function view(Request $request)
    {
        $name = $this->searchTerm($request);

        return Strategy::whereSearch('name', $name)->limit(50)->get();
    }
}
