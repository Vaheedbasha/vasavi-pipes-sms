<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\DemoDataManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/** Admin-only system settings (notifications, retention). Mail delivery stays off until mail is configured. */
class SystemSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration & Control';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'System Settings';

    protected static ?string $slug = 'settings';

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.system-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill([
            'company_name' => Setting::get('company_name'),
            'notify_low_stock' => Setting::get('notify_low_stock') === '1',
            'notification_email' => Setting::get('notification_email'),
            'email_notifications_enabled' => Setting::get('email_notifications_enabled') === '1',
            'fy_start_month' => Setting::int('fy_start_month', 4),
            'recycle_retention_days' => Setting::int('recycle_retention_days', 30),
            'backup_retention_days' => Setting::int('backup_retention_days', 14),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Company')->schema([
                TextInput::make('company_name')->required()->maxLength(120),
            ]),
            Section::make('Financial year')->schema([
                Select::make('fy_start_month')->label('Financial year starts in')->native(false)->required()
                    ->options(collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all())
                    ->helperText('Default April (1 April – 31 March). Used by all report financial-year filters.'),
            ]),
            Section::make('Notifications')
                ->description('In-app (bell) notifications are always on. Email delivery is pending mail configuration, so it stays off until a mail provider is set up.')
                ->schema([
                    Toggle::make('notify_low_stock')->label('Alert Admins when stock falls to its minimum'),
                    TextInput::make('notification_email')->label('Notification email address')->email()->maxLength(190),
                    Toggle::make('email_notifications_enabled')->label('Also send notifications by email')->helperText('Requires mail to be configured in the server environment.'),
                ])->columns(2),
            Section::make('Retention')->schema([
                TextInput::make('recycle_retention_days')->label('Keep Recycle Bin items (days)')->numeric()->minValue(1)->maxValue(365)->required(),
                TextInput::make('backup_retention_days')->label('Keep backups (days)')->numeric()->minValue(1)->maxValue(365)->required(),
            ])->columns(2),
        ]);
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('backupNow')->label('Run backup now')->icon('heroicon-o-circle-stack')->color('gray')->requiresConfirmation()
                ->modalDescription('Creates a full database and uploads backup on the configured backup disk (latest: '.(BackupService::latest() ?? 'none yet').').')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    $r = BackupService::run();
                    Notification::make()->success()->title('Backup created')->body($r['name'])->send();
                }),
            Action::make('loadDemo')->label('Load demo data')->icon('heroicon-o-beaker')->color('gray')
                ->disabled(fn () => DemoDataManager::loadBlockedReason() !== null)
                ->tooltip(fn () => DemoDataManager::loadBlockedReason())
                ->modalHeading('Load demo data')
                ->modalDescription('Fills the EMPTY system with fictional items, suppliers, departments, machines and posted transactions so you can try every screen and report. It also creates a demo Stores Operator login. Delete it again before real use.')
                ->modalSubmitActionLabel('Load demo data')
                ->schema([
                    Toggle::make('extended')->label('Also add ~2.5 years of monthly history (richer reports; can take 1–3 minutes, keep this page open)')->default(false),
                ])
                ->action(function (array $data) {
                    abort_unless(static::canAccess(), 403);
                    try {
                        $r = DemoDataManager::load(Auth::user(), (bool) ($data['extended'] ?? false));
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Demo data was not loaded')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    Notification::make()->success()->title('Demo data loaded')->persistent()
                        ->body('Demo Stores Operator login: '.DemoDataManager::OPERATOR_EMAIL.($r['operator_password'] ? ' / password (shown once): '.$r['operator_password'] : ''))
                        ->send();
                    $this->redirect(static::getUrl());
                }),
            Action::make('deleteDemo')->label('Delete demo data')->icon('heroicon-o-trash')->color('danger')
                ->disabled(fn () => DemoDataManager::wipeBlockedReason() !== null)
                ->tooltip(fn () => DemoDataManager::wipeBlockedReason())
                ->modalHeading('Delete demo data')
                ->modalDescription('Permanently removes ALL items, suppliers, categories, departments, machines, stock and vouchers, and the demo Stores Operator login. Users, units of measure and settings are kept. This is only allowed while no real record has been added.')
                ->modalSubmitActionLabel('Delete demo data')
                ->schema([
                    TextInput::make('confirm')->label('Type DELETE DEMO DATA to confirm')->required()->rule('in:DELETE DEMO DATA'),
                ])
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    try {
                        DemoDataManager::wipe(Auth::user());
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Demo data was not deleted')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    Notification::make()->success()->title('Demo data deleted')->body('The system is empty and ready for real data.')->send();
                    $this->redirect(static::getUrl());
                }),
        ];
    }

    protected function getFormActions(): array
    {
        return [Action::make('save')->label('Save settings')->submit('save')];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $before = Setting::query()->pluck('value', 'key')->all();

        foreach (['company_name', 'notification_email'] as $k) {
            Setting::put($k, trim((string) ($data[$k] ?? '')));
        }
        foreach (['notify_low_stock', 'email_notifications_enabled'] as $k) {
            Setting::put($k, ! empty($data[$k]) ? '1' : '0');
        }
        Setting::put('fy_start_month', (string) min(12, max(1, (int) $data['fy_start_month'])));
        foreach (['recycle_retention_days', 'backup_retention_days'] as $k) {
            Setting::put($k, (string) max(1, (int) $data[$k]));
        }

        AuditLogger::record('settings.updated', null, $before, Setting::query()->pluck('value', 'key')->all());

        Notification::make()->success()->title('Settings saved')->send();
    }
}
