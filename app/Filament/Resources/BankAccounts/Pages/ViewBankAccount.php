<?php

declare(strict_types=1);

namespace App\Filament\Resources\BankAccounts\Pages;

use App\Bank\UploadHandler;
use App\Filament\Resources\BankAccounts\BankAccountResource;
use App\Models\BankAccount;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Storage;

final class ViewBankAccount extends ViewRecord
{
    protected static string $resource = BankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('upload')
                ->label(__('upload'))
                ->icon('heroicon-o-arrow-up-circle')
                ->form([
                    FileUpload::make('file')
                        ->acceptedFileTypes(['text/plain', 'text/csv'])
                        ->disk('local')
                        ->visibility('private'),
                    Textarea::make('text'),
                ])
                ->action(function (array $data, BankAccount $bankAccount): void {
                    $contents = $data['text'];

                    $path = $data['file'];

                    if ($path) {
                        $contents = Storage::disk('local')->get($path);
                    }

                    if ( ! $contents) {
                        Notification::make()
                            ->title('No contents given')
                            ->danger()
                            ->send();

                        return;
                    }

                    try {
                        $result = new UploadHandler($bankAccount)->uploadText($contents);
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Bank import failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title("Uploaded {$result->count} bank transactions")
                        ->success()
                        ->send();
                }),
            Action::make('compare')
                ->label(__('compare'))
                ->icon('heroicon-o-scale')
                ->url(fn (BankAccount $bankAccount) => route('filament.finance.resources.bank-accounts.compare', $bankAccount)),
        ];
    }
}
