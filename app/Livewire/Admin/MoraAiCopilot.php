<?php

namespace App\Livewire\Admin;

use App\Models\MoraAiConversation;
use App\Models\MoraAiSetting;
use App\Services\MoraAiCopilotService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithFileUploads;

class MoraAiCopilot extends Component
{
    use WithFileUploads;

    public bool $isOpen = false;
    public bool $isExpanded = true; // Default 3/4 layar agar langsung lega & nyaman seperti ChatGPT
    public bool $showSettings = false;

    public ?int $activeConversationId = null;
    public string $mode = 'expert';
    public string $model = 'netra-deepseek-v4.1-flash';
    public string $prompt = '';
    public $attachment = null;
    public ?string $pastedImageData = null;
    public ?string $pastedImageName = null;
    public ?string $errorMessage = null;

    // Admin Skill Prompt Editor
    public string $editSystemPrompt = '';
    public string $editDefaultModel = 'netra-deepseek-v4.1-flash';
    public int $editDailyLimit = 50;

    public function mount(): void
    {
        if (!$this->canUseAi()) {
            return;
        }
        $setting = MoraAiSetting::current();
        $this->model = $setting->default_model ?: 'netra-deepseek-v4.1-flash';
    }

    public function canUseAi(): bool
    {
        $u = Auth::user();
        return $u && $u->isAdmin() && !$u->hasRole(['auditor', 'konsultan_pajak']);
    }

    public function canEditSkill(): bool
    {
        $u = Auth::user();
        return $u && $u->hasRole(['admin', 'super_admin', 'director']);
    }

    public function canSelectModel(): bool
    {
        $u = Auth::user();
        return $u && app(MoraAiCopilotService::class)->canSelectModel($u);
    }

    public function clearAttachment(): void
    {
        $this->reset(['attachment', 'pastedImageData', 'pastedImageName']);
    }

    public function toggleOpen(): void
    {
        if (!$this->canUseAi()) {
            return;
        }
        $this->isOpen = !$this->isOpen;
        $this->errorMessage = null;

        if ($this->isOpen && !$this->activeConversationId && Schema::hasTable('mora_ai_conversations')) {
            $latest = MoraAiConversation::where('user_id', Auth::id())
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->first();
            if ($latest) {
                $this->selectConversation($latest->id);
            }
        }
    }

    public function toggleExpand(): void
    {
        $this->isExpanded = !$this->isExpanded;
    }

    public function newConversation(): void
    {
        $this->activeConversationId = null;
        $this->errorMessage = null;
        $this->showSettings = false;
    }

    public function selectConversation(int $id): void
    {
        $conv = MoraAiConversation::where('user_id', Auth::id())->find($id);
        if (!$conv) {
            return;
        }
        $this->activeConversationId = $conv->id;
        $this->mode = $conv->mode ?: 'expert';
        $this->model = $conv->model ?: MoraAiSetting::current()->default_model;
        $this->showSettings = false;
        $this->errorMessage = null;
        $this->dispatch('mora-ai-scroll');
    }

    public function deleteConversation(int $id): void
    {
        MoraAiConversation::where('user_id', Auth::id())->whereKey($id)->delete();
        if ($this->activeConversationId === $id) {
            $this->activeConversationId = null;
        }
    }

    public function setMode(string $mode): void
    {
        $user = Auth::user();
        $allowed = $user ? app(MoraAiCopilotService::class)->allowedModesFor($user) : [];
        if (array_key_exists($mode, $allowed)) {
            $this->mode = $mode;
        }
    }

    public function useQuickPrompt(string $text, string $mode = 'expert', bool $autoSend = false): void
    {
        $this->mode = $mode;
        $this->prompt = $text;
        if ($autoSend) {
            $this->send();
        }
    }

    public function send(): void
    {
        if (!$this->canUseAi()) {
            return;
        }

        $text = trim($this->prompt);
        $hasAttachment = $this->attachment !== null || filled($this->pastedImageData);
        if ($text === '' && !$hasAttachment) {
            return;
        }

        $this->errorMessage = null;
        $attachments = [];

        if ($this->attachment) {
            $this->validate([
                'attachment' => 'file|max:10240|mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,csv,txt',
            ], [
                'attachment.max'   => 'Ukuran lampiran maksimal 10 MB.',
                'attachment.mimes' => 'Format didukung: Gambar (JPG/PNG/WEBP), PDF, Word, Excel, CSV, TXT.',
            ]);

            $origName = $this->attachment->getClientOriginalName();
            $mime = (string) $this->attachment->getMimeType();
            $ext = strtolower((string) $this->attachment->getClientOriginalExtension());
            $realPath = $this->attachment->getRealPath();

            if (str_starts_with($mime, 'image/') && $realPath) {
                $b64 = base64_encode((string) file_get_contents($realPath));
                $attachments[] = [
                    'kind'     => 'image',
                    'name'     => $origName,
                    'mime'     => $mime,
                    'data_url' => "data:{$mime};base64,{$b64}",
                ];
            } elseif ($realPath) {
                $attachments[] = [
                    'kind' => 'document',
                    'name' => $origName,
                    'mime' => $mime,
                    'text' => MoraAiCopilotService::extractDocumentText($realPath, $ext),
                ];
            }
        }

        if (filled($this->pastedImageData) && str_starts_with((string) $this->pastedImageData, 'data:image/')) {
            $attachments[] = [
                'kind'     => 'image',
                'name'     => $this->pastedImageName ?: 'Screenshot_Paste.png',
                'data_url' => $this->pastedImageData,
            ];
        }

        $user = Auth::user();

        $conversation = $this->activeConversationId
            ? MoraAiConversation::where('user_id', $user->id)->find($this->activeConversationId)
            : null;

        if (!$conversation) {
            $conversation = MoraAiConversation::create([
                'user_id'         => $user->id,
                'title'           => 'Diskusi Baru',
                'mode'            => $this->mode,
                'model'           => $this->model,
                'last_message_at' => now(),
            ]);
            $this->activeConversationId = $conversation->id;
        }

        $this->reset(['prompt', 'attachment', 'pastedImageData', 'pastedImageName']);

        $result = app(MoraAiCopilotService::class)->sendMessage(
            $user,
            $conversation,
            $text,
            $this->model,
            $this->mode,
            $attachments
        );

        if (!$result['ok']) {
            $this->errorMessage = $result['error'] ?? 'Terjadi kesalahan saat menghubungi MORA AI.';
        }

        $this->dispatch('mora-ai-scroll');
    }

    public function openSkillEditor(): void
    {
        abort_unless($this->canEditSkill(), 403);
        $s = MoraAiSetting::current();
        $this->editSystemPrompt = (string) $s->system_prompt;
        $this->editDefaultModel = (string) $s->default_model;
        $this->editDailyLimit = (int) $s->daily_limit_per_user;
        $this->showSettings = true;
    }

    public function saveSkillSettings(): void
    {
        abort_unless($this->canEditSkill(), 403);

        $validated = $this->validate([
            'editSystemPrompt' => 'required|string|min:50',
            'editDefaultModel' => 'required|string|max:80',
            'editDailyLimit'   => 'required|integer|min:5|max:500',
        ]);

        if (Schema::hasTable('mora_ai_settings')) {
            $setting = MoraAiSetting::query()->first() ?? new MoraAiSetting();
            $setting->system_prompt = $validated['editSystemPrompt'];
            $setting->default_model = $validated['editDefaultModel'];
            $setting->daily_limit_per_user = $validated['editDailyLimit'];
            $setting->updated_by = Auth::id();
            $setting->save();
        }

        $this->model = $validated['editDefaultModel'];
        $this->showSettings = false;
        session()->flash('mora_ai_notice', 'Pengaturan Skill & Model MORA AI berhasil disimpan.');
    }

    public function render()
    {
        $enabled = $this->canUseAi() && Schema::hasTable('mora_ai_conversations');
        $conversations = collect();
        $messages = collect();
        $remainingQuota = 0;

        if ($enabled && $this->isOpen) {
            $conversations = MoraAiConversation::where('user_id', Auth::id())
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->take(25)
                ->get();

            if ($this->activeConversationId) {
                $active = $conversations->firstWhere('id', $this->activeConversationId)
                    ?? MoraAiConversation::where('user_id', Auth::id())->find($this->activeConversationId);
                if ($active) {
                    $messages = $active->messages()->get();
                }
            }

            $remainingQuota = app(MoraAiCopilotService::class)->remainingDailyQuota(Auth::user());
        }

        $user = Auth::user();
        $allowedModes = $user ? app(MoraAiCopilotService::class)->allowedModesFor($user) : MoraAiCopilotService::MODES;

        return view('livewire.admin.mora-ai-copilot', [
            'enabled'        => $enabled,
            'conversations'  => $conversations,
            'messages'       => $messages,
            'remainingQuota' => $remainingQuota,
            'models'         => MoraAiCopilotService::MODELS,
            'modes'          => $allowedModes,
        ]);
    }
}
