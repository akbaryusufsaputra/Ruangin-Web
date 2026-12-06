<?php

namespace App\Models;

use App\Models\Concerns\HasDatatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A "Material Saya" material a user made in the app, sent for review. One row per
 * (user, suggestion_id); every version is kept in material_suggestion_revisions.
 * A newer version puts an already reviewed suggestion back to pending.
 */
class MaterialSuggestion extends Model
{
    use HasDatatable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const BASES = [
        'luas_dinding' => 'Luas dinding (m²)',
        'luas_lantai' => 'Luas lantai (m²)',
        'luas_plafon' => 'Luas plafon (m²)',
        'keliling' => 'Keliling ruangan (m)',
        'jumlah_pintu' => 'Jumlah pintu',
        'jumlah_jendela' => 'Jumlah jendela',
        'jumlah_kolom' => 'Jumlah kolom',
    ];

    public array $searchable = ['name', 'suggestion_id', 'user.name', 'user.email'];

    public array $filterable = ['status', 'basis'];

    protected $fillable = [
        'user_id', 'suggestion_id', 'latest_version', 'name', 'basis', 'material_json',
        'install_uuid', 'app_version', 'status', 'review_note', 'reviewed_by', 'reviewed_at',
        'reviewed_version', 'global_material_id',
    ];

    protected function casts(): array
    {
        return [
            'latest_version' => 'integer',
            'reviewed_version' => 'integer',
            'material_json' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(MaterialSuggestionRevision::class);
    }

    public function globalMaterial(): BelongsTo
    {
        return $this->belongsTo(GlobalMaterial::class);
    }

    public static function statusOptions(): array
    {
        return [
            self::STATUS_PENDING => 'Menunggu Review',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED => 'Ditolak',
        ];
    }

    /**
     * Publishes the latest version to the community catalogue. Approving again (after a new
     * revision) updates the same global material and bumps its version.
     */
    public function approve(User $reviewer, ?string $note = null): GlobalMaterial
    {
        $m = $this->material_json;
        $data = [
            'name' => (string) $m['name'],
            'basis' => (string) $m['basis'],
            'waste_pct' => (float) $m['waste_pct'],
            'items' => array_values($m['items']),
            'is_active' => true,
        ];

        $global = $this->globalMaterial;
        if ($global) {
            $global->update($data + ['version' => $global->version + 1]);
        } else {
            $uuid = GlobalMaterial::where('material_uuid', $this->suggestion_id)->exists()
                ? (string) Str::uuid()
                : $this->suggestion_id;
            $global = GlobalMaterial::create($data + ['material_uuid' => $uuid, 'version' => 1]);
        }

        $this->review(self::STATUS_APPROVED, $reviewer, $note, $global->id);

        return $global;
    }

    /** Rejects the latest version. A material already in the catalogue stays there. */
    public function reject(User $reviewer, ?string $note = null): void
    {
        $this->review(self::STATUS_REJECTED, $reviewer, $note, $this->global_material_id);
    }

    private function review(string $status, User $reviewer, ?string $note, ?int $globalId): void
    {
        $this->update([
            'status' => $status,
            'review_note' => $note,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'reviewed_version' => $this->latest_version,
            'global_material_id' => $globalId,
        ]);
    }
}
