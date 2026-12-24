<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use App\Models\Concerns\FoundByNumber;
use App\Models\Concerns\KeepsTimeInUtc;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for everything an agency owns. agency_id can't be mass assigned: it is
 * always taken from the current agency.
 */
abstract class TenantModel extends Model
{
    use BelongsToAgency, FoundByNumber, KeepsTimeInUtc;

    protected $guarded = ['id', 'agency_id'];
}
