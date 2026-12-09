<?php

namespace App\Livewire\Projects\Forms;

use App\Support\Access\WorkspaceNotification;
use App\Filament\Resources\ProjectResource;
use Livewire\Component;
use App\Models\Comment;
use App\Models\Task;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Asmit\FilamentMention\Forms\Components\RichMentionEditor;

class CreateTaskComment extends Component implements HasForms
{
    use InteractsWithForms;

    public ?array $data = [
        'comment' => ''
    ];

    public ?array $replyData = [
        'reply' => ''
    ];

    public Task $task;


    public $showReplyForm = null;

    protected function getForms(): array
    {
        return [
            'commentForm',
            'replyForm',
        ];
    }

    public function mount(Task $task): void
    {
        $this->task = $task;
        $this->commentForm->fill();
        $this->replyForm->fill();
    }

    public function commentForm(Form $form): Form
    {
        return $form
            ->schema([
                RichMentionEditor::make('comment')
                    ->label('Tambah Komentar')
                    ->id('comment-editor-' . $this->task->id)
                    ->placeholder('Ketik komentar disini...')
                    ->toolbarButtons([
                        'bold',
                        'italic',
                        'underline',
                        'strike',
                        'link',
                        'bulletList',
                        'orderedList',
                        '|',  // This adds a separator
                        'attachFiles',
                        'uploadImage',
                    ])                    
                    ->required()
                    ->columnSpanFull()
                    ->live()
            ])
            ->statePath('data');
    }

    public function replyForm(Form $form): Form
    {
        return $form
            ->schema([
                RichEditor::make('reply')
                    ->label('Balasan Anda')
                    ->id('comment-editor-' . $this->task->id)
                    ->placeholder('Ketik balasan disini...')
                    ->toolbarButtons([
                        'bold',
                        'italic',
                        'underline',
                        'strike',
                        'link',
                        'bulletList',
                        'orderedList',
                    ])
                    ->required()
                    ->columnSpanFull()
                    ->live()
            ])
            ->statePath('replyData');
    }

    public function toggleReplyForm(?int $commentId): void
    {
        $this->showReplyForm = $this->showReplyForm === $commentId ? null : $commentId;
        if (!$this->showReplyForm) {
            $this->replyData = ['reply' => ''];
            $this->replyForm->fill();
        }
    }

    public function createComment(): void
    {
        abort_unless(ProjectResource::canEdit($this->task->projectStep->project), 403);
        $data = $this->commentForm->getState();

        $comment = Comment::create([
            'user_id' => auth()->id(),
            'commentable_type' => Task::class,
            'commentable_id' => $this->task->id,
            'content' => $data['comment'],
            'status' => 'approved',
        ]);

        $this->sendNotifications($comment, 'Komentar berhasil ditambahkan');

        // Reset form
        $this->data['comment'] = '';
        $this->commentForm->fill();
    }

    public function replyToComment(int $parentId): void
    {
        abort_unless(ProjectResource::canEdit($this->task->projectStep->project), 403);
        $this->task->comments()->findOrFail($parentId);
        $data = $this->replyForm->getState();

        $reply = Comment::create([
            'user_id' => auth()->id(),
            'commentable_type' => Task::class,
            'commentable_id' => $this->task->id,
            'content' => $data['reply'],
            'parent_id' => $parentId,
            'status' => 'approved',
        ]);

        $this->sendNotifications($reply, 'Balasan berhasil ditambahkan');

        // Reset form and hide reply form
        $this->replyData = ['reply' => ''];
        $this->replyForm->fill();
        $this->showReplyForm = null;
    }

    protected function sendNotifications(Comment $comment, string $successMessage): void
    {
        // UI Notification
        Notification::make()
            ->title($successMessage)
            ->success()
            ->send();

        // Database Notification
        $plainContent = strip_tags($comment->content);
        $truncatedContent = Str::limit($plainContent, 100);

        $notificationType = $comment->parent_id ? 'Balasan' : 'Komentar Baru';

        WorkspaceNotification::forProject($this->task->projectStep->project_id)
            ->title($notificationType . ' di Tugas: ' . $this->task->title)
            ->body($truncatedContent)
            ->icon('heroicon-o-chat-bubble-left-right')
            ->actions([
                \Filament\Notifications\Actions\Action::make('view')
                    ->button()
                    ->label('View ' . $notificationType)
                    ->url(route('filament.admin.pages.dashboard', ['task' => $this->task->id]))
            ])
            ->deliver(auth()->user());
    }

    public function render()
    {
        return view('livewire.projects.forms.create-task-comment',[
            'comments' => $this->task->comments()
                ->with(['user', 'replies.user'])
                ->whereNull('parent_id')
                ->latest()
                ->get()
        ]);
    }
}
