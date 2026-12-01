<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Scheme;
use Illuminate\Http\Request;

class SchemeAPIController extends Controller
{
    public function view(Request $request)
    {
        $name = $this->searchTerm($request);

        return Scheme::whereSearch('name', $name)->limit(50)->get();
    }
}
