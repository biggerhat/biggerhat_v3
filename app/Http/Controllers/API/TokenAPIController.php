<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Token;
use Illuminate\Http\Request;

class TokenAPIController extends Controller
{
    public function view(Request $request)
    {
        $name = $this->searchTerm($request);

        return Token::whereSearch('name', $name)->limit(50)->get();
    }
}
