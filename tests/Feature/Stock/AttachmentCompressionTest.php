<?php

namespace Tests\Feature\Stock;

use App\Exceptions\StockException;
use App\Models\Department;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use App\Models\User;
use App\Services\AttachmentCompressor;
use App\Services\OutwardService;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Photos attached to an Outward voucher are shrunk and stored as a small one-page PDF. */
class AttachmentCompressionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private OutwardVoucher $voucher;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(OutwardAttachment::DISK);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->voucher = OutwardVoucher::create(['department_id' => Department::create(['name' => 'Extrusion'])->id, 'transaction_date' => now()->toDateString(), 'requested_by' => 'X']);
    }

    protected function tearDown(): void
    {
        AttachmentCompressor::$maxPixels = 50_000_000;
        parent::tearDown();
    }

    /** A busy (hard to compress) picture, like a photo. */
    private function photo(int $w, int $h, bool $png = false, bool $alpha = false): string
    {
        $im = imagecreatetruecolor($w, $h);
        mt_srand(7);
        for ($i = 0; $i < 3000; $i++) {
            imagesetthickness($im, mt_rand(1, 6));
            imageline($im, mt_rand(0, $w), mt_rand(0, $h), mt_rand(0, $w), mt_rand(0, $h), (int) imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        if ($alpha) {
            imagesavealpha($im, true);
            imagealphablending($im, false);
            imagefilledrectangle($im, 0, 0, intdiv($w, 2), $h, (int) imagecolorallocatealpha($im, 255, 0, 0, 127));
        }
        ob_start();
        $png ? imagepng($im) : imagejpeg($im, null, 100);

        return (string) ob_get_clean();
    }

    private function attach(string $bytes, string $name): OutwardAttachment
    {
        $path = 'outward-attachments/'.uniqid().'.tmp';
        Storage::disk(OutwardAttachment::DISK)->put($path, $bytes);

        return OutwardService::attachStored($this->voucher, $path, $name, $this->admin);
    }

    /** @return array{0: string, 1: int, 2: int} the embedded JPEG and the PDF page size in points */
    private function inspectPdf(string $pdf): array
    {
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);

        // Every cross-reference offset must point at its object, or viewers reject the file.
        preg_match('/startxref\n(\d+)\n/', $pdf, $m);
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4));
        preg_match_all('/(\d{10}) 00000 n /', $pdf, $offsets);
        foreach ($offsets[1] as $i => $offset) {
            $this->assertStringStartsWith(($i + 1).' 0 obj', substr($pdf, (int) $offset, 12));
        }

        preg_match('/\/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $box);
        $start = strpos($pdf, "stream\n\xFF\xD8") + 7;
        $end = strpos($pdf, "\nendstream", $start);

        return [substr($pdf, $start, $end - $start), (int) round((float) $box[1]), (int) round((float) $box[2])];
    }

    public function test_a_large_photo_becomes_a_much_smaller_one_page_pdf(): void
    {
        $original = $this->photo(3000, 2000);

        $a = $this->attach($original, 'Gate Slip 12.JPG');

        $this->assertSame('application/pdf', $a->mime_type);
        $this->assertSame('Gate Slip 12.pdf', $a->original_name);
        $this->assertLessThan(strlen($original) / 2, $a->size);

        $stored = Storage::disk(OutwardAttachment::DISK)->get($a->path);
        $this->assertSame($a->size, strlen($stored));
        $this->assertStringEndsWith('.pdf', $a->path);

        [$jpeg, $pageW, $pageH] = $this->inspectPdf($stored);
        $info = getimagesizefromstring($jpeg);
        $this->assertSame(AttachmentCompressor::MAX_SIDE, max($info[0], $info[1]));
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame(842, max($pageW, $pageH));           // longest page side = A4's 842 pt
        $this->assertGreaterThan($pageH, $pageW);              // landscape photo stays landscape

        // The upload itself was replaced: exactly one file remains on disk.
        $this->assertCount(1, Storage::disk(OutwardAttachment::DISK)->allFiles('outward-attachments'));
    }

    public function test_a_png_with_transparency_becomes_a_pdf_on_white(): void
    {
        $a = $this->attach($this->photo(800, 600, png: true, alpha: true), 'scan.png');

        $this->assertSame('application/pdf', $a->mime_type);
        $this->assertSame('scan.pdf', $a->original_name);

        [$jpeg] = $this->inspectPdf(Storage::disk(OutwardAttachment::DISK)->get($a->path));
        $image = imagecreatefromstring($jpeg);
        $rgb = imagecolorsforindex($image, imagecolorat($image, 5, 5)); // transparent corner -> white, not black
        $this->assertGreaterThan(240, $rgb['green']);
        $this->assertGreaterThan(240, $rgb['blue']);
    }

    public function test_a_small_picture_is_not_enlarged(): void
    {
        $a = $this->attach($this->photo(400, 300), 'small.jpg');

        [$jpeg] = $this->inspectPdf(Storage::disk(OutwardAttachment::DISK)->get($a->path));
        $this->assertSame([400, 300], array_slice(getimagesizefromstring($jpeg), 0, 2));
    }

    public function test_a_pdf_is_stored_exactly_as_uploaded(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

        $a = $this->attach($pdf, 'slip.pdf');

        $this->assertSame('slip.pdf', $a->original_name);
        $this->assertSame($pdf, Storage::disk(OutwardAttachment::DISK)->get($a->path));
    }

    public function test_picture_and_pdf_size_limits(): void
    {
        $this->expectException(StockException::class);
        $this->expectExceptionMessage('A PDF may not exceed 5 MB.');

        try {
            $this->attach("%PDF-1.4\n".str_repeat('x', 5 * 1024 * 1024 + 10), 'big.pdf');
        } finally {
            $this->assertCount(0, Storage::disk(OutwardAttachment::DISK)->allFiles('outward-attachments'));
        }
    }

    public function test_a_picture_over_ten_megabytes_is_refused(): void
    {
        $big = $this->photo(200, 200).str_repeat("\0", OutwardAttachment::MAX_IMAGE_KB * 1024); // trailing bytes keep it a valid JPEG

        $this->expectException(StockException::class);
        $this->expectExceptionMessage('A picture may not exceed 10 MB.');
        $this->attach($big, 'huge.jpg');
    }

    public function test_when_conversion_is_impossible_a_small_original_is_kept(): void
    {
        AttachmentCompressor::$maxPixels = 100; // pretend every picture is too large to decode safely
        $original = $this->photo(300, 200);

        $a = $this->attach($original, 'keep.jpg');

        $this->assertSame('image/jpeg', $a->mime_type);
        $this->assertSame('keep.jpg', $a->original_name);
        $this->assertSame($original, Storage::disk(OutwardAttachment::DISK)->get($a->path));
    }

    public function test_when_conversion_is_impossible_an_oversize_original_is_refused(): void
    {
        AttachmentCompressor::$maxPixels = 100;
        $big = $this->photo(200, 200).str_repeat("\0", 6 * 1024 * 1024);

        $this->expectException(StockException::class);
        $this->expectExceptionMessage('could not be reduced below 5 MB');
        $this->attach($big, 'cannot.jpg');
    }

    public function test_exif_orientation_is_read_and_applied(): void
    {
        $jpeg = $this->photo(40, 20);

        foreach ([1 => [40, 20], 3 => [40, 20], 6 => [20, 40], 8 => [20, 40], 5 => [20, 40]] as $orientation => [$w, $h]) {
            foreach ([true, false] as $bigEndian) {
                $tagged = $this->withOrientation($jpeg, $orientation, $bigEndian);
                $this->assertSame($orientation, AttachmentCompressor::jpegOrientation($tagged), "orientation $orientation read back");

                $image = AttachmentCompressor::applyOrientation(imagecreatefromstring($tagged), $orientation);
                $this->assertInstanceOf(GdImage::class, $image);
                $this->assertSame([$w, $h], [imagesx($image), imagesy($image)], "orientation $orientation applied");
            }
        }
    }

    public function test_a_sideways_phone_photo_ends_up_upright_in_the_pdf(): void
    {
        $landscape = $this->withOrientation($this->photo(1200, 800), 6); // stored wide, meant to be viewed tall

        $a = $this->attach($landscape, 'phone.jpg');

        [, $pageW, $pageH] = $this->inspectPdf(Storage::disk(OutwardAttachment::DISK)->get($a->path));
        $this->assertGreaterThan($pageW, $pageH);
    }

    public function test_garbage_and_truncated_exif_never_break_reading(): void
    {
        $this->assertSame(1, AttachmentCompressor::jpegOrientation('not a jpeg'));
        $this->assertSame(1, AttachmentCompressor::jpegOrientation("\xFF\xD8\xFF\xE1\x00\x10Exif\0\0II*"));
        $this->assertNull(AttachmentCompressor::imageToPdf('definitely not an image'));
    }

    /** Insert a minimal EXIF block that carries only the orientation tag. */
    private function withOrientation(string $jpeg, int $orientation, bool $bigEndian = true): string
    {
        $u16 = fn (int $v) => pack($bigEndian ? 'n' : 'v', $v);
        $u32 = fn (int $v) => pack($bigEndian ? 'N' : 'V', $v);

        $tiff = ($bigEndian ? 'MM' : 'II').$u16(42).$u32(8)
            .$u16(1).$u16(0x0112).$u16(3).$u32(1).$u16($orientation).$u16(0).$u32(0);
        $body = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($body) + 2).$body;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }
}
