<?php

namespace App\Filament\Resources\JobCostingResource\Pages;

use App\Filament\Resources\JobCostingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListJobCostings extends ListRecords
{
    protected static string $resource = JobCostingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
