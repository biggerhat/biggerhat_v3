<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;

    /** A search term from the query string: a single piece of text, never an array (`?name[]=x`), which would be a TypeError. */
    protected function searchTerm(\Illuminate\Http\Request $request, string $key = 'name'): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
