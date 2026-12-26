<?php

declare(strict_types=1);

namespace Magna\Admin\Resources\Media;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Magna\Admin\Resources\MediaResource;
use Magna\Media\Media;

class EditMedia extends EditRecord
{
    protected static string $resource = MediaResource::class;

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->after(fn (Media $record) => MediaResource::dispatchDeleted($record)),
            RestoreAction::make(),
        ];
    }
}
