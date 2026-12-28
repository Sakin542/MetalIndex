<?php

namespace App\Services\Map\Places;

/** MAP_SEARCH_PROVIDER is empty: nothing leaves the application. */
final class NoPlaceSearch implements PlaceSearch
{
    public function find(string $text): array
    {
        return [];
    }

    public function attribution(): ?string
    {
        return null;
    }
}
