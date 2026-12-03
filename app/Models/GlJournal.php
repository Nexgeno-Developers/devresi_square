<?php

namespace App\Models;

use App\Traits\BelongsToSaasAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\GlAuditLog;

class GlJournal extends Model
{
    use HasFactory, BelongsToSaasAccount;

    protected $guarded = [];

    protected $casts = [
        'attachments' => 'array',
    ];

    protected static function booted(): void
    {
        static::created(function (GlJournal $journal) {
            GlAuditLog::record('created', $journal);
        });

        static::updated(function (GlJournal $journal) {
            GlAuditLog::record('updated', $journal, $journal->getOriginal());
        });

        static::deleting(function (GlJournal $journal) {
            GlAuditLog::record('deleted', $journal);
        });
    }

    /** Source types the posting service writes. Those journals follow their invoice or payment. */
    public const SYSTEM_SOURCE_PATTERN = '/^(sale_invoice|purchase_invoice|receipt|payment|credit_note|debit_note|rent|deposit|advance)/';

    public function isSystemPosted(): bool
    {
        return self::isSystemSourceType($this->source_type);
    }

    public static function isSystemSourceType(?string $sourceType): bool
    {
        return $sourceType !== null && $sourceType !== '' && preg_match(self::SYSTEM_SOURCE_PATTERN, $sourceType) === 1;
    }

    public function isInClosedPeriod(): bool
    {
        return $this->date !== null && GlPeriodClose::isClosed(\Illuminate\Support\Carbon::parse($this->date)->format('Y-m'));
    }

    /** Why this journal cannot be changed by hand, or null. */
    public function manualChangeBlock(): ?string
    {
        if ($this->isSystemPosted()) {
            return 'Journal #'.$this->id.' was posted from an invoice or payment. Change that record instead, so the ledger stays in step with it.';
        }
        if ($this->isInClosedPeriod()) {
            return 'Journal #'.$this->id.' is in a closed period ('.\Illuminate\Support\Carbon::parse($this->date)->format('Y-m').'). Reopen the period first.';
        }

        return null;
    }

    public function scopeActive($query)
    {
        return $query->whereNull('reversal_of_id')->whereDoesntHave('reversal');
    }

    public function scopeIssueFor($query, string $type, int $sourceId)
    {
        $issueType = $type === 'purchase' ? 'purchase_invoice_issue' : 'sale_invoice_issue';
        $legacyType = $type === 'purchase' ? 'purchase_invoice' : 'sale_invoice';
        $memoPrefix = $type === 'purchase' ? 'Post purchase invoice' : 'Issue invoice';

        return $query->active()
            ->where('source_id', $sourceId)
            ->where(function ($q) use ($issueType, $legacyType, $memoPrefix) {
                $q->where('source_type', $issueType)
                    ->orWhere(function ($q2) use ($legacyType, $memoPrefix) {
                        $q2->where('source_type', $legacyType)
                            ->where('memo', 'like', $memoPrefix . '%');
                    });
            })
            ->orderByDesc('id');
    }

    public static function activeIssueFor(string $type, int $sourceId): ?self
    {
        return self::issueFor($type, $sourceId)->first();
    }

    public static function activeFor(string $sourceType, int $sourceId): ?self
    {
        return self::where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->orderByDesc('id')
            ->first();
    }

    public function getDisplayNameAttribute(): string
    {
        $parts = [];
        $parts[] = "Journal #{$this->id}";

        if ($this->memo) {
            $parts[] = $this->memo;
        }

        if ($this->date) {
            $parts[] = \Carbon\Carbon::parse($this->date)->format('Y-m-d');
        }

        return implode(' — ', $parts);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GlJournalLine::class, 'gl_journal_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reversal(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of_id');
    }

    public function reversedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
