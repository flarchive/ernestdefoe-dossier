<?php

namespace ErnestDefoe\Dossier\Fields;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Collection;

/**
 * The admin's custom fields, in their order. Kept in the cache, so reading
 * them costs no query; the field resource forgets them on every change.
 */
class Fields
{
    private const CACHE_KEY = 'ernestdefoe-dossier.fields';

    /** @var Collection<int, Field>|null */
    private ?Collection $fields = null;

    public function __construct(protected Cache $cache)
    {
    }

    /** @return Collection<int, Field> */
    public function all(): Collection
    {
        return $this->fields ??= Field::hydrate($this->cache->rememberForever(
            self::CACHE_KEY,
            fn () => Field::query()->orderBy('position')->orderBy('id')->get()->map(fn (Field $f) => $f->getAttributes())->all()
        ));
    }

    public function byKey(string $key): ?Field
    {
        return $this->all()->firstWhere('key', $key);
    }

    public function forget(): void
    {
        $this->fields = null;
        $this->cache->forget(self::CACHE_KEY);
    }
}
