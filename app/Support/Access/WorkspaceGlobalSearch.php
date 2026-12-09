<?php

namespace App\Support\Access;

use App\Models\Workspace;
use Filament\Facades\Filament;
use Filament\GlobalSearch\Contracts\GlobalSearchProvider;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;

class WorkspaceGlobalSearch implements GlobalSearchProvider
{
    public function getResults(string $query): GlobalSearchResults
    {
        $results = GlobalSearchResults::make();
        $user = Filament::auth()->user();
        if (! $user) {
            return $results;
        }

        foreach (Filament::getResources() as $resource) {
            if ($user->departmentBlocks(Workspace::menuForPath($resource::getSlug())) || ! $resource::canGloballySearch()) {
                continue;
            }

            $matches = $resource::getGlobalSearchResults($query)->filter(fn (GlobalSearchResult $result) =>
                PathPermission::allows($user, (string) parse_url($result->url, PHP_URL_PATH)));
            if ($matches->isNotEmpty()) {
                $results->category($resource::getPluralModelLabel(), $matches);
            }
        }

        return $results;
    }
}
