<?php

namespace Tests\Feature;

use App\Mail\SystemNotice;
use App\Models\Category;
use App\Models\Item;
use App\Models\Setting;
use App\Models\Uom;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SystemNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_shows_the_message_the_facts_and_an_absolute_link(): void
    {
        Setting::put('company_name', 'Vasavi Pipes Private Limited');

        $mail = new SystemNotice('Low stock: <b>Bolt</b>', 'ITM-0001 is low.', '/app/masters/items', 'danger', ['In stock now' => '2.00 Nos']);

        $mail->assertHasSubject('[Vasavi SMS] Low stock: <b>Bolt</b>');
        $mail->assertSeeInHtml('Vasavi Pipes Private Limited');
        $mail->assertSeeInHtml('Low stock: <b>Bolt</b>'); // escaped, not rendered as markup
        $mail->assertDontSeeInHtml('<b>Bolt</b>', false);
        $mail->assertSeeInHtml('2.00 Nos');
        $mail->assertSeeInHtml('href="'.url('/app/masters/items').'"', false);
        $mail->assertSeeInText('In stock now: 2.00 Nos');
        $mail->assertSeeInText(url('/app/masters/items'));
    }

    public function test_admin_notices_are_emailed_only_when_enabled(): void
    {
        Mail::fake();
        Setting::put('notification_email', 'ops@example.test');

        Notifier::admins('Awaiting approval: Item', 'Bolt was submitted.');
        Mail::assertNothingSent();

        Setting::put('email_notifications_enabled', '1');
        Notifier::admins('Awaiting approval: Item', 'Bolt was submitted.', color: 'warning', facts: ['Name' => 'Bolt']);

        Mail::assertSent(SystemNotice::class, fn (SystemNotice $mail) => $mail->hasTo('ops@example.test')
            && $mail->tone === 'warning' && $mail->facts === ['Name' => 'Bolt']);
    }

    public function test_low_stock_email_carries_the_quantities(): void
    {
        Mail::fake();
        Setting::put('notification_email', 'ops@example.test');
        Setting::put('email_notifications_enabled', '1');
        Setting::put('notify_low_stock', '1');
        $item = Item::create([
            'name' => 'Bearing',
            'category_id' => Category::create(['name' => 'Mech'])->id,
            'uom_id' => Uom::create(['name' => 'Nos'])->id,
            'min_stock' => 25,
        ]);

        Notifier::lowStockCheck([$item->id]);

        Mail::assertSent(SystemNotice::class, fn (SystemNotice $mail) => $mail->tone === 'danger'
            && $mail->facts['In stock now'] === '0.00 Nos' && $mail->facts['Minimum level'] === '25.00 Nos');
    }

    public function test_notices_go_to_every_saved_address(): void
    {
        Mail::fake();
        Setting::put('notification_email', 'ops@example.test, owner@example.test;store@example.test');
        Setting::put('email_notifications_enabled', '1');

        Notifier::admins('Awaiting approval: Item', 'Bolt was submitted.');

        Mail::assertSent(SystemNotice::class, fn (SystemNotice $mail) => $mail->hasTo('ops@example.test') && $mail->hasTo('owner@example.test') && $mail->hasTo('store@example.test'));
    }
}
