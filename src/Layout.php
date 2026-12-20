<?php

namespace ErnestDefoe\Dossier;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\Fields;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * Where the admin put each module, kept in one setting:
 *
 *   {"v": 2,
 *    "main": [items], "sidebar": [items],   an item is a module key ("timeline", "fields"),
 *                                            one custom field ("field:gamertag") or a section
 *                                            of fields ({"section": "s-gaming", "title": "Gaming",
 *                                            "fields": ["gamertag", "platform"]})
 *    "hidden": [module keys],               left out of every answer; their data is kept
 *    "card": [field keys],                  on the member's card (at most 4)
 *    "post": [field keys],                  beside the member's name on their posts (at most 2)
 *    "memberReorder": false}                whether members may reorder their own main column
 *
 * The setting is cleaned on every read: unknown keys and repeats are dropped, a field sits in one
 * place at most, and a module the setting doesn't name (a fresh install, or one added since) goes
 * at the end of the main column, so nothing ever disappears by accident. "fields" holds every
 * custom field not placed on its own or in a section. A v1 setting reads as it always did.
 */
class Layout
{
    public const KEY = 'ernestdefoe-dossier.layout';

    public const ZONES = ['main', 'sidebar'];

    /** Every module, in its default place: the built-in sections, then the custom fields. */
    public const MODULES = [...Visibility::SECTIONS, 'fields'];

    public const CARD_MAX = 4;

    public const POST_MAX = 2;

    /** @var array<string, mixed>|null */
    private ?array $zones = null;

    public function __construct(protected SettingsRepositoryInterface $settings, protected Fields $fields)
    {
    }

    /**
     * @return array{main: list<string|array{section: string, title: string, fields: list<string>}>, sidebar: list<string|array{section: string, title: string, fields: list<string>}>, hidden: list<string>, card: list<string>, post: list<string>, memberReorder: bool}
     */
    public function zones(): array
    {
        return $this->zones ??= $this->normalize($this->settings->get(self::KEY));
    }

    public function shown(string $module): bool
    {
        return ! in_array($module, $this->zones()['hidden'], true);
    }

    /** @return list<Field> the fields on the member's card, in order */
    public function cardFields(): array
    {
        return $this->pick($this->zones()['card']);
    }

    /** @return list<Field> the fields beside a member's name on their posts, in order */
    public function postFields(): array
    {
        return $this->pick($this->zones()['post']);
    }

    /** @return list<string> the keys of fields placed on their own or in a section (they show even with "fields" hidden) */
    public function placedFields(): array
    {
        return self::placedIn($this->zones());
    }

    /**
     * @param array<string, mixed> $zones a cleaned layout
     * @return list<string>
     */
    public static function placedIn(array $zones): array
    {
        $keys = [];
        foreach ([...$zones['main'], ...$zones['sidebar']] as $item) {
            if (is_array($item)) {
                array_push($keys, ...$item['fields']);
            } elseif (str_starts_with($item, 'field:')) {
                $keys[] = substr($item, 6);
            }
        }

        return $keys;
    }

    /** @return list<string> the ids of the main column's items, as a member's own order names them */
    public function mainIds(): array
    {
        return array_map(fn ($item) => is_array($item) ? $item['section'] : $item, $this->zones()['main']);
    }

    /**
     * For the forum's payload: the cleaned layout, hidden modules left out.
     *
     * @return array<string, mixed>
     */
    public function __invoke(mixed $raw): array
    {
        $zones = $this->normalize($raw);
        unset($zones['hidden']);

        return $zones;
    }

    /**
     * What the admin saves is checked, not only cleaned: a card or post-header zone over its limit,
     * or holding a type that doesn't fit there, is refused with the reason.
     *
     * @return list<array{0: string, 1: array<string, mixed>}> problems as [translation key, parameters]
     */
    public function problems(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            return [['layout_invalid', []]];
        }

        $problems = [];
        foreach (['card' => [self::CARD_MAX, Field::CARD_TYPES], 'post' => [self::POST_MAX, Field::POST_TYPES]] as $zone => [$max, $types]) {
            $keys = array_values(array_unique(array_filter((array) ($decoded[$zone] ?? []), 'is_string')));
            if (count($keys) > $max) {
                $problems[] = ["layout_{$zone}_max", ['max' => $max]];
            }
            foreach ($keys as $key) {
                $field = $this->fields->byKey($key);
                if ($field && ! in_array($field->type, $types, true)) {
                    $problems[] = ["layout_{$zone}_type", ['name' => $field->name]];
                }
            }
        }

        return $problems;
    }

    /** @return array<string, mixed> */
    public function normalize(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $decoded = is_array($decoded) ? $decoded : [];
        $fields = $this->fields->all()->keyBy('key');
        $zones = ['main' => [], 'sidebar' => [], 'hidden' => [], 'card' => [], 'post' => [], 'memberReorder' => ! empty($decoded['memberReorder'])];
        $modules = [];
        $placedFields = [];
        $sections = [];

        foreach ((array) ($decoded['hidden'] ?? []) as $key) {
            if (is_string($key) && in_array($key, self::MODULES, true) && ! isset($modules[$key])) {
                $modules[$key] = true;
                $zones['hidden'][] = $key;
            }
        }

        foreach (self::ZONES as $zone) {
            foreach ((array) ($decoded[$zone] ?? []) as $item) {
                if (is_string($item) && in_array($item, self::MODULES, true) && ! isset($modules[$item])) {
                    $modules[$item] = true;
                    $zones[$zone][] = $item;
                } elseif (is_string($item) && str_starts_with($item, 'field:') && $fields->has($key = substr($item, 6)) && ! isset($placedFields[$key])) {
                    $placedFields[$key] = true;
                    $zones[$zone][] = $item;
                } elseif (is_array($item) && is_string($item['section'] ?? null) && preg_match('/^s-[a-z0-9-]{1,40}$/', $item['section']) && ! isset($sections[$item['section']])) {
                    $title = trim(mb_substr((string) ($item['title'] ?? ''), 0, 60));
                    if ($title === '') {
                        continue;
                    }
                    $in = [];
                    foreach ((array) ($item['fields'] ?? []) as $key) {
                        if (is_string($key) && $fields->has($key) && ! isset($placedFields[$key])) {
                            $placedFields[$key] = true;
                            $in[] = $key;
                        }
                    }
                    $sections[$item['section']] = true;
                    $zones[$zone][] = ['section' => $item['section'], 'title' => $title, 'fields' => $in];
                }
            }
        }

        foreach (self::MODULES as $key) {
            if (! isset($modules[$key])) {
                $zones['main'][] = $key;
            }
        }

        foreach (['card' => [self::CARD_MAX, Field::CARD_TYPES], 'post' => [self::POST_MAX, Field::POST_TYPES]] as $zone => [$max, $types]) {
            foreach (array_values(array_unique(array_filter((array) ($decoded[$zone] ?? []), 'is_string'))) as $key) {
                if (count($zones[$zone]) < $max && $fields->has($key) && in_array($fields[$key]->type, $types, true)) {
                    $zones[$zone][] = $key;
                }
            }
        }

        return $zones;
    }

    /**
     * @param list<string> $keys
     * @return list<Field>
     */
    private function pick(array $keys): array
    {
        $fields = $this->fields->all()->keyBy('key');

        return array_values(array_filter(array_map(fn (string $key) => $fields->get($key), $keys)));
    }
}
