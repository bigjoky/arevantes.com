<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto del albarán o del material recibido. Sin recepción si todo lo que llegó se rechazó. */
class GoodsReceiptPhoto extends Model
{
    protected $fillable = ['purchase_document_id', 'goods_receipt_id', 'user_id', 'path', 'name', 'mime_type'];

    protected $hidden = ['path'];
}
