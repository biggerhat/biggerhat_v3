<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class WishlistUpdateItemRequest extends FormRequest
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
            'notes' => 'nullable|string|max:500',
            'priority' => 'required|integer|between:0,3',
        ];
    }
}
