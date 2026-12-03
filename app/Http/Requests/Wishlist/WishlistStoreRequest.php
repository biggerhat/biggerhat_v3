<?php

namespace App\Http\Requests\Wishlist;

use App\Models\Wishlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class WishlistStoreRequest extends FormRequest
{
    /** A player's wishlists are a handful of shopping lists; this stops runaway creation. */
    public const MAX_PER_USER = 50;

    /**
     * Ownership and policy checks stay in the controller; this request only validates.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (Wishlist::where('user_id', $this->user()?->id)->count() >= self::MAX_PER_USER) {
                    $validator->errors()->add('name', 'You can have up to '.self::MAX_PER_USER.' wishlists.');
                }
            },
        ];
    }
}
