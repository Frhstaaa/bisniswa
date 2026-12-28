<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Message;
use App\Traits\HasWorkspaceContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MessageLogController extends Controller
{
    use HasWorkspaceContext;

    public function index(Request $request): Response
    {
        $workspace = $this->getWorkspace($request);
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'state' => 'nullable|in:unread,read,replied,failed,pending',
        ]);
        $search = trim($filters['q'] ?? '');
        $state = $filters['state'] ?? '';
        $query = Message::where('workspace_id', $workspace->id)->where('direction', 'outbound');
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $phones = Contact::where('workspace_id', $workspace->id)->whereLike('name', $pattern)->select('phone');
            $query->where(function (Builder $query) use ($pattern, $phones): void {
                $query->whereLike('receiver_number', $pattern)->orWhereLike('content', $pattern)
                    ->orWhereIn('receiver_number', $phones);
            });
        }

        $category = "CASE WHEN status = 'failed' THEN 'failed'
            WHEN replied_at IS NOT NULL THEN 'replied'
            WHEN status = 'read' THEN 'read'
            WHEN status IN ('sent', 'delivered') THEN 'unread'
            ELSE 'pending' END";
        $counts = (clone $query)->selectRaw("$category AS category, COUNT(*) AS total")
            ->groupByRaw($category)->get()->pluck('total', 'category');
        if ($state !== '') {
            $query->whereRaw("($category) = ?", [$state]);
        }

        $messages = $query->selectRaw("($category) AS category")->addSelect([
            'id', 'device_id', 'campaign_id', 'receiver_number', 'content', 'status', 'error_message',
            'created_at', 'sent_at', 'delivered_at', 'read_at', 'failed_at', 'replied_at', 'reply_quoted',
        ])->with([
            'device' => fn ($query) => $query->where('workspace_id', $workspace->id)->select('id', 'name'),
            'campaign' => fn ($query) => $query->where('workspace_id', $workspace->id)->select('id', 'name'),
        ])->latest('id')->paginate(20)->withQueryString();

        $contacts = Contact::where('workspace_id', $workspace->id)
            ->whereIn('phone', $messages->getCollection()->pluck('receiver_number'))->pluck('name', 'phone');

        return Inertia::render('Inbox/Log', [
            'messages' => $messages,
            'contacts' => $contacts,
            'counts' => $counts,
            'filters' => ['q' => $search, 'state' => $state],
        ]);
    }
}
