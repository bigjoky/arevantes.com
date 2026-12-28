<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Producción horaria de 1 kWp en un lugar y una orientación, por año meteorológico y en UTC. */
class SolarProfile extends Model
{
    protected $fillable = ['latitude', 'longitude', 'tilt', 'azimuth', 'source', 'radiation_database', 'hourly_w'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'tilt' => 'integer', 'azimuth' => 'integer', 'hourly_w' => 'array'];
    }
}
