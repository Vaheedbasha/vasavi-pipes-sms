<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\GeneratesCode;
use App\Concerns\HasApprovalWorkflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// C8 (confirmed): Contact Person, Phone, Address required; Email, GSTIN optional.
#[Fillable(['name', 'contact_person', 'phone', 'email', 'address', 'gstin'])]
class Supplier extends Model
{
    use Auditable, GeneratesCode, HasApprovalWorkflow;

    public const CODE_PREFIX = 'SUP';

    /** Standard 15-character Indian GSTIN format. */
    public const GSTIN_PATTERN = '/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    protected static function booted(): void
    {
        static::saving(function (Supplier $supplier) {
            $supplier->gstin = blank($supplier->gstin) ? null : strtoupper(trim($supplier->gstin));
            $supplier->email = blank($supplier->email) ? null : trim($supplier->email);
        });
    }
}
