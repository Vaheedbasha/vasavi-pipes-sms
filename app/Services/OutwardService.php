<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OutwardAttachment;
use App\Models\OutwardVoucher;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OutwardService
{
    /**
     * Register a file already written to the private disk as a draft voucher attachment.
     * Type, size and content are re-checked on the server; invalid files are deleted.
     */
    public static function attachStored(OutwardVoucher $voucher, string $path, string $originalName, User $actor): OutwardAttachment
    {
        Gate::forUser($actor)->authorize('update', $voucher);

        $disk = Storage::disk(OutwardAttachment::DISK);

        try {
            if (! $disk->exists($path)) {
                throw new StockException('The uploaded file could not be found.');
            }

            $mime = $disk->mimeType($path);
            $size = $disk->size($path);

            if (! in_array($mime, OutwardAttachment::MIMES, true)) {
                throw new StockException('Only PDF, JPG or PNG attachments are allowed.');
            }

            $isImage = $mime !== 'application/pdf';
            $limitKb = $isImage ? OutwardAttachment::MAX_IMAGE_KB : OutwardAttachment::MAX_KB;

            if ($size > $limitKb * 1024) {
                throw new StockException($isImage ? 'A picture may not exceed '.($limitKb / 1024).' MB.' : 'A PDF may not exceed '.($limitKb / 1024).' MB.');
            }

            if ($voucher->attachments()->count() >= OutwardAttachment::MAX_FILES) {
                throw new StockException('A voucher may have at most '.OutwardAttachment::MAX_FILES.' attachments.');
            }
        } catch (StockException $e) {
            $disk->delete($path);
            throw $e;
        }

        // Never trust the browser's file name: keep only a sanitised display copy.
        $display = mb_substr(preg_replace('/[^\w .()\-]/u', '_', basename($originalName)) ?: 'attachment', 0, 180);

        // A JPG/PNG is shrunk and stored as a one-page PDF (a phone photo of several MB becomes a few hundred KB).
        // If it cannot be converted the original is kept, provided it is within the normal 5 MB limit.
        if ($isImage) {
            $pdf = AttachmentCompressor::imageToPdf($disk->get($path));

            if ($pdf !== null) {
                $newPath = 'outward-attachments/'.Str::random(40).'.pdf';
                $disk->put($newPath, $pdf);
                $disk->delete($path);

                $path = $newPath;
                $mime = 'application/pdf';
                $size = strlen($pdf);
                $display = mb_substr((pathinfo($display, PATHINFO_FILENAME) ?: 'attachment').'.pdf', 0, 180);
            } elseif ($size > OutwardAttachment::MAX_KB * 1024) {
                $disk->delete($path);

                throw new StockException('This picture could not be reduced below '.(OutwardAttachment::MAX_KB / 1024).' MB. Use a smaller picture or a PDF.');
            }
        }

        return $voucher->attachments()->create([
            'original_name' => $display,
            'path' => $path,
            'mime_type' => $mime,
            'size' => $size,
            'uploaded_by' => $actor->getKey(),
        ]);
    }

    /** Post a draft Outward atomically: every line is issued at WAC (and snapshotted) or none is. */
    public static function post(OutwardVoucher $voucher, User $actor): OutwardVoucher
    {
        Gate::forUser($actor)->authorize('post', $voucher);

        return DB::transaction(function () use ($voucher, $actor) {
            $voucher = OutwardVoucher::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();

            if ($voucher->status !== VoucherStatus::Draft) {
                throw new StockException('Only a draft voucher can be posted.');
            }

            if ($voucher->transaction_date->isFuture()) {
                throw new StockException('The transaction date cannot be in the future.');
            }

            if (trim($voucher->requested_by) === '') {
                throw new StockException('Requested By is required.');
            }

            if (! Department::selectable()->whereKey($voucher->department_id)->exists()) {
                throw new StockException('The department is not active.');
            }

            if (! $voucher->attachments()->exists()) {
                throw new StockException('An attachment is mandatory for an Outward voucher.');
            }

            // Consistent lock order (item id, then line id) so concurrent vouchers cannot deadlock.
            $lines = $voucher->lines()->orderBy('item_id')->orderBy('id')->get();

            if ($lines->isEmpty()) {
                throw new StockException('A voucher needs at least one line.');
            }

            foreach ($lines as $line) {
                $item = Item::query()->find($line->item_id);

                if (! $item || ! Item::selectable()->whereKey($item->getKey())->exists()) {
                    throw new StockException("Item {$line->item_id} is not an approved, active item.");
                }

                if ($item->uom_id !== $line->uom_id) {
                    throw new StockException("The UOM of {$item->code} changed since the draft was saved; re-enter the line.");
                }

                if ($line->machine_id !== null) {
                    $machineOk = Machine::selectable()->forDepartment($voucher->department_id)->whereKey($line->machine_id)->exists();

                    if (! $machineOk) {
                        throw new StockException("The machine on the {$item->code} line is not active or not associated with this department.");
                    }
                }

                $movement = StockLedger::issue(
                    $item,
                    MovementType::Outward,
                    $voucher,
                    $voucher->transaction_date->toDateString(),
                    (string) $line->quantity,
                    $actor,
                );

                // Valuation snapshot at issue time: never recalculated afterwards (docs 02 §2.4).
                $line->forceFill([
                    'unit_cost' => $movement->unit_cost,
                    'issue_value' => bcsub('0', (string) $movement->value_change, 6),
                    'stock_movement_id' => $movement->getKey(),
                ])->save();
            }

            $voucher->forceFill([
                'status' => VoucherStatus::Posted,
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ])->save();

            AuditLogger::record('outwardvoucher.posted', $voucher, ['status' => 'draft'], ['status' => 'posted', 'lines' => $lines->count()], $actor);
            DB::afterCommit(fn () => Notifier::lowStockCheck($lines->pluck('item_id')->unique()->all()));

            return $voucher;
        });
    }

    /**
     * Admin-only correction: puts the issued quantity back at exactly the value it left at
     * (the original issue snapshot), via opposite ledger rows. The original stays visible.
     */
    public static function reverse(OutwardVoucher $voucher, User $actor, string $reason): OutwardVoucher
    {
        Gate::forUser($actor)->authorize('reverse', $voucher);

        if (trim($reason) === '') {
            throw new StockException('A reason is mandatory for a reversal.');
        }

        return DB::transaction(function () use ($voucher, $actor, $reason) {
            $voucher = OutwardVoucher::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();

            if ($voucher->status !== VoucherStatus::Posted) {
                throw new StockException('Only a posted voucher can be reversed.');
            }

            $movements = StockMovement::query()
                ->where('source_type', $voucher->getMorphClass())
                ->where('source_id', $voucher->getKey())
                ->where('movement_type', MovementType::Outward->value)
                ->orderBy('item_id')->orderBy('id')
                ->get();

            foreach ($movements as $movement) {
                $item = Item::query()->findOrFail($movement->item_id);

                StockLedger::receive(
                    $item,
                    MovementType::Reversal,
                    $voucher,
                    now()->toDateString(),
                    (string) $movement->quantity_out,
                    bcsub('0', (string) $movement->value_change, 6),
                    $actor,
                    $reason,
                    $movement->id,
                );
            }

            $voucher->forceFill([
                'status' => VoucherStatus::Reversed,
                'reversed_by' => $actor->getKey(),
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ])->save();

            AuditLogger::record('outwardvoucher.reversed', $voucher, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason], $actor);

            return $voucher;
        });
    }
}
