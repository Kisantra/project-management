<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\AI\WorkingPaperContext;
use App\Services\Projects\ExplanationPaper;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

final class Sp2dkImport extends Model
{
    use HasUuids;

    protected $fillable = ['project_id', 'user_id', 'sha256', 'pages', 'version', 'expires_at', 'status'];

    protected $casts = ['expires_at' => 'datetime', 'result' => 'encrypted:array', 'pages' => 'integer'];

    protected $hidden = ['result'];

    public static function allowed(Project $project, ?User $user): bool
    {
        return WorkingPaperContext::enabled() && $user && WorkingPaper::canView($project, $user)
            && $project->status !== 'completed' && $project->client && $project->client->status !== 'Inactive'
            && ExplanationPaper::canWrite($project, $user);
    }

    public static function version(Project $project): string
    {
        $papers = $project->workingPapers()->whereIn('index_code', ['A-1', 'B', 'D-1', 'T-1', 'X-1', 'R-1'])
            ->orderBy('id')->get(['id', 'index_code', 'status', 'lock_version', 'tax_year', 'is_listed']);

        return hash('sha256', json_encode([$project->client_id, $project->department_id, $papers], JSON_THROW_ON_ERROR));
    }

    public function path(): string
    {
        return "working-papers/{$this->project_id}/sp2dk/{$this->id}.pdf";
    }

    public function bytes(): string
    {
        $bytes = Storage::disk('local')->get($this->path());
        if (! $bytes || ! hash_equals($this->sha256, hash('sha256', $bytes))) {
            throw new \RuntimeException('PDF tidak tersedia atau telah berubah.');
        }

        return $bytes;
    }

    public function discard(): void
    {
        // A simultaneous confirmation may have promoted the same file to evidence.
        if (self::whereKey($this->id)->whereNotNull('expires_at')->delete()) {
            Storage::disk('local')->delete($this->path());
        }
    }
}
