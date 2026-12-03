<?php

namespace App\Rules;

use App\Enums\ReleaseStatusEnum;
use App\Support\ReleaseStatus\ReleaseAudience;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * The given id (or list of ids) must not point at game content the person cannot see: Beta without beta access, or a Spoiler the public API
 * did not ask for. `exists:` checks the table directly, so on its own it would let someone put a card they cannot see into a crew by guessing its id.
 * An id that does not exist at all is left to the `exists` rule.
 */
class VisibleReleaseContent implements ValidationRule
{
    /** @param  class-string<Model>  $model */
    public function __construct(private readonly string $model) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $value, 'is_numeric'))));
        if ($ids === []) {
            return;
        }

        $audience = app(ReleaseAudience::class);
        $hidden = [];
        if (! $audience->canSeeBeta()) {
            $hidden[] = ReleaseStatusEnum::Beta->value;
        }
        if (! $audience->canSeeSpoiler()) {
            $hidden[] = ReleaseStatusEnum::Spoiler->value;
        }
        if ($hidden === []) {
            return;
        }

        if ($this->model::query()->withoutGlobalScopes()->whereIn('id', $ids)->whereIn('release_status', $hidden)->exists()) {
            $fail('That includes content you do not have access to.');
        }
    }
}
