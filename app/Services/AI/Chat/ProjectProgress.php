<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\Project;
use App\Models\User;

/** Checklist facts for one authorized project. Exclude free-form notes, people and uploaded files. */
final class ProjectProgress
{
    public static function summary(Project $project, User $user): array
    {
        $steps = $project->steps()->select(['id', 'name', 'status', 'order'])
            ->with([
                'tasks' => fn ($q) => $q->select(['id', 'project_step_id', 'title', 'status'])->orderBy('id'),
                'requiredDocuments' => fn ($q) => $q->select(['id', 'project_step_id', 'name', 'status', 'is_required'])->orderBy('id'),
            ])->orderBy('order')->orderBy('id')->get();
        $completed = $steps->where('status', 'completed')->count();
        $tasks = $steps->pluck('tasks')->collapse();
        $documents = $steps->pluck('requiredDocuments')->collapse();
        $approved = ['approved', 'approved_without_document'];
        $members = $project->userProjects()->pluck('user_id');

        // Match the progress indicator on the project page. An empty checklist gives no measure of actual work.
        return [
            'prioritas' => $project->priority,
            'tanggal_pembaruan_proyek' => $project->updated_at?->toDateString(),
            'pic_ditetapkan' => $project->pic_id !== null,
            'pengguna_adalah_pic' => $project->pic_id === $user->id,
            'pengguna_anggota_tim' => $members->contains($user->id),
            'jumlah_tahap' => $steps->count(),
            'tahap_selesai' => $completed,
            'persen_tahap_selesai' => $steps->isEmpty() ? null : (int) round($completed / $steps->count() * 100),
            'tugas_per_status' => $tasks->countBy('status')->all(),
            'dokumen_per_status' => $documents->countBy('status')->all(),
            'dokumen_wajib_belum_disetujui' => $documents->where('is_required', true)->whereNotIn('status', $approved)->count(),
            'contoh_tahap_selesai' => $steps->where('status', 'completed')->take(5)->pluck('name')->all(),
            'rincian_tahap_terbuka' => $steps->where('status', '!=', 'completed')->take(10)->map(fn ($step) => [
                'tahap' => $step->name,
                'status' => $step->status,
                'contoh_tugas_terbuka' => $step->tasks->where('status', '!=', 'completed')->take(5)
                    ->map(fn ($task) => ['tugas' => $task->title, 'status' => $task->status])->values()->all(),
                'contoh_dokumen_wajib_terbuka' => $step->requiredDocuments->where('is_required', true)->whereNotIn('status', $approved)->take(5)
                    ->map(fn ($doc) => ['dokumen' => $doc->name, 'status' => $doc->status])->values()->all(),
            ])->values()->all(),
        ];
    }
}
