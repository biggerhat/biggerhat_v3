<?php

namespace App\Support\Tabletop;

use Illuminate\Validation\Rule;

/**
 * Structured effects on an ability, action or trigger: what the tabletop acts on, next to the card text (which stays the source of truth
 * for people). A list of small typed entries; docs/plans/vtt-terrain-and-rules.md has the reasoning.
 *
 * - `hand_size`: `delta` (-3..3, not 0) to a maximum hand size, for `applies_to` `self` (the player whose crew has the card) or `opponent`.
 *   `stacks` false (the default): of several such effects only the strongest counts; true: they add.
 * - `ignores_terrain`: the terrain `traits` a model ignores, for `scope` `always`, one `activation` or one `action`.
 * - `speed`: `delta` (-4..4, not 0) to the model's Sp for `scope` always, one `activation` or one `action`, `during` a `walk`, a `charge`
 *   or `both`. The board adds it to the move's Sp (engaged halving is applied after).
 * - `ignores_movement`: what a move passes that is not terrain, `passes` `models` and/or `vertical` (climbing and falling), for `scope`. The
 *   board shows it as a reminder on the move (it does not measure models or height itself).
 * - `creates_terrain`: an area of `radius` inches around the model that is terrain with `traits`; `friendly_immune` says friendly models
 *   are unaffected.
 *
 * Effects are resolved when a crew changes and stored on the token (never read from card rows while playing), so this class only defines,
 * validates and cleans the shape.
 */
class Effects
{
    public const HAND_SIZE = 'hand_size';

    public const IGNORES_TERRAIN = 'ignores_terrain';

    public const CREATES_TERRAIN = 'creates_terrain';

    public const SPEED = 'speed';

    public const IGNORES_MOVEMENT = 'ignores_movement';

    public const TYPES = [self::HAND_SIZE, self::IGNORES_TERRAIN, self::CREATES_TERRAIN, self::SPEED, self::IGNORES_MOVEMENT];

    public const DURING = ['both', 'walk', 'charge'];

    public const PASSES = ['models', 'vertical'];

    public const APPLIES_TO = ['self', 'opponent'];

    public const SCOPES = ['always', 'activation', 'action'];

    public const MAX_PER_CARD = 8;

    /** @var array<string, list<string>> The keys each type keeps, in the order they are stored. */
    private const KEYS = [
        self::HAND_SIZE => ['type', 'delta', 'applies_to', 'stacks'],
        self::IGNORES_TERRAIN => ['type', 'traits', 'scope'],
        self::CREATES_TERRAIN => ['type', 'radius', 'traits', 'friendly_immune'],
        self::SPEED => ['type', 'delta', 'scope', 'during'],
        self::IGNORES_MOVEMENT => ['type', 'passes', 'scope'],
    ];

    /**
     * Validation rules for a card's `effects` field.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $traits = TerrainDefaults::TRAITS;

        return [
            'effects' => ['nullable', 'array', 'max:'.self::MAX_PER_CARD],
            'effects.*' => ['array'],
            'effects.*.type' => ['required', 'string', Rule::in(self::TYPES)],
            'effects.*.delta' => [
                'required_if:effects.*.type,'.self::HAND_SIZE.','.self::SPEED, 'nullable', 'integer', 'not_in:0',
                // hand size moves by up to 3, Sp by up to 4
                function (string $attribute, mixed $value, \Closure $fail) {
                    $limit = request()->input(preg_replace('/delta$/', 'type', $attribute)) === self::SPEED ? 4 : 3;
                    if (is_numeric($value) && abs((int) $value) > $limit) {
                        $fail("The change must be between -{$limit} and {$limit}.");
                    }
                },
            ],
            'effects.*.applies_to' => ['required_if:effects.*.type,'.self::HAND_SIZE, 'nullable', 'string', Rule::in(self::APPLIES_TO)],
            'effects.*.stacks' => ['nullable', 'boolean'],
            'effects.*.during' => ['required_if:effects.*.type,'.self::SPEED, 'nullable', 'string', Rule::in(self::DURING)],
            'effects.*.passes' => ['required_if:effects.*.type,'.self::IGNORES_MOVEMENT, 'nullable', 'array', 'min:1', 'max:'.count(self::PASSES)],
            'effects.*.passes.*' => ['string', Rule::in(self::PASSES), 'distinct'],
            'effects.*.scope' => ['required_if:effects.*.type,'.self::IGNORES_TERRAIN.','.self::SPEED.','.self::IGNORES_MOVEMENT, 'nullable', 'string', Rule::in(self::SCOPES)],
            'effects.*.traits' => ['required_if:effects.*.type,'.self::IGNORES_TERRAIN.','.self::CREATES_TERRAIN, 'nullable', 'array', 'min:1', 'max:'.count($traits)],
            'effects.*.traits.*' => ['string', Rule::in($traits), 'distinct'],
            'effects.*.radius' => ['required_if:effects.*.type,'.self::CREATES_TERRAIN, 'nullable', 'numeric', 'between:0.5,12'],
            'effects.*.friendly_immune' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The effects as they are stored: only the keys a type knows, in a fixed order, with defaults filled (`stacks` false,
     * `friendly_immune` false) and the traits in one order. Null when there are none. Safe to call on anything.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function clean(mixed $effects): ?array
    {
        if (! is_array($effects)) {
            return null;
        }

        $clean = [];
        foreach ($effects as $effect) {
            if (! is_array($effect) || ! in_array($effect['type'] ?? null, self::TYPES, true)) {
                continue;
            }
            $row = [];
            foreach (self::KEYS[$effect['type']] as $key) {
                $row[$key] = match ($key) {
                    'delta' => (int) ($effect['delta'] ?? 0),
                    'radius' => round((float) ($effect['radius'] ?? 0), 1),
                    'stacks', 'friendly_immune' => filter_var($effect[$key] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'traits' => self::traits($effect['traits'] ?? []),
                    'passes' => array_values(array_intersect(self::PASSES, array_map('strval', is_array($effect['passes'] ?? null) ? $effect['passes'] : []))),
                    'during' => in_array($effect['during'] ?? null, self::DURING, true) ? $effect['during'] : 'both',
                    default => $effect[$key] ?? null,
                };
            }
            $clean[] = $row;
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * What the admin editor offers: the types with their labels, and the allowed values.
     *
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'types' => [
                ['value' => self::HAND_SIZE, 'label' => 'Hand size'],
                ['value' => self::IGNORES_TERRAIN, 'label' => 'Ignores terrain'],
                ['value' => self::CREATES_TERRAIN, 'label' => 'Creates terrain around the model'],
                ['value' => self::SPEED, 'label' => 'Changes Sp (movement speed)'],
                ['value' => self::IGNORES_MOVEMENT, 'label' => 'Moves through models or ignores height'],
            ],
            'during' => [
                ['value' => 'both', 'label' => 'A Walk or a Charge'],
                ['value' => 'walk', 'label' => 'A Walk only'],
                ['value' => 'charge', 'label' => 'A Charge only'],
            ],
            'passes' => [
                ['value' => 'models', 'label' => 'Other models'],
                ['value' => 'vertical', 'label' => 'Vertical distance (climbing and falling)'],
            ],
            'applies_to' => [
                ['value' => 'self', 'label' => 'The player who has this'],
                ['value' => 'opponent', 'label' => 'Their opponent'],
            ],
            'scopes' => [
                ['value' => 'always', 'label' => 'Always'],
                ['value' => 'activation', 'label' => 'During its activation'],
                ['value' => 'action', 'label' => 'During this action only'],
            ],
            'traits' => TerrainDefaults::TRAITS,
            'max' => self::MAX_PER_CARD,
        ];
    }

    /**
     * @return list<string>
     */
    private static function traits(mixed $traits): array
    {
        $known = array_values(array_intersect(TerrainDefaults::TRAITS, array_map('strval', is_array($traits) ? $traits : [])));

        return $known;
    }
}
