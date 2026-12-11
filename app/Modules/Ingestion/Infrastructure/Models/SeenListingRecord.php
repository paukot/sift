<?php

namespace App\Modules\Ingestion\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One external id seen by one run's discovery (composite primary key
 * ingestion_run_id + external_id). Written in bulk with insertOrIgnore.
 *
 * @property string $ingestion_run_id
 * @property string $external_id
 */
class SeenListingRecord extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ingestion_run_seen_listings';

    protected $primaryKey = null;

    protected $keyType = 'string';
}
