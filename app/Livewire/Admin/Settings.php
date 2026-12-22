<?php

namespace App\Livewire\Admin;

use App\Mail\SystemNotice;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\DemoDataManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;
use Throwable;

/** Administration > Settings (Admin only): company, financial year, notifications, retention, backups, demo data. */
#[Layout('layouts.app', ['crumbs' => [['Administration & Control'], ['Settings']]])]
#[Title('Settings')]
class Settings extends Component
{
    use Interactions;

    public string $company_name = '';

    public int $fy_start_month = 4;

    public bool $notify_low_stock = false;

    public string $notification_email = '';

    public bool $email_notifications_enabled = false;

    public int $recycle_retention_days = 30;

    public int $backup_retention_days = 30;

    public bool $demoLoadOpen = false;

    public bool $extended = false;

    public bool $demoDeleteOpen = false;

    public string $confirmText = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);

        $this->company_name = (string) Setting::get('company_name');
        $this->fy_start_month = Setting::int('fy_start_month', 4);
        $this->notify_low_stock = Setting::get('notify_low_stock') === '1';
        $this->notification_email = (string) Setting::get('notification_email');
        $this->email_notifications_enabled = Setting::get('email_notifications_enabled') === '1';
        $this->recycle_retention_days = Setting::int('recycle_retention_days', 30);
        $this->backup_retention_days = Setting::int('backup_retention_days', 30);
    }

    public function save(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);

        $data = $this->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'fy_start_month' => ['required', 'integer', 'between:1,12'],
            'notify_low_stock' => ['boolean'],
            'notification_email' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail) {
                $list = Setting::splitEmails((string) $value);
                if (count($list) > 10) {
                    $fail('Use at most 10 notification email addresses.');
                }
                foreach ($list as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_EMAIL) || strlen($address) > 190) {
                        $fail("\"{$address}\" is not a valid email address.");

                        return;
                    }
                }
            }],
            'email_notifications_enabled' => ['boolean'],
            'recycle_retention_days' => ['required', 'integer', 'between:1,365'],
            'backup_retention_days' => ['required', 'integer', 'between:1,365'],
        ], attributes: ['company_name' => 'company name', 'fy_start_month' => 'financial year start', 'notification_email' => 'notification email',
            'recycle_retention_days' => 'Recycle Bin retention', 'backup_retention_days' => 'backup retention']);

        $before = Setting::query()->pluck('value', 'key')->all();

        Setting::put('company_name', trim($data['company_name']));
        // Several addresses are kept as one tidy comma-separated list.
        Setting::put('notification_email', implode(', ', Setting::splitEmails((string) $data['notification_email'])));
        $this->notification_email = (string) Setting::get('notification_email');
        Setting::put('notify_low_stock', $data['notify_low_stock'] ? '1' : '0');
        Setting::put('email_notifications_enabled', $data['email_notifications_enabled'] ? '1' : '0');
        Setting::put('fy_start_month', (string) $data['fy_start_month']);
        Setting::put('recycle_retention_days', (string) $data['recycle_retention_days']);
        Setting::put('backup_retention_days', (string) $data['backup_retention_days']);

        AuditLogger::record('settings.updated', null, $before, Setting::query()->pluck('value', 'key')->all());

        $this->toast()->success('Settings saved')->send();
    }

    /** Sends one email to every SAVED notification address so the mail setup on the server can be checked. */
    public function sendTestEmail(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);

        $addresses = Setting::notificationEmails();
        $to = implode(', ', $addresses);
        if ($addresses === []) {
            $this->toast()->warning('Save a notification email address first', 'The test goes to the addresses saved above.')->send();

            return;
        }

        try {
            Mail::to($addresses)->send(new SystemNotice(
                'Test email',
                count($addresses) > 1 ? 'If you can read this, email notifications will reach all the saved addresses.' : 'If you can read this, email notifications will reach this address.',
                route('sms.admin.settings', absolute: false),
                'success',
                ['Sent to' => $to, 'Sent by' => auth()->user()->name, 'Sent on' => now()->format('d M Y H:i')],
            ));
        } catch (Throwable $e) {
            AuditLogger::record('settings.test_email_failed', null, after: ['to' => $to]);
            $this->toast()->error('The test email could not be sent', $e->getMessage())->send();

            return;
        }

        AuditLogger::record('settings.test_email_sent', null, after: ['to' => $to, 'mailer' => config('mail.default')]);

        $note = config('mail.default') === 'log'
            ? 'The server mailer is "log", so nothing was delivered. Set MAIL_MAILER=smtp in the server .env.'
            : "Sent to {$to} using \"".config('mail.default').'". Check the inbox (and spam).';
        $this->toast()->{config('mail.default') === 'log' ? 'warning' : 'success'}('Test email', $note)->send();
    }

    public function askBackup(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);

        $this->dialog()
            ->question('Run a backup now?', 'Creates a full database and uploads backup on the configured backup disk. Latest: '.(BackupService::latest() ?? 'none yet').'.')
            ->confirm('Run backup', 'backupNow')
            ->cancel('Cancel')
            ->send();
    }

    public function backupNow(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);

        try {
            $result = BackupService::run();
            $this->toast()->success('Backup created', $result['name'])->send();
        } catch (Throwable $e) {
            $this->toast()->error('Backup failed', $e->getMessage())->send();
        }
    }

    public function openDemoLoad(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);
        $this->extended = false;
        $this->demoLoadOpen = true;
    }

    public function loadDemo(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);

        try {
            $result = DemoDataManager::load(Auth::user(), $this->extended);
        } catch (Throwable $e) {
            $this->demoLoadOpen = false;
            $this->toast()->error('Demo data was not loaded', $e->getMessage())->send();

            return;
        }

        $this->demoLoadOpen = false;
        $note = 'Demo Stores Operator login: '.DemoDataManager::OPERATOR_EMAIL.($result['operator_password'] ? ' / password (shown once): '.$result['operator_password'] : '');
        $this->toast()->success('Demo data loaded', $note)->persistent()->send();
    }

    public function openDemoDelete(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);
        $this->confirmText = '';
        $this->resetValidation();
        $this->demoDeleteOpen = true;
    }

    public function deleteDemo(): void
    {
        abort_unless(Gate::allows('admin-only'), 403);
        $this->validate(['confirmText' => ['required', 'in:DELETE DEMO DATA']], ['confirmText.in' => 'Type DELETE DEMO DATA exactly to confirm.'], ['confirmText' => 'confirmation']);

        try {
            DemoDataManager::wipe(Auth::user());
        } catch (Throwable $e) {
            $this->demoDeleteOpen = false;
            $this->toast()->error('Demo data was not deleted', $e->getMessage())->send();

            return;
        }

        $this->demoDeleteOpen = false;
        $this->toast()->success('Demo data deleted', 'The system is empty and ready for real data.')->send();
    }

    public function render(): View
    {
        return view('livewire.admin.settings', [
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all(),
            'latestBackup' => BackupService::latest(),
            'loadBlocked' => DemoDataManager::loadBlockedReason(),
            'wipeBlocked' => DemoDataManager::wipeBlockedReason(),
        ]);
    }
}
