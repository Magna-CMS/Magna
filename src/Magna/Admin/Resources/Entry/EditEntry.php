<?php

declare(strict_types=1);

namespace Magna\Admin\Resources\Entry;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Magna\Admin\Resources\EntryResource;
use Magna\Content\Entry;
use Magna\Content\EntryManager;
use Magna\Content\EntryStatus;
use Magna\Content\Exceptions\SchemaException;
use Magna\Content\FieldTypes\JsonField;
use Magna\Content\Models\Revision;

class EditEntry extends EditRecord
{
    protected static string $resource = EntryResource::class;

    #[Locked]
    #[Url(as: 'type')]
    public string $type = '';

    protected function resolveRecord(int|string $key): Model
    {
        $handle = EntryResource::getTypeHandleFromRequest();

        return Entry::type($handle)->findOrFail($key);
    }

    public function getTitle(): string|Htmlable
    {
        $title = $this->entry()->getAttribute('title') ?? $this->entry()->getAttribute('name');

        return 'Edit '.(is_scalar($title) ? (string) $title : 'Entry');
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var EntryManager $manager */
        $manager = app(EntryManager::class);
        $actorId = auth()->id();

        try {
            return $manager->update(
                $record instanceof Entry ? $record : $this->entry(),
                $data,
                $actorId !== null ? (string) $actorId : null,
            );
        } catch (SchemaException $e) {
            // A refused move (cycle, URL collision) is the editor's to fix,
            // not a server error: say why and keep the form open.
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    /**
     * A JSON box judges "untouched" against what it was loaded with. After a
     * Save that leaves this form open, that is what was just written, or the
     * next edit here would read as a clash with this tab's own Save.
     */
    protected function afterSave(): void
    {
        foreach ($this->form->getFlatFields(withHidden: true) as $field) {
            if ($field instanceof Hidden && str_starts_with($field->getName(), JsonField::BASELINE_PREFIX)) {
                $field->callAfterStateHydrated();
            }
        }
    }

    /**
     * The record as the Entry it always is — resolveRecord() only ever
     * builds one, but the framework hands it back as a plain Model.
     */
    private function entry(): Entry
    {
        $record = $this->getRecord();

        if (! $record instanceof Entry) {
            throw new \LogicException('EditEntry received a non-Entry record.');
        }

        return $record;
    }

    protected function getHeaderActions(): array
    {
        /** @var Entry $record */
        $record = $this->getRecord();

        return [
            // Save as draft
            Action::make('save_draft')
                ->label('Save draft')
                ->icon('heroicon-m-pencil')
                ->color('gray')
                ->action(fn () => $this->save())
                ->visible(fn (): bool => $record->status !== EntryStatus::Published),

            // Publish immediately
            Action::make('publish')
                ->label('Publish')
                ->icon('heroicon-m-arrow-up-circle')
                ->color('success')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->save();
                    app(EntryManager::class)->publish($this->entry());
                    $this->fillForm();
                })
                ->visible(fn (): bool => $record->status !== EntryStatus::Published
                    && EntryResource::canPublish($record)),

            // Schedule publishing
            Action::make('schedule')
                ->label('Schedule')
                ->icon('heroicon-m-clock')
                ->color('info')
                ->form([
                    DateTimePicker::make('publish_at')
                        ->label('Publish at')
                        ->required()
                        ->native(false)
                        ->minDate(now()),
                ])
                ->action(function (array $data): void {
                    $this->save();
                    $publishAt = Carbon::parse($data['publish_at']);
                    app(EntryManager::class)->publish($this->entry(), $publishAt);
                    $this->fillForm();
                })
                ->visible(fn (): bool => EntryResource::canPublish($record)),

            // Unpublish
            Action::make('unpublish')
                ->label('Unpublish')
                ->icon('heroicon-m-arrow-down-circle')
                ->color('warning')
                ->requiresConfirmation()
                ->action(function (): void {
                    app(EntryManager::class)->unpublish($this->entry());
                    $this->fillForm();
                })
                ->visible(fn (): bool => $record->status === EntryStatus::Published
                    && EntryResource::canPublish($record)),

            // View revisions
            Action::make('revisions')
                ->label('Revisions')
                ->icon('heroicon-m-arrows-pointing-in')
                ->color('gray')
                ->modalHeading('Revision History')
                ->modalContent(fn (): View => view('magna::admin.entry-revisions', [
                    'revisions' => Revision::historyFor($this->type, $this->entry()->id),
                ]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),

            DeleteAction::make()
                ->action(function (): void {
                    $actorId = auth()->id();
                    app(EntryManager::class)->delete($this->entry(), $actorId !== null ? (string) $actorId : null);
                })
                ->successRedirectUrl(fn (): string => $this->getRedirectUrl()),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return EntryResource::getUrl('index', ['type' => $this->type]);
    }
}
