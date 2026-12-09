<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SupportCase;
use App\Models\SupportCaseMessage;
use App\Models\SupportReplyTemplate;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\Support\SupportCaseContextService;
use App\Services\Support\SupportCaseService;
use App\Services\Support\SupportSlaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportCaseController extends Controller
{
    public function __construct(
        protected SupportCaseService $supportCaseService,
        protected SupportSlaService $supportSlaService,
        protected SupportCaseContextService $supportCaseContextService,
    ) {
    }

    public function index(Request $request)
    {
        $search = mb_substr(trim((string) $request->string('search')), 0, 100);
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $like = '%' . $escapedSearch . '%';

        $queue = (string) $request->string('queue');
        $queue = in_array($queue, ['active', 'urgent', 'unassigned', 'overdue', 'mine', 'resolved'], true) ? $queue : '';
        $at = now();
        $filters = [
            'queue' => $queue,
            'search' => $search,
            'status' => (string) $request->string('status'),
            'priority' => (string) $request->string('priority'),
            'assigned_to_user_id' => $request->integer('assigned_to_user_id') ?: null,
            'per_page' => max(10, min(100, (int) $request->integer('per_page', 20))),
        ];

        $cases = SupportCase::query()
            ->with(['customer:id,name,email', 'order:id,order_number', 'assignee:id,name'])
            ->when($filters['search'], function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner
                        ->where('case_number', 'like', $like)
                        ->orWhere('subject', 'like', $like)
                        ->orWhereHas('customer', function ($customerQuery) use ($like) {
                            $customerQuery
                                ->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        })
                        ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('order_number', 'like', $like));
                });
            })
            ->when(array_key_exists($filters['status'], SupportCase::statusOptions()), fn ($query) => $query->where('status', $filters['status']))
            ->when(array_key_exists($filters['priority'], SupportCase::priorityOptions()), fn ($query) => $query->where('priority', $filters['priority']))
            ->when($filters['assigned_to_user_id'], fn ($query, $assigneeId) => $query->where('assigned_to_user_id', $assigneeId))
            ->when($queue, function ($query) use ($queue, $at, $request) {
                match ($queue) {
                    'active' => $query->activeQueue(),
                    'urgent' => $query->activeQueue()->where('priority', SupportCase::PRIORITY_URGENT),
                    'unassigned' => $query->activeQueue()->whereNull('assigned_to_user_id'),
                    'overdue' => $query->overdueQueue($at),
                    'mine' => $query->activeQueue()->where('assigned_to_user_id', $request->user()->id),
                    'resolved' => $query->where('status', SupportCase::STATUS_RESOLVED),
                };
            })
            ->latest('updated_at')
            ->latest('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        if ($request->header('X-Live-List') === '1') {
            return response()->view('admin.support._results', compact('cases'));
        }

        $stats = [
            'open' => SupportCase::query()->activeQueue()->count(),
            'urgent' => SupportCase::query()->activeQueue()->where('priority', SupportCase::PRIORITY_URGENT)->count(),
            'unassigned' => SupportCase::query()->activeQueue()->whereNull('assigned_to_user_id')->count(),
            'resolved' => SupportCase::query()->where('status', SupportCase::STATUS_RESOLVED)->count(),
            'sla_breached' => SupportCase::query()->overdueQueue($at)->count(),
            'mine' => SupportCase::query()->activeQueue()->where('assigned_to_user_id', $request->user()->id)->count(),
        ];

        $staff = User::query()
            ->where('role_as', 1)
            ->whereHas('roles.permissions', fn ($query) => $query->where('slug', 'support.view'))
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'email']);

        return view('admin.support.index', compact('cases', 'filters', 'stats', 'staff'));
    }

    public function create()
    {
        $customers = User::query()
            ->where(function ($query) {
                $query->whereNull('role_as')->orWhere('role_as', '!=', 1);
            })
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'email']);

        $orders = Order::query()
            ->latest('id')
            ->limit(100)
            ->get(['id', 'user_id', 'order_number', 'customer_name', 'customer_email']);

        return view('admin.support.create', compact('customers', 'orders'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:users,id'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'subject' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:80'],
            'priority' => ['required', Rule::in(array_keys(SupportCase::priorityOptions()))],
            'visibility' => ['required', Rule::in([
                SupportCaseMessage::VISIBILITY_CUSTOMER,
                SupportCaseMessage::VISIBILITY_INTERNAL,
            ])],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $case = $this->supportCaseService->createForStaff($request->user(), $validated);

        return redirect()
            ->route('admin.support.show', $case)
            ->with('success', __('Support case created.'));
    }

    public function show(Request $request, SupportCase $supportCase)
    {
        $supportCase->load([
            'customer:id,name,email',
            'assignee:id,name,email,role_as',
            'messages.author:id,name',
        ]);

        $workflowRevision = $supportCase->workflowRevision();
        $commerceContext = $this->supportCaseContextService->build($supportCase, $request->user());

        $staff = User::query()
            ->where('role_as', 1)
            ->whereHas('roles.permissions', fn ($query) => $query->where('slug', 'support.view'))
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'email']);

        // Preserve the current eligible owner even if outside the first 100.
        // An ineligible current owner must be replaced or explicitly unassigned.
        $currentAssignee = $supportCase->assignee;
        if ($currentAssignee?->hasPermission('support.view') && ! $staff->contains('id', $currentAssignee->id)) {
            $staff->push($currentAssignee);
        }
        $currentOwnerUnavailable = $supportCase->assigned_to_user_id !== null
            && ! $staff->contains('id', $supportCase->assigned_to_user_id);

        $replyTemplates = SupportReplyTemplate::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $replyTemplatePayload = $replyTemplates->mapWithKeys(fn (SupportReplyTemplate $template) => [
            (string) $template->id => [
                'body' => $template->displayBody(),
                'visibility' => $template->visibility,
            ],
        ])->all();

        return view('admin.support.show', compact('supportCase', 'staff', 'replyTemplates', 'replyTemplatePayload', 'commerceContext', 'workflowRevision', 'currentOwnerUnavailable'));
    }

    public function settings()
    {
        $templates = SupportReplyTemplate::query()
            ->with('createdBy:id,name')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $sla = collect(array_keys(SupportCase::priorityOptions()))->mapWithKeys(fn (string $priority) => [
            $priority => [
                'first_response_hours' => $this->supportSlaService->firstResponseHours($priority),
                'resolution_hours' => $this->supportSlaService->resolutionHours($priority),
            ],
        ])->all();

        return view('admin.support.settings', compact('templates', 'sla'));
    }

    public function updateSla(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sla' => ['required', 'array'],
            'sla.*.first_response_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'sla.*.resolution_hours' => ['required', 'integer', 'min:1', 'max:720'],
        ]);

        foreach (array_keys(SupportCase::priorityOptions()) as $priority) {
            if (! isset($validated['sla'][$priority])) {
                continue;
            }

            WebsiteSetting::setValue(
                "support_sla_first_response_{$priority}_hours",
                (string) $validated['sla'][$priority]['first_response_hours'],
                'support',
                'integer'
            );
            WebsiteSetting::setValue(
                "support_sla_resolution_{$priority}_hours",
                (string) $validated['sla'][$priority]['resolution_hours'],
                'support',
                'integer'
            );
        }

        return back()->with('success', __('Support SLA settings updated.'));
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $this->validateTemplate($request, 'supportTemplateCreate');
        $validated['created_by_user_id'] = $request->user()->id;

        SupportReplyTemplate::query()->create($validated);

        return back()->with('success', __('Support reply template created.'));
    }

    public function updateTemplate(Request $request, SupportReplyTemplate $supportReplyTemplate): RedirectResponse
    {
        $supportReplyTemplate->update($this->validateTemplate($request, 'supportTemplate'.$supportReplyTemplate->id));

        return back()->with('success', __('Support reply template updated.'));
    }

    public function toggleTemplate(SupportReplyTemplate $supportReplyTemplate): RedirectResponse
    {
        $supportReplyTemplate->update(['is_active' => ! $supportReplyTemplate->is_active]);

        return back()->with('success', __('Support reply template status updated.'));
    }

    private function validateTemplate(Request $request, string $errorBag): array
    {
        return $request->validateWithBag($errorBag, [
            'name' => ['required', 'string', 'max:160'],
            'name_ar' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'body_ar' => ['nullable', 'string', 'max:5000'],
            'visibility' => ['required', Rule::in([
                SupportCaseMessage::VISIBILITY_CUSTOMER,
                SupportCaseMessage::VISIBILITY_INTERNAL,
            ])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);
    }

    public function update(Request $request, SupportCase $supportCase): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(SupportCase::statusOptions()))],
            'priority' => ['required', Rule::in(array_keys(SupportCase::priorityOptions()))],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'workflow_revision' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        $this->supportCaseService->updateCase($supportCase, $request->user(), $validated);

        return back()->with('success', __('Support case updated.'));
    }

    public function reply(Request $request, SupportCase $supportCase): RedirectResponse
    {
        $validated = $request->validate([
            'visibility' => ['required', Rule::in([
                SupportCaseMessage::VISIBILITY_CUSTOMER,
                SupportCaseMessage::VISIBILITY_INTERNAL,
            ])],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $this->supportCaseService->addStaffMessage(
            $supportCase,
            $request->user(),
            $validated['message'],
            $validated['visibility']
        );

        return back()->with(
            'success',
            $validated['visibility'] === SupportCaseMessage::VISIBILITY_INTERNAL
                ? __('Internal note added.')
                : __('Reply sent to the customer timeline.')
        );
    }
}
