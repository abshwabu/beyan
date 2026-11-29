<?php

namespace App\Domain\Academics\Models;

use App\Domain\Institution\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CurriculumPart extends Model
{
    use BelongsToInstitution, HasUlids;

    protected $table = 'curriculum_parts';

    protected $fillable = [
        'institution_id',
        'curriculum_id',
        'sort_order',
        'title',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }

    public function progressLogs(): HasMany
    {
        return $this->hasMany(ProgressLog::class, 'curriculum_part_id');
    }
}
