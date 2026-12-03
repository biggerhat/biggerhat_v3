<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class WishlistSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('wishlist'));

        return true;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => 'required|in:character,miniature,package,unit,unit_sculpt',
            'q' => 'required|string|min:2|max:60',
        ];
    }
}
