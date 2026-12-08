<?php

namespace Tests\Feature\Stock;

use App\Livewire\Stock\OutwardForm;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Audit finding B1/B2: a bad attachment must produce a visible error, never a silently attachment-less draft. */
class AttachmentGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_oversize_attachment_is_rejected_with_a_message_and_no_draft_is_created(): void
    {
        Storage::fake(OutwardAttachment::DISK);
        $operator = User::factory()->create();
        $department = Department::create(['name' => 'Stores']);
        $item = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mech'])->id, 'uom_id' => Uom::create(['name' => 'Nos'])->id, 'min_stock' => 1]);

        Livewire::actingAs($operator)->test(OutwardForm::class)
            ->set('department_id', (string) $department->id)
            ->set('requested_by', 'Ravi')
            ->set('lines', [['item_id' => (string) $item->id, 'quantity' => '1', 'machine_id' => '']])
            ->set('newFiles', [UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')])
            ->call('save')
            ->assertHasErrors(['newFiles.0']);

        $this->assertSame(0, OutwardVoucher::count());
    }

    public function test_the_form_checks_the_file_in_the_browser_before_uploading(): void
    {
        $operator = User::factory()->create();

        Livewire::actingAs($operator)->test(OutwardForm::class)
            ->assertSeeHtml('x-on:livewire-upload-error')
            ->assertSeeHtml('pdfBytes: '.(OutwardAttachment::MAX_KB * 1024))
            ->assertSeeHtml('imageBytes: '.(OutwardAttachment::MAX_IMAGE_KB * 1024))
            ->assertSee('is larger than', false);
    }

    public function test_a_tiny_attachment_reads_less_than_one_kb(): void
    {
        $this->assertSame('<1 KB', (new OutwardAttachment(['size' => 44]))->sizeLabel());
        $this->assertSame('5 KB', (new OutwardAttachment(['size' => 5120]))->sizeLabel());
    }
}
