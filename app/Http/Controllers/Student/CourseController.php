<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CourseCategory;
use App\Models\Module;
use App\Models\Progress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class CourseController extends Controller
{
    // Akses: /student/courses
    public function index()
    {
        $categories = CourseCategory::orderBy('order')->get()->map(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'icon' => $category->icon,
                'instructor' => $category->instructor,
                'duration' => $category->duration,
                'price' => $category->price,
                // Turn the stored path into a full URL
                'thumbnail_url' => $category->thumbnail_path
                    ? Storage::disk('s3')->url($category->thumbnail_path)
                    : null,
            ];
        });

        return Inertia::render('Student/Course/Index', [
            'categories' => $categories,
        ]);
    }

    // Akses: /student/courses/{categorySlug}
    public function showByCategory($categorySlug)
    {
        $userId = Auth::id();

        $category = CourseCategory::where('slug', $categorySlug)->firstOrFail();

        $modules = Module::where('category_id', $category->id)
            ->withCount('lessons')
            ->with(['users' => fn ($query) => $query->where('user_id', $userId)])
            ->get()
            ->map(function ($module) {
                $enrollment = $module->users->first()?->pivot;
                $total = $module->lessons_count;
                $completed = $enrollment?->completed_lessons_count ?? 0;

                return [
                    'id' => $module->id,
                    'title' => $module->title,
                    'level' => $module->level ?? 'General',
                    'progress' => $total > 0 ? (int) (($completed / $total) * 100) : 0,
                    'status' => $enrollment ? ($enrollment->is_completed ? 'Completed' : 'In Progress') : 'Locked',
                ];
            });

        return Inertia::render('Student/Course/CourseDetail/Index', [
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'instructor' => $category->instructor,
                'duration' => $category->duration,
                'price' => $category->price,
                'updated_at' => $category->updated_at->format('d M Y'),
                'thumbnail_url' => $category->thumbnail_path ? Storage::disk('s3')->url($category->thumbnail_path) : null,
            ],
            'modules' => $modules,
        ]);
    }

    // Akses: /student/courses/{categorySlug}/{module}
    public function show($categorySlug, Module $module)
    {
        $category = CourseCategory::where('slug', $categorySlug)->firstOrFail();

        $enrollment = $module->users()->where('user_id', Auth::id())->first();
        if (! $enrollment) {
            return redirect()->route('student.courses.index', $categorySlug)
                ->with('error', 'You must register for this course first.');
        }

        $module->load([
            'lessons' => fn ($query) => $query->reorder()->orderBy('order', 'asc'),
            'lessons.audios',
            'lessons.sentences',
            'lessons.vocabularies',
        ]);

        $module->lessons->each(function ($lesson) {
            if ($lesson->audios) {
                $lesson->audios->each(function ($audio) {
                    if ($audio->lesson_audio_path) {
                        $audio->lesson_audio_url = Storage::disk('s3')->url($audio->lesson_audio_path);
                    }
                });
            }

            if ($lesson->vocabularies) {
                $lesson->vocabularies->each(function ($vocab) {
                    if ($vocab->audio_path) {
                        $vocab->audio_url = str_starts_with($vocab->audio_path, 'http')
                            ? $vocab->audio_path
                            : Storage::disk('s3')->url($vocab->audio_path);
                    }
                    if ($vocab->image_path) {
                        $vocab->image_url = str_starts_with($vocab->image_path, 'http')
                            ? $vocab->image_path
                            : Storage::disk('s3')->url($vocab->image_path);
                    }
                });
            }
        });

        $moduleData = [
            'id' => $module->id,
            'title' => $module->title,
            'lessons' => $module->lessons->map(function ($lesson) {
                return [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'content' => $lesson->content,
                    'content_type' => $lesson->content_type ?? 'text',
                    'video_url' => $lesson->video_url,
                    'video_path' => $lesson->video_path,
                    'video_file_url' => $lesson->video_path ? Storage::disk('s3')->url($lesson->video_path) : null,
                    'pdf_path' => $lesson->pdf_path,
                    'pdf_url' => $lesson->pdf_path ? Storage::disk('s3')->url($lesson->pdf_path) : null,
                    'sentence_hanzi' => $lesson->sentence_hanzi,

                    'audios' => $lesson->audios->map(fn ($a) => [
                        'id' => $a->id,
                        'lesson_audio_description' => $a->lesson_audio_description,
                        'lesson_audio_path' => $a->lesson_audio_path,
                        'lesson_audio_url' => $a->lesson_audio_url,
                    ]),

                    'sentences' => $lesson->sentences->map(fn ($s) => [
                        'id' => $s->id,
                        'hanzi' => $s->hanzi,
                        'pinyin' => $s->pinyin,
                        'meaning' => $s->meaning,
                        'audio_path' => $s->audio_path,
                    ]),
                    'vocabularies' => $lesson->vocabularies->map(fn ($v) => [
                        'id' => $v->id,
                        'hanzi' => $v->hanzi,
                        'pinyin' => $v->pinyin,
                        'meaning' => $v->meaning,
                        'audio_path' => $v->audio_path,
                    ]),
                ];
            }),
        ];

        return Inertia::render('Student/Course/Show', [
            'currentCategory' => $category,
            'module' => $moduleData,
            'enrollment' => [
                'completed_lessons_count' => $enrollment->pivot->completed_lessons_count,
                'is_completed' => $enrollment->pivot->is_completed,
                'completed_lesson_ids' => Progress::query()
                    ->where('user_id', Auth::id())
                    ->where('is_completed', true)
                    ->whereIn('lesson_id', $module->lessons->pluck('id'))
                    ->pluck('lesson_id')
                    ->values(),
            ],
        ]);
    }
}
