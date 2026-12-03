<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Envoi de webhook FeexPay déjà traité (idempotence). */
class FeexPayDelivery extends Model
{
    protected $table = 'feexpay_deliveries';

    protected $primaryKey = 'delivery_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['delivery_id', 'event', 'created_at'];
}
