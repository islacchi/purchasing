<?php

namespace App\Models;

use App\Support\BoxQuantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PreplistItem extends Model
{
    /**
     * The model does not use created_at / updated_at columns.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'preplist_id',
        'item_id',
        'min_shelf_life_months',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_shelf_life_months' => 'integer',
        ];
    }

    /**
     * The prep list this item belongs to.
     */
    public function preplist(): BelongsTo
    {
        return $this->belongsTo(Preplist::class);
    }

    /**
     * The catalog item referenced by this prep list item.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * The project item quantities that make up this prep list item.
     */
    public function sources(): HasMany
    {
        return $this->hasMany(PreplistItemSource::class);
    }

    /**
     * Quantity still to procure after deducting stock-on-hand from each source.
     * Returns the display quantity: boxes for a uniformly packed line, pieces
     * when the source projects use different box sizes.
     */
    public function remainingQuantity(): int
    {
        return $this->displayQuantity();
    }

    /**
     * Base pieces still to procure across every source project line. This is
     * the exact figure purchases are reconciled against, regardless of the
     * pack size bought.
     */
    public function remainingPieces(): int
    {
        return (int) $this->sources->sum(
            fn (PreplistItemSource $source) => $this->sourcePieces($source)
        );
    }

    /**
     * Distinct non-null box sizes declared by the source projects.
     *
     * @return list<int>
     */
    public function boxSizes(): array
    {
        return $this->sources
            ->map(fn (PreplistItemSource $source) => $source->projectItem?->boxSize())
            ->filter(fn ($boxSize) => $boxSize !== null && (int) $boxSize > 0)
            ->map(fn ($boxSize) => (int) $boxSize)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The single pack size that applies to the whole line, or null when the
     * line has no pack or its sources disagree.
     */
    public function boxSize(): ?int
    {
        $boxSizes = $this->boxSizes();

        return count($boxSizes) === 1 ? $boxSizes[0] : null;
    }

    /**
     * Whether the source projects declared more than one distinct pack size.
     */
    public function hasMixedBoxSizes(): bool
    {
        return count($this->boxSizes()) > 1;
    }

    /**
     * The pack that applies to one source line. A source with no pack of its
     * own inherits the line's single pack. On a genuinely mixed line there is
     * no shared standard, so a blank source keeps its quantity in base pieces.
     */
    public function sourceBoxSize(PreplistItemSource $source): ?int
    {
        $own = $source->projectItem?->boxSize();

        if ($own !== null) {
            return $own;
        }

        $boxSizes = $this->boxSizes();

        return count($boxSizes) === 1 ? $boxSizes[0] : null;
    }

    /**
     * Pieces still to procure for one source, using the pack that applies to
     * that source on this prep list.
     */
    public function sourcePieces(PreplistItemSource $source): int
    {
        $projectItem = $source->projectItem;

        if ($projectItem === null) {
            return 0;
        }

        return $projectItem->remainingPiecesWithPack($this->sourceBoxSize($source));
    }

    /**
     * Display quantity for one source, in that source's requirement unit.
     */
    public function sourceDisplayQuantity(PreplistItemSource $source): int
    {
        return $source->projectItem?->remainingQuantityWithPack($this->sourceBoxSize($source)) ?? 0;
    }

    /**
     * Display unit for one source. A blank source on a mixed line is counted
     * in base pieces because it has no pack of its own to inherit.
     */
    public function sourceDisplayUnit(PreplistItemSource $source): string
    {
        if ($this->sourceBoxSize($source) === null && $this->hasMixedBoxSizes()) {
            return 'pcs';
        }

        return $this->item?->unit ?: 'unit';
    }

    /**
     * Whether a source inherited its pack from another project on this line.
     */
    public function sourceInheritsBoxSize(PreplistItemSource $source): bool
    {
        return $source->projectItem?->boxSize() === null && $this->sourceBoxSize($source) !== null;
    }

    /**
     * The quantity to show for the merged line.
     */
    public function displayQuantity(): int
    {
        return $this->hasMixedBoxSizes()
            ? $this->remainingPieces()
            : BoxQuantity::toBoxes($this->remainingPieces(), $this->boxSize());
    }

    /**
     * The unit to show for the merged line.
     */
    public function displayUnit(): string
    {
        return $this->hasMixedBoxSizes() ? 'pcs' : ($this->item?->unit ?: 'unit');
    }

    /**
     * Sum of the quantities contributed by the source projects.
     */
    public function totalQuantity(): int
    {
        return (int) $this->sources->sum('qty');
    }
}
