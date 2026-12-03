<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Several items of one wishlist at once (remove them, or move them to the collection). */
class WishlistItemIdsRequest extends FormRequest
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
            'item_ids' => 'required|array|min:1|max:200',
            'item_ids.*' => 'integer',
        ];
    }
}
