<span class="workflow-step-label">
    <span>{{ filled($state['name'] ?? null) ? $state['name'] : 'Tahap baru' }}</span>
    <small>{{ count($state['tasks'] ?? []) }} tugas · {{ count($state['requiredDocuments'] ?? []) }} dokumen</small>
</span>
