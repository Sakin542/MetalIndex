<?php

namespace App\Services\Map\Places;

/** An outside service that finds places by name. It gets the search text and nothing else. */
interface PlaceSearch
{
    /**
     * @return list<array{name: string, detail: string, latitude: float, longitude: float, bounds: array{float, float, float, float}|null}>
     *
     * @throws PlaceSearchFailed
     */
    public function find(string $text): array;

    /** Must be shown beside the results; NULL: this search is switched off. */
    public function attribution(): ?string;
}
