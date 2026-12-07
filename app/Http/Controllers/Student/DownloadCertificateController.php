<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CourseCategory;
use App\Models\Enrollment;
use App\Models\Module;
use App\Services\CertificateIssuer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class DownloadCertificateController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $categorySlug = request('category', 'all');
        $allCategories = CourseCategory::all();

        $currentCategory = null;
        if ($categorySlug !== 'all') {
            $currentCategory = CourseCategory::where('slug', $categorySlug)->first();
        }

        $enrollmentsQuery = Enrollment::where('user_id', $user->id)
            ->with([
                'module' => function ($query) {
                    $query->with('category')->withCount([
                        'lessons' => function ($lessonQuery) {
                            $lessonQuery->where('is_published', true);
                        },
                    ]);
                },
            ]);

        if ($currentCategory) {
            $enrollmentsQuery->whereHas('module', function ($query) use ($currentCategory) {
                $query->where('category_id', $currentCategory->id);
            });
        }

        $enrollments = $enrollmentsQuery->get();

        $modulesWithStatus = $enrollments->map(function ($enrollment) {
            $module = $enrollment->module;

            if ($module) {

                $module->status = $enrollment->is_completed ? 'Completed' : 'Incomplete';

                $module->progress = $module->lessons_count > 0
                    ? round(($enrollment->completed_lessons_count / $module->lessons_count) * 100, 0)
                    : 0;

                if ($module->progress > 100) {
                    $module->progress = 100;
                }

                $module->certificate_path = $enrollment->certificate_path;
            }

            return $module;
        })->filter();

        return Inertia::render('Student/Course/Certificate/Index', [
            'modules' => $modulesWithStatus->values(),
            'stats' => $user->studentProfile,
            'currentCategory' => $currentCategory,
            'allCategories' => $allCategories,
        ]);
    }

    public function downloadCertificate(Request $request, Module $module, CertificateIssuer $issuer): Response
    {
        $user = Auth::user();

        // 1. Make sure the user has actually completed this module (enrollments table)
        $enrollment = DB::table('enrollments')
            ->where('user_id', $user->id)
            ->where('module_id', $module->id)
            ->first();

        if (! $enrollment || ! $enrollment->is_completed) {
            abort(403, 'You have not completed this course yet. Please complete all the lessons to download the certificate.');
        }

        // 2. Reuse the student's certificate, or generate it now if the background job has not yet
        try {
            $certificate = $issuer->issueFor($user, $module);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'error' => 'We could not generate your certificate right now. Please try again later.',
            ], 500);
        }

        // 3. Send the PDF to the browser
        try {
            if (empty($certificate->pdf_path) || ! Storage::disk('s3')->exists($certificate->pdf_path)) {
                return response()->json(['error' => 'The physical PDF file was not found.'], 404);
            }

            // Return download langsung ke device browser user
            // Slashes and percent signs are not allowed in a download filename.
            $title = str_replace(['/', chr(92), '%'], '-', $module->title);

            return Storage::disk('s3')->download(
                $certificate->pdf_path,
                __('Certificate')."-{$title}.pdf"
            );

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'error' => 'We could not download your certificate right now. Please try again later.',
            ], 500);
        }
    }
}
