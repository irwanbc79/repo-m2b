<?php

namespace App\Livewire\Admin;

use App\Models\SentEmail;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class SentEmails extends Component
{
    use WithPagination;

    public $activeMailbox = 'all';
    public $activeSource = 'all'; // all | portal | external_webmail
    public $mailboxes = ['sales', 'import', 'export', 'finance', 'gmail', 'pajak', 'no_reply', 'shipping'];
    public $search = '';
    public $selectedEmail = null;

    public function switchMailbox($mailbox)
    {
        $this->activeMailbox = $mailbox;
        $this->resetPage();
    }

    public function switchSource($source)
    {
        $this->activeSource = in_array($source, ['all', SentEmail::SOURCE_PORTAL, SentEmail::SOURCE_EXTERNAL], true)
            ? $source
            : 'all';
        $this->resetPage();
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function viewEmail($id)
    {
        $this->selectedEmail = SentEmail::find($id);
    }

    public function closeDetail()
    {
        $this->selectedEmail = null;
    }

    public function canDelete(): bool
    {
        $user = auth()->user();

        return $user && $user->hasRole(['super_admin', 'admin', 'director']);
    }

    public function deleteEmail($id)
    {
        abort_unless($this->canDelete(), 403, 'Hanya Admin/Director yang dapat menghapus arsip email terkirim.');

        SentEmail::destroy($id);
        $this->selectedEmail = null;
        session()->flash('message', 'Email berhasil dihapus');
    }

    public function getFormattedSelectedBodyProperty(): string
    {
        if (!$this->selectedEmail) {
            return '';
        }

        $body = (string) $this->selectedEmail->body;
        if ($body === '') {
            return '(Email Kosong)';
        }

        // Jika body mengandung HTML (mis. dari Gmail/Hostinger webmail), bersihkan tag agar terbaca rapi & aman dari XSS
        if ($body !== strip_tags($body)) {
            $body = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $body);
            $body = preg_replace('/<(br|\/p|\/div|\/tr|\/li)\b[^>]*>/i', "\n", $body);
            $body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $body = preg_replace("/\n{3,}/", "\n\n", trim($body));
        }

        return $body;
    }

    public function render()
    {
        $baseQuery = SentEmail::query();

        if ($this->activeMailbox !== 'all') {
            $baseQuery->where('mailbox', $this->activeMailbox);
        }

        $sourceCounts = [
            'all' => (clone $baseQuery)->count(),
            SentEmail::SOURCE_PORTAL => (clone $baseQuery)->where(function ($q) {
                $q->where('source', SentEmail::SOURCE_PORTAL)->orWhereNull('source');
            })->count(),
            SentEmail::SOURCE_EXTERNAL => (clone $baseQuery)->where('source', SentEmail::SOURCE_EXTERNAL)->count(),
        ];

        $query = (clone $baseQuery)
            ->orderByDesc(DB::raw('COALESCE(sent_at, created_at)'))
            ->orderByDesc('id');

        if ($this->activeSource === SentEmail::SOURCE_PORTAL) {
            $query->where(function ($q) {
                $q->where('source', SentEmail::SOURCE_PORTAL)->orWhereNull('source');
            });
        } elseif ($this->activeSource === SentEmail::SOURCE_EXTERNAL) {
            $query->where('source', SentEmail::SOURCE_EXTERNAL);
        }

        if ($this->search) {
            $s = $this->search;
            $query->where(function ($q) use ($s) {
                $q->where('to_email', 'like', '%' . $s . '%')
                    ->orWhere('cc_email', 'like', '%' . $s . '%')
                    ->orWhere('from_email', 'like', '%' . $s . '%')
                    ->orWhere('subject', 'like', '%' . $s . '%')
                    ->orWhere('user_name', 'like', '%' . $s . '%');
            });
        }

        return view('livewire.admin.sent-emails', [
            'emails' => $query->paginate(20),
            'sourceCounts' => $sourceCounts,
        ])->layout('layouts.admin');
    }
}
