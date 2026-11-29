<?php

namespace App\Domain\Academics\Models;

use App\Domain\Auth\Models\User;
use App\Domain\Institution\Audit\Auditable;
use App\Domain\Institution\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Curriculum extends Model
{
    use Auditable, BelongsToInstitution, HasUlids;

    protected $table = 'curriculums';

    protected $fillable = [
        'institution_id',
        'course_id',
        'created_by',
        'title',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(CurriculumPart::class, 'curriculum_id')->orderBy('sort_order');
    }

    public function progressLogs(): HasMany
    {
        return $this->hasMany(ProgressLog::class, 'curriculum_id');
    }
}
