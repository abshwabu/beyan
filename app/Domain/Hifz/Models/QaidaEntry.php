<?php

namespace App\Domain\Hifz\Models;

use App\Domain\Institution\Audit\Auditable;
use App\Domain\Institution\Tenancy\BelongsToInstitution;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QaidaEntry extends Model
{
    use Auditable, BelongsToInstitution, HasUlids;

    protected $table = 'qaida_entries';

    public const TOTAL_LESSONS = 18;

    protected $fillable = [
        'institution_id',
        'student_id',
        'teacher_id',
        'date',
        'lesson_number',
        'entry_type',
        'line_or_page',
        'lesson_completed',
        'quality_rating',
        'mistakes_count',
        'teacher_comment',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'lesson_number' => 'integer',
            'lesson_completed' => 'boolean',
            'mistakes_count' => 'integer',
        ];
    }

    /**
     * Standard 18 Noorani Qaida lessons reference list.
     *
     * @return array<int, array{number: int, title: string, arabic: string}>
     */
    public static function lessons(): array
    {
        return [
            ['number' => 1, 'title' => 'Mufradaat (Individual Letters)', 'arabic' => 'حروف الهجاء المفردة'],
            ['number' => 2, 'title' => 'Murakkabaat (Compound Letters)', 'arabic' => 'الحروف المركبة'],
            ['number' => 3, 'title' => "Muqatta'aat (Disjointed Letters)", 'arabic' => 'الحروف المقطعة'],
            ['number' => 4, 'title' => 'Harakaat (Fatha, Kasra, Damma)', 'arabic' => 'الحركات'],
            ['number' => 5, 'title' => 'Tanween (Double Vowels)', 'arabic' => 'التنوين'],
            ['number' => 6, 'title' => 'Harakaat & Tanween Practice', 'arabic' => 'تدريبات على الحركات والتنوين'],
            ['number' => 7, 'title' => 'Standing Harakaat', 'arabic' => 'الحروف الصغيرة'],
            ['number' => 8, 'title' => 'Huroof Maddah & Leen', 'arabic' => 'حروف المد واللين'],
            ['number' => 9, 'title' => 'Maddah, Leen & Tanween Practice', 'arabic' => 'تدريبات على المد واللين والتنوين'],
            ['number' => 10, 'title' => 'Sukoon / Jazm', 'arabic' => 'السكون والجزم'],
            ['number' => 11, 'title' => 'Sukoon Practice', 'arabic' => 'تدريبات على السكون'],
            ['number' => 12, 'title' => 'Tashdeed (Shaddah)', 'arabic' => 'التشديد'],
            ['number' => 13, 'title' => 'Tashdeed Practice', 'arabic' => 'تدريبات على التشديد'],
            ['number' => 14, 'title' => 'Tashdeed with Sukoon', 'arabic' => 'التشديد مع السكون'],
            ['number' => 15, 'title' => 'Double Tashdeed', 'arabic' => 'التشديدان'],
            ['number' => 16, 'title' => 'Tashdeed with Maddah', 'arabic' => 'التشديد مع حروف المد'],
            ['number' => 17, 'title' => 'Final Qaida & Tajweed Review', 'arabic' => 'المرجع النهائي وقواعد التجويد'],
            ['number' => 18, 'title' => 'Mushaf Reading Readiness', 'arabic' => 'إتمام القاعدة والتهيئة للمصحف'],
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }
}
