<?php

declare(strict_types=1);

namespace App\Models\Workforce;

use App\Models\Inventory\InventoryCustody;
use App\Models\Inventory\InventoryUsage;
use App\Models\Inventory\Item;
use App\Models\Support\Ticket;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SSOT: Unified Material Usage Model for dsBilling Enterprise Field Service & Inventory.
 */
class MaterialUsage extends Model
{
    use HasFactory;

    protected $table = 'material_usages';

    protected $fillable = [
        'uuid',
        'work_order_id',
        'installation_id',
        'ticket_id',
        'custody_id',
        'inventory_usage_id',
        'item_id',
        'material_id',
        'material_name',
        'quantity',
        'serial_number',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'float',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(\App\Models\CRM\Installation::class, 'installation_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function custody(): BelongsTo
    {
        return $this->belongsTo(InventoryCustody::class, 'custody_id');
    }

    public function inventoryUsage(): BelongsTo
    {
        return $this->belongsTo(InventoryUsage::class, 'inventory_usage_id');
    }
}
