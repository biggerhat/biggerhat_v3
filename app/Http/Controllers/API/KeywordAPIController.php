<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Keyword;
use Illuminate\Http\Request;

class KeywordAPIController extends Controller
{
    public function view(Request $request)
    {
        $name = $this->searchTerm($request);

        return Keyword::standard()->with('characters.standardMiniatures')
            ->whereSearch('name', $name)
            ->limit(25)
            ->get();
    }
}
