<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Marker;
use Illuminate\Http\Request;

class MarkerAPIController extends Controller
{
    public function view(Request $request)
    {
        $name = $this->searchTerm($request);

        return Marker::whereSearch('name', $name)->limit(50)->get()->map(function (Marker $marker) {
            $marker->description = str_replace(['{{', '}}'], '**', $marker->description);

            return $marker;
        });
    }
}
