<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Order Model
 * 
 * Represents a customer order
 */
class Order extends Model
{
    use HasFactory;

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'order_id';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'customer_id',
        'branch_id',
        'order_date',
        'total_amount',
        'payment_status',
        'delivery_type',
        'order_status',
        'tracking_token',
        'notes',
        'customer_phone',
        'customer_cedula',
        'invoice_requested',
        'invoice_rif',
        'invoice_name',
        'invoice_phone',
        'shipping_cost',
        'delivery_address',
        'delivery_reference',
        'delivery_latitude',
        'delivery_longitude',
        'xetux_order_id',
        'xetux_tracking_number',
        'delivery_agent_uid',
        'delivery_agent_name',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_date' => 'datetime',
            'total_amount' => 'decimal:2',
            'invoice_requested' => 'boolean',
        ];
    }

    /**
     * Get the customer that owns the order.
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    /**
     * Get the branch this order belongs to.
     */
    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    /**
     * Get the order items for the order.
     */
    public function orderItems()
    {
        return $this->hasMany(OrderItem::class, 'order_id', 'order_id');
    }

    /**
     * Get the payments for the order.
     */
    public function payments()
    {
        return $this->hasMany(Payment::class, 'order_id', 'order_id');
    }
}

